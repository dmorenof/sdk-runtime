<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Security;

/** @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md). */
final class SecurityApplier
{
    /**
     * Applies the first requirement the configured credentials can satisfy. An empty requirement means the
     * operation may be called without credentials.
     *
     * @param list<array<string, list<string>>> $requirements Alternatives are OR; schemes within one entry are AND.
     * @param array<string, array{type:string,scheme:?string,location:?string,parameterName:?string}> $schemes
     */
    public static function apply(SecurityCredentials $credentials, array $requirements, array $schemes): AppliedSecurity
    {
        $insufficient = null;
        foreach ($requirements as $requirement) {
            if ($requirement === []) {
                return new AppliedSecurity();
            }
            $selected = self::satisfy($credentials, $requirement, $schemes);
            if ($selected !== null) {
                try {
                    return self::build($selected);
                } catch (InsufficientScopeException $lacking) {
                    $insufficient ??= $lacking; // Another alternative may need less: try it before giving up.
                }
            }
        }
        if ($insufficient !== null) {
            throw $insufficient;
        }
        if ($requirements === []) {
            return new AppliedSecurity();
        }
        throw new \InvalidArgumentException('No configured credentials satisfy this operation security requirement.');
    }

    /**
     * Each scheme of a requirement with its definition and credential, or null when one has no credential.
     *
     * @param array<string, list<string>> $requirement
     * @param array<string, array{type:string,scheme:?string,location:?string,parameterName:?string}> $schemes
     * @return list<array{string, array{type:string,scheme:?string,location:?string,parameterName:?string}, string|BasicAuthCredentials|TokenProviderInterface|ClientCertificate, list<string>}>|null
     */
    private static function satisfy(SecurityCredentials $credentials, array $requirement, array $schemes): ?array
    {
        $selected = [];
        foreach ($requirement as $name => $scopes) {
            $credential = $credentials->forScheme($name);
            if ($credential === null) {
                return null;
            }
            $scheme = $schemes[$name] ?? throw new \LogicException("Missing generated security scheme $name.");
            $selected[] = [$name, $scheme, $credential, $scopes];
        }
        return $selected;
    }

    /**
     * @param list<array{string, array{type:string,scheme:?string,location:?string,parameterName:?string}, string|BasicAuthCredentials|TokenProviderInterface|ClientCertificate, list<string>}> $selected
     */
    private static function build(array $selected): AppliedSecurity
    {
        $headers = [];
        $query = [];
        $providers = [];
        $certificate = null;
        foreach ($selected as [$name, $scheme, $credential, $scopes]) {
            if ($scheme['type'] === 'mutualTLS') {
                if (!$credential instanceof ClientCertificate) {
                    throw new \InvalidArgumentException("Mutual TLS credential $name must be a ClientCertificate.");
                }
                if ($certificate !== null && $certificate !== $credential) {
                    throw new \InvalidArgumentException("Conflicting client certificates for mutual TLS scheme $name.");
                }
                $certificate = $credential;
            } elseif (($scheme['type'] === 'http' && $scheme['scheme'] === 'bearer') || in_array($scheme['type'], ['oauth2', 'openIdConnect'], true)) {
                if ($credential instanceof TokenProviderInterface) {
                    $providers[] = $credential;
                    $provider = $credential;
                    $credential = $provider->accessToken();
                    self::assertScopes($name, $scopes, $provider);
                }
                if (!is_string($credential) || $credential === '') {
                    throw new \InvalidArgumentException("Bearer credential $name must be a nonempty string or a token provider.");
                }
                self::addHeader($headers, 'Authorization', 'Bearer ' . $credential);
            } elseif ($scheme['type'] === 'http' && $scheme['scheme'] === 'basic') {
                if (!$credential instanceof BasicAuthCredentials) {
                    throw new \InvalidArgumentException("Basic credential $name must be BasicAuthCredentials.");
                }
                self::addHeader($headers, 'Authorization', 'Basic ' . base64_encode($credential->username() . ':' . $credential->password()));
            } elseif ($scheme['type'] === 'apiKey') {
                self::applyApiKey($name, $scheme, $credential, $headers, $query);
            } else {
                throw new \LogicException("Unsupported generated security scheme $name.");
            }
        }
        return new AppliedSecurity($headers, $query, $providers, $certificate);
    }

    /**
     * Fails before the call when the token is known to lack a scope the operation requires. A provider that does not
     * say which scopes its token has is trusted: nothing can be checked, and the API has the last word.
     *
     * @param list<string> $required
     */
    private static function assertScopes(string $name, array $required, TokenProviderInterface $provider): void
    {
        if ($required === [] || !$provider instanceof ScopeAwareTokenProvider) {
            return;
        }
        $granted = $provider->grantedScopes();
        if ($granted === null) {
            return;
        }
        $missing = array_values(array_diff($required, $granted));
        if ($missing !== []) {
            throw new InsufficientScopeException($name, $missing, $granted);
        }
    }

    /**
     * @param array{type:string,scheme:?string,location:?string,parameterName:?string} $scheme
     * @param array<string, string> $headers
     * @param array<string, string> $query
     */
    private static function applyApiKey(string $name, array $scheme, string|BasicAuthCredentials|TokenProviderInterface|ClientCertificate $credential, array &$headers, array &$query): void
    {
        if (!is_string($credential) || $credential === '') {
            throw new \InvalidArgumentException("API key credential $name must be a nonempty string.");
        }
        $parameterName = $scheme['parameterName'] ?? throw new \LogicException("API key scheme $name declares no parameter name.");
        match ($scheme['location']) {
            'header' => self::addHeader($headers, $parameterName, $credential),
            'cookie' => $headers = \SDKGenerator\Runtime\CookieHeader::merge($headers, ['Cookie' => \SDKGenerator\Runtime\CookieHeader::pair($parameterName, $credential)]),
            'query' => self::addQuery($query, $parameterName, $credential),
            default => throw new \LogicException("Unsupported generated API key location for $name."),
        };
    }

    /** @param array<string, string> $headers */
    private static function addHeader(array &$headers, string $name, string $value): void
    {
        foreach ($headers as $existingName => $existingValue) {
            if (strcasecmp($existingName, $name) === 0) {
                if ($existingValue !== $value) {
                    throw new \InvalidArgumentException("Conflicting security values for header $name.");
                }
                return;
            }
        }
        $headers[$name] = $value;
    }

    /** @param array<string, string> $query */
    private static function addQuery(array &$query, string $name, string $value): void
    {
        if (array_key_exists($name, $query) && $query[$name] !== $value) {
            throw new \InvalidArgumentException("Conflicting security values for query parameter $name.");
        }
        $query[$name] = $value;
    }
}