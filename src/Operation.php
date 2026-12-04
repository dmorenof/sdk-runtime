<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/**
 * One API operation as declared by a generated SDK: where it goes, how it is secured,
 * which statuses succeed and which types describe its response and errors.
 *
 * Generated code declares operations as arrays holding only what differs from DEFAULTS;
 * fromArray() is the only way to build one: it turns that array into this typed object and rejects keys it does not know.
 *
 * @phpstan-type Encoding 'json'|'text'|'binary'|'jsonl'|'json-seq'|'sse'
 * @phpstan-type Representation array{type:?string,schemaNullable:bool,rules?:array<string,mixed>,mediaType?:string,encoding?:Encoding}
 * @phpstan-type ResponseEntry array{type:?string,schemaNullable:bool,rules?:array<string,mixed>,mediaType?:string,encoding?:Encoding,alternatives?:list<array{type:?string,schemaNullable:bool,rules?:array<string,mixed>,mediaType:string,encoding?:Encoding}>}
 * @phpstan-type OperationSpec array{
 *     method: string,
 *     path: string,
 *     label?: string|null,
 *     security?: list<array<string, list<string>>>,
 *     success?: list<int|string>,
 *     errors?: array<int|string, ?string>,
 *     responseType?: string|null,
 *     responseTypes?: array<int|string,ResponseEntry>,
 *     pathSerialization?: array<array-key,'csv'|'ssv'|'tsv'|'pipes'|'object'|'object-explode'|'label'|'label-list'|'label-list-explode'|'label-object'|'label-object-explode'|'matrix'|'matrix-list'|'matrix-list-explode'|'matrix-object'|'matrix-object-explode'>,
 *     headerSerialization?: array<array-key,'csv'|'ssv'|'tsv'|'pipes'|'object'|'object-explode'>,
 *     responseValidation?: array<string,mixed>,
 *     responseMediaType?: string,
 *     responseEncoding?: string,
 *     errorResponses?: array<int|string,ResponseEntry>,
 *     requestBody?: array{type:string,nullable:bool,required:bool,rules?:array<string,mixed>,encoding?:'json'|'text'|'binary'}|null,
 *     schemaNullable?: bool,
 *     noContentAllowed?: bool,
 *     validation?: array<array-key, array<string, mixed>>,
 *     serverUrl?: string|null,
 *     requestMediaType?: string,
 *     bodySerialization?: array<string,'multi'|'csv'|'ssv'|'tsv'|'pipes'|'form-object'|'form-object-explode'|'deepObject'|'nested'>,
 *     bodyParts?: array<string,array{contentType:?string,filename?:string,json?:bool,nested?:bool}>,
 *     parameterContent?: array<string,array<array-key,'application/json'|'text/plain'>>,
 *     queryAllowReserved?: list<string>,
 *     pathAllowReserved?: list<string>,
 *     querySerialization?: array<array-key, 'multi'|'csv'|'ssv'|'tsv'|'pipes'|'deepObject'|'nested'|'form-object'|'form-object-explode'>,
 *     servers?: list<array{url:string,name?:string,variables?:array<string,array{default:string,enum?:list<string>}>}>,
 *     responseHeaders?: array<int|string,array<string,array{type:'string'|'integer'|'number'|'boolean'|'array',items?:'string'|'integer'|'number'|'boolean',required?:bool,rules?:array<string,mixed>}>>,
 * }
 */
final readonly class Operation
{
    /** Values an operation inherits when it does not declare them. */
    public const array DEFAULTS = [
        'security' => [],
        'success' => [200],
        'errors' => [],
        'responseType' => null,
        'schemaNullable' => false,
        'noContentAllowed' => false,
        'validation' => [],
        'serverUrl' => null,
        'querySerialization' => [],
        'requestMediaType' => 'application/json',
        'bodySerialization' => [],
        'bodyParts' => [],
        'responseTypes' => [],
        'pathSerialization' => [],
        'headerSerialization' => [],
        'queryAllowReserved' => [],
        'pathAllowReserved' => [],
        'parameterContent' => [],
        'responseValidation' => [],
        'requestBody' => null,
        'responseMediaType' => 'application/json',
        'errorResponses' => [],
        'responseEncoding' => 'json',
        'responseHeaders' => [],
        'servers' => [],
    ];

    /** Response encodings delivered lazily as a generator instead of a decoded value. */
    public const array STREAMING_ENCODINGS = ['jsonl', 'json-seq', 'sse'];

    /** "METHOD path", unless the operation names itself. */
    public string $label;

    /**
     * @param list<array<string, list<string>>> $security Alternatives are OR; schemes within one entry are AND.
     * @param array<string,array<array-key,'application/json'|'text/plain'>> $parameterContent Parameter media types grouped by location.
     * @param array<string,mixed> $responseValidation Rules for a legacy/single JSON response.
     * @param array{type:string,nullable:bool,required:bool,rules?:array<string,mixed>,encoding?:'json'|'text'|'binary'}|null $requestBody Native JSON body contract.
     * @param list<string> $queryAllowReserved Query names whose data uses reserved expansion.
     * @param list<string> $pathAllowReserved Path parameters that take the rest of the path: their `/` is kept (a catch-all such as `{url_path}`).
     * @param array<int|string,ResponseEntry> $errorResponses Declared general error payloads.
     * @param list<int|string> $success Statuses that are not errors.
     * @param array<int|string, ?string> $errors Status (or 'default') => error model class.
     * @param array<array-key, array<string, mixed>> $validation Parameter name => rules.
     * @param array<string,'multi'|'csv'|'ssv'|'tsv'|'pipes'|'form-object'|'form-object-explode'|'deepObject'|'nested'> $bodySerialization Form array field name => wire format.
     * @param array<string,array{contentType:?string,filename?:string,json?:bool,nested?:bool}> $bodyParts Multipart metadata; null MIME accepts the uploaded file's type or octet-stream.
     * @param array<array-key,'csv'|'ssv'|'tsv'|'pipes'|'object'|'object-explode'|'label'|'label-list'|'label-list-explode'|'label-object'|'label-object-explode'|'matrix'|'matrix-list'|'matrix-list-explode'|'matrix-object'|'matrix-object-explode'> $pathSerialization Path list name => simple CSV expansion.
     * @param array<array-key,'csv'|'ssv'|'tsv'|'pipes'|'object'|'object-explode'> $headerSerialization Header list name => raw simple CSV expansion.
     * @param array<int|string,ResponseEntry> $responseTypes Explicit status-specific JSON types; null type means no body.
     * @param array<array-key, 'multi'|'csv'|'ssv'|'tsv'|'pipes'|'deepObject'|'nested'|'form-object'|'form-object-explode'> $querySerialization Query list name => normalized wire format.
     * @param array<int|string,array<string,array{type:'string'|'integer'|'number'|'boolean'|'array',items?:'string'|'integer'|'number'|'boolean',required?:bool,rules?:array<string,mixed>}>> $responseHeaders Declared response headers by status, range or default.
     * @param list<array{url:string,name?:string,variables?:array<string,array{default:string,enum?:list<string>}>}> $servers Selectable servers for this operation (first is the default); URLs may be relative to the client base URL or templates. Mutually exclusive with $serverUrl.
     */
    private function __construct(
        public string $method,
        public string $path,
        ?string $label = null,
        public array $security = self::DEFAULTS['security'],
        public array $success = self::DEFAULTS['success'],
        public array $errors = self::DEFAULTS['errors'],
        public ?string $responseType = self::DEFAULTS['responseType'],
        public bool $schemaNullable = self::DEFAULTS['schemaNullable'],
        public bool $noContentAllowed = self::DEFAULTS['noContentAllowed'],
        public array $validation = self::DEFAULTS['validation'],
        public ?string $serverUrl = self::DEFAULTS['serverUrl'],
        public array $querySerialization = self::DEFAULTS['querySerialization'],
        public string $requestMediaType = self::DEFAULTS['requestMediaType'],
        public array $bodySerialization = self::DEFAULTS['bodySerialization'],
        public array $bodyParts = self::DEFAULTS['bodyParts'],
        public array $responseTypes = self::DEFAULTS['responseTypes'],
        public array $pathSerialization = self::DEFAULTS['pathSerialization'],
        public array $headerSerialization = self::DEFAULTS['headerSerialization'],
        public array $queryAllowReserved = self::DEFAULTS['queryAllowReserved'],
        public array $parameterContent = self::DEFAULTS['parameterContent'],
        public array $responseValidation = self::DEFAULTS['responseValidation'],
        public ?array $requestBody = self::DEFAULTS['requestBody'],
        public string $responseMediaType = self::DEFAULTS['responseMediaType'],
        public array $errorResponses = self::DEFAULTS['errorResponses'],
        public string $responseEncoding = self::DEFAULTS['responseEncoding'],
        public array $responseHeaders = self::DEFAULTS['responseHeaders'],
        public array $servers = self::DEFAULTS['servers'],
        public array $pathAllowReserved = self::DEFAULTS['pathAllowReserved'],
        /**
         * @internal Which keys the generated array gave; read it through declares().
         * @var list<string>
         */
        public array $declared = [],
    ) {
        if ($servers !== [] && $serverUrl !== null) {
            throw new \InvalidArgumentException('An operation declares either serverUrl or servers, not both.');
        }
        $this->label = $label ?? $method . ' ' . $path;
    }

    /** @param OperationSpec $spec */
    public static function fromArray(array $spec): self
    {
        /** @var array<string, mixed> $untyped The metadata comes from generated code; check it as data. */
        $untyped = $spec;
        if (array_key_exists('declared', $untyped)) {
            throw new \InvalidArgumentException('An operation cannot declare "declared": it records which keys were given.');
        }
        return new self(...$spec + ['declared' => array_map('strval', array_keys($spec))]);
    }

    /**
     * Whether the generated array gave this key, as opposed to leaving it at its default.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     */
    public function declares(string $key): bool
    {
        return in_array($key, $this->declared, true);
    }

    /** The error model for a failed status: its own entry, then the 'default' one. */
    public function errorTypeFor(int $status): ?string
    {
        return self::select($this->errors, $status);
    }

    /**
     * Declared error response for a status. With `alternatives`, the one matching the received
     * Content-Type; when none matches the payload is left undecoded (type null) so the HTTP failure survives.
     *
     * @return Representation|null
     */
    public function errorResponseFor(int $status, ?string $contentType = null): ?array
    {
        $entry = self::select($this->errorResponses, $status);
        return $entry === null ? null : (self::alternative($entry, $contentType) ?? ['type' => null, 'schemaNullable' => false]);
    }

    /**
     * Declared success response for a status. With `alternatives`, the one matching the received
     * Content-Type (the first when the response names none).
     *
     * @return Representation|null
     * @throws \UnexpectedValueException When the response media type is not among the declared alternatives.
     */
    public function responseTypeFor(int $status, ?string $contentType = null): ?array
    {
        $entry = self::select($this->responseTypes, $status);
        if ($entry === null) {
            return null;
        }
        return self::alternative($entry, $contentType)
            ?? throw new \UnexpectedValueException(
                "Response media type '" . ($contentType ?? '') . "' is not declared for {$this->label} (status $status).",
            );
    }

    /**
     * @param ResponseEntry $entry
     * @return Representation|null Null when alternatives exist and none matches.
     */
    private static function alternative(array $entry, ?string $contentType): ?array
    {
        $alternatives = $entry['alternatives'] ?? [];
        if ($alternatives === []) {
            return $entry;
        }
        $declared = array_map(static fn (array $alternative): string => $alternative['mediaType'], $alternatives);
        $chosen = MediaType::select($contentType, $declared);
        return $chosen === null ? null : $alternatives[array_search($chosen, $declared, true)];
    }

    /** @internal Used by the runtime itself; not covered by the backward-compatibility promise. */
    public static function isStreamingEncoding(?string $encoding): bool
    {
        return in_array($encoding, self::STREAMING_ENCODINGS, true);
    }

    /**
     * The representations a response entry offers: its alternatives, or the entry itself when it has none.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     * @param ResponseEntry $entry
     * @return list<Representation>
     */
    public static function representations(array $entry): array
    {
        return ($entry['alternatives'] ?? []) ?: [$entry];
    }

    /** Whether any declared success representation streams, so the transport must not buffer the body. */
    public function streamsResponse(): bool
    {
        if (self::isStreamingEncoding($this->responseEncoding)) {
            return true;
        }
        foreach ($this->responseTypes as $entry) {
            foreach (self::representations($entry) as $representation) {
                if (self::isStreamingEncoding($representation['encoding'] ?? null)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return array<string,array{type:'string'|'integer'|'number'|'boolean'|'array',items?:'string'|'integer'|'number'|'boolean',required?:bool,rules?:array<string,mixed>}> */
    public function responseHeadersFor(int $status): array
    {
        return self::select($this->responseHeaders, $status) ?? [];
    }

    /**
     * @template T
     * @param array<int|string,T> $entries
     * @return T|null
     */
    private static function select(array $entries, int $status): mixed
    {
        if ($entries === []) {
            return null;
        }
        foreach ([$status, intdiv($status, 100) . 'XX', 'default'] as $key) {
            if (array_key_exists($key, $entries)) { return $entries[$key]; }
        }
        return null;
    }

    /**
     * HTTP body eligibility is independent of the declared JSON/media schema.
     *
     * @internal Generator contract: used by sdk-generator of the same major version.
     */
    public static function allowsResponseBody(string $method, int $status): bool
    {
        return strtoupper($method) !== 'HEAD' && $status >= 200 && !in_array($status, [204, 205, 304], true);
    }

    public function succeeded(int $status): bool
    {
        return in_array($status, $this->success, true)
            || in_array(intdiv($status, 100) . 'XX', $this->success, true)
            || ($status >= 200 && $status < 300 && in_array('default', $this->success, true));
    }
}
