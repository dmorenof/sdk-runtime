<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Execution;

use SDKGenerator\Runtime\ApiException;
use SDKGenerator\Runtime\Hydrator;
use SDKGenerator\Runtime\InvalidResponseException;
use SDKGenerator\Runtime\JsonHydrator;
use SDKGenerator\Runtime\MediaType;
use SDKGenerator\Runtime\Operation;
use SDKGenerator\Runtime\Transport\HttpResponse;

/**
 * Everything the client knows about answers: which media types it asks for, how a buffered response becomes
 * a value. How a failed one becomes an ApiException is ResponseFailure.
 *
 * @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md).
 *
 * @phpstan-import-type Representation from Operation
 */
final class ResponseDecoder
{
    /** The Accept header: every declared success and error representation, most preferred first. */
    public static function accept(Operation $spec): string
    {
        return OperationPlan::of($spec)->accept ??= self::acceptFor($spec);
    }

    private static function acceptFor(Operation $spec): string
    {
        $accepted = [];
        if ($spec->responseType !== null || Operation::isStreamingEncoding($spec->responseEncoding)) {
            $legacyBinary = $spec->responseType !== null && ltrim($spec->responseType, '\\') === \Psr\Http\Message\ResponseInterface::class;
            $accepted[] = $legacyBinary && !$spec->declares('responseMediaType') ? 'application/octet-stream' : $spec->responseMediaType;
        }
        foreach (array_merge($spec->responseTypes, $spec->errorResponses) as $entry) {
            foreach (Operation::representations($entry) as $representation) {
                if ($representation['type'] === null && !Operation::isStreamingEncoding($representation['encoding'] ?? null)) {
                    continue;
                }
                $accepted[] = $representation['mediaType'] ?? MediaType::defaultFor($representation['type'], $representation['encoding'] ?? null);
            }
        }
        $accepted = array_values(array_unique($accepted));
        // usort is stable, so equally preferred types keep the order of previously emitted SDKs.
        usort($accepted, static fn (string $left, string $right): int => MediaType::preference($left) <=> MediaType::preference($right));
        return implode(', ', $accepted === [] ? ['application/json'] : $accepted);
    }

    /**
     * The success description for a status: its own entry, or the operation's single-response keys.
     *
     * @return array{type:?string,schemaNullable:bool,rules?:array<string,mixed>,mediaType?:string,encoding?:string}
     */
    public static function entry(Operation $spec, int $status, ?string $contentType): array
    {
        return $spec->responseTypeFor($status, $contentType) ?? [
            'type' => $spec->responseType,
            'schemaNullable' => $spec->schemaNullable,
            'mediaType' => $spec->responseMediaType,
            'encoding' => $spec->declares('responseEncoding') ? $spec->responseEncoding : ($spec->responseMediaType === 'text/plain' ? 'text' : 'json'),
        ];
    }

    /**
     * Turns a buffered response into the operation's value: null for bodyless answers, the decoded and
     * validated payload for a success, or an ApiException for any other status.
     */
    public static function decode(Operation $spec, HttpResponse $response): mixed
    {
        $plan = OperationPlan::of($spec);
        [$allowsBody, $succeeded] = $plan->statuses[$response->status]
            ??= [Operation::allowsResponseBody($spec->method, $response->status), $spec->succeeded($response->status)];
        if (!$allowsBody) {
            if (!$succeeded) { throw new ApiException($response, $spec->label); }
            return null;
        }
        $contentType = $response->header('Content-Type');
        if (!$succeeded) {
            throw ResponseFailure::of($spec, $response, $contentType);
        }
        [$declared, $entry] = $plan->entries[$response->status . '|' . $contentType]
            ??= [$spec->responseTypeFor($response->status, $contentType), self::entry($spec, $response->status, $contentType)];
        if ($entry['type'] === null || ($declared === null && $spec->noContentAllowed && $response->body === '')) {
            return null;
        }
        $encoding = $entry['encoding'] ?? (($entry['mediaType'] ?? '') === 'text/plain' ? 'text' : 'json');
        if (!in_array($encoding, ['json', 'text', 'binary'], true)) { throw new \InvalidArgumentException('Unsupported response encoding.'); }
        try {
            $result = $encoding !== 'json'
                ? Hydrator::hydrate($response->body, $entry['type'], false, $spec->label . ' response')
                : JsonHydrator::decode($response->body, $entry['type'], $entry['schemaNullable']);
        } catch (\JsonException|\UnexpectedValueException|\InvalidArgumentException|\ValueError|\TypeError $cause) {
            throw new InvalidResponseException($response, $spec->label, $cause);
        }
        return $result;
    }
}
