<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Execution;

use SDKGenerator\Runtime\ApiException;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\Hydrator;
use SDKGenerator\Runtime\JsonHydrator;
use SDKGenerator\Runtime\Operation;
use SDKGenerator\Runtime\Transport\HttpResponse;

/**
 * How a failed response becomes an ApiException. Kept apart from ResponseDecoder so that a call that succeeds
 * never loads it.
 *
 * @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md).
 *
 * @phpstan-import-type Representation from Operation
 */
final class ResponseFailure
{
    /** An ApiException for a non-success response, carrying the decoded error payload when the API documents one. */
    public static function of(Operation $spec, HttpResponse $response, ?string $contentType = null): ApiException
    {
        $declared = $spec->errorResponseFor($response->status, $contentType);
        if ($declared !== null) {
            return self::declaredFailure($spec->label, $response, $declared);
        }
        $errorType = $spec->errorTypeFor($response->status);
        return $errorType === null ? new ApiException($response, $spec->label) : self::modelFailure($spec->label, $response, $errorType);
    }

    /**
     * @param Representation $declared
     */
    private static function declaredFailure(string $label, HttpResponse $response, array $declared): ApiException
    {
        $payload = null;
        $previous = null;
        if ($declared['type'] !== null) {
            try {
                $media = $declared['mediaType'] ?? 'application/json';
                $encoding = $declared['encoding'] ?? (in_array($media, ['text/plain', 'application/octet-stream'], true) ? 'text' : 'json');
                $payload = match ($encoding) {
                    'text', 'binary' => Hydrator::hydrate($response->body, $declared['type'], false, $label . ' error'),
                    'json' => JsonHydrator::decode($response->body, $declared['type'], $declared['schemaNullable']),
                };
            } catch (\Throwable $exception) {
                $previous = $exception;
                $payload = null;
            }
        }
        return new ApiException($response, $label, $payload, $previous);
    }

    /** The error model of a status, decoded from a JSON object; a body that does not fit still yields the exception. */
    private static function modelFailure(string $label, HttpResponse $response, string $errorType): ApiException
    {
        $error = null;
        $previous = null;
        try {
            if (!is_a($errorType, DTO::class, true)) {
                throw new \LogicException("Error type $errorType must extend Core\\DTO.");
            }
            $json = json_decode($response->body, false, 512, JSON_THROW_ON_ERROR);
            if (!is_object($json)) {
                throw new \UnexpectedValueException("Expected JSON object for error type $errorType.");
            }
            $error = new $errorType($json);
        } catch (\Throwable $exception) {
            // Always expose HTTP response information to the caller.
            $previous = $exception;
        }
        return new ApiException($response, $label, $error, $previous);
    }
}
