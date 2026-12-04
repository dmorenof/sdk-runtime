# Changelog

## [Unreleased]

## [2.0.0] — 2026-12-04

- **Breaking: new namespace `SDKGenerator\Runtime`** (it was `Dmorenof\SdkRuntime`). Every class keeps its name and its place under the namespace (`Dmorenof\SdkRuntime\Transport\RetryPolicy` is now `SDKGenerator\Runtime\Transport\RetryPolicy`); nothing else changes: same behavior, same signatures, same package name (`sdk-generator/sdk-runtime`). There is no alias for the old namespace. To migrate, replace `Dmorenof\SdkRuntime\` with `SDKGenerator\Runtime\` in your code and update the generated SDKs to their versions that require `^2.0.0` (or regenerate with sdk-generator 2.0.0); see [docs/MIGRATING.md](docs/MIGRATING.md). Released as a major version so that `^1.x` constraints never receive the rename on `composer update`.
- Internal: `ResponseHeaders` tells an empty header list by its lines instead of by the joined string (same result), because PHPStan 2.4 reads the old check as always false.
- **Benchmarks re-measured (2026-12-04) with 1.16.0 and generator 1.19.0**: README, `docs/why.md` and `docs/AUDIT.md` carry the new figures, and sizes are now always "everything installed" (real bytes of code and production dependencies). The audit workflows default to `main` instead of a deleted branch, and keep the OpenAPI Generator jar in the Actions cache with longer retries, because Maven Central answers 429 to shared runners at times. Every benchmark of the project is listed in the generator's `benchmark/README.md`.

## [1.16.0] — 2026-12-03

- **Unions are resolved by marks, not by walking schemas.** A generated `AnyOf`/`OneOf` can declare `SELECTOR`: for each branch, the JSON types it accepts (`json`), the members an object must carry (`required`), the members limited to a few values (`enum`, such as `object: customer` or `deleted: true`) and the rules of a scalar (`rules`). A value is offered only to the branches whose marks it carries, and each of those is built; the branch's own type checks the rest as it is built. Order of decision: a declared discriminator with a known tag picks the branch directly; otherwise the marks; where those do not tell branches apart, the marks of members' values (`deep`, `items`) and the members each declares (`members`): the strictly narrowest branch that declares every member the value carries, then `FALLBACK`, the model they all extend (a Cat or Dog that says neither is a Pet); a value that shows nothing that decides is refused, naming the branches, instead of guessing. No schema, and none of the schemas it reaches, is kept in the class. Measured on Stripe (generator from the same branch, PHP 8.4, median of 9 fresh processes): first call of `GET /v1/customers/{id}` 14.5 → 5.0 ms without OPcache and 4.1 → 1.6 ms with its file cache, memory 6.3 → 1.3 MB; a list of 100 charges 40.5 → 8.0 ms first call, 2.7 → 1.8 ms warm, 18.1 → 2.0 MB. Both versions pick the same branches.
- **Fix: a nullable union property takes null.** A property whose union is nullable beside its `anyOf` (`nullable: true`, as Stripe writes `charge.application`) refused `null` with «Expected at least one anyOf match», so a list of Stripe charges failed to read. `Hydrator` now returns null for a nullable property before asking the union.
- `BRANCH_SCHEMAS`/`SCHEMA_DEFINITIONS` still work as before (whole-schema check, for SDKs generated earlier or with the generator's `--union-schemas`). Additive: constants `SELECTOR` and `FALLBACK` of `AnyOf`.

## [1.15.0] — 2026-12-03

- **New package name: `sdk-generator/sdk-runtime`.** The repository moved to the [sdk-generator](https://github.com/sdk-generator) organization. Install it with `composer require sdk-generator/sdk-runtime`; the package declares `replace: dmorenof/sdk-runtime`, so SDKs that still require the old name resolve to it. `dmorenof/sdk-runtime` is abandoned in favour of the new name. The namespace (`Dmorenof\\SdkRuntime\\`) and the code are unchanged.
- Requires `sdk-generator/typed-array` `^1.4.0` (the new name of `typedarray/typedarray`).

## [1.14.2] — 2026-12-02

- **A first call in a fresh process loads less.** About 90 % of a first call without OPcache is compiling the PHP files it loads, so a plain call no longer loads what it does not use: a call without a body does not load `RequestBody` (nor `MediaType`), an operation without security does not load `SecurityApplier`, no credentials and no Cookie header do not load `CookieHeader`, a transport without retries or redirects builds no `RetryPolicy` or `RedirectPolicy`, and turning a failed answer into an `ApiException` moves to `Execution\ResponseFailure`, which a successful call never loads. Six files fewer in the process (74 → 67). Measured with `audit/bench-cold.php` (PHP 8.4, median of 41 fresh processes, against OpenAPI Generator 7.26): first call 5.1 → 4.5 ms without OPcache (1.41× → 1.25×) and 1.57 → 1.40 ms with OPcache's file cache (1.34× → 1.19×). No behavior change. `ColdPathTest` guards the list.
- Internal only (`@internal`, not covered by the compatibility promise): `ResponseDecoder::failure()` is now `ResponseFailure::of()`, and `ParameterValues::plain()` moved to `InputBuilder`.
- The manual workflow `Audit speed` has a `cold` option that runs the first-call measurement on the runner.

## [1.14.1] — 2026-11-25

- **Type only: `TypedArray` and `Map` are generic.** `Dmorenof\SdkRuntime\TypedArray` was declared `@extends \TypedArray\TypedArray<mixed>` and `Map` returned `mixed`, so every item of a collection was `mixed` for static analysis (`$holiday->name` was an error at PHPStan max). Both now have `@template TValue = mixed` (the default keeps `TypedArray` and `Map` valid without arguments): a class that extends them with `@extends TypedArray<Item>` gives typed items. Nothing changes at run time. The generator 1.15.4 writes that line in every collection and map it generates.

## [1.14.0] — 2026-11-25

- **Fix: events and lines of a streamed answer reach the caller when they arrive.** With the default Guzzle client, a chunked answer (the usual form of server-sent events) was delivered late: PHP waits for a whole read on a stream with a filter, so events sent seconds apart reached the caller together, when the answer ended or a buffer filled. The stream decoder now asks such a stream for one byte, which returns as soon as there is one, and takes what is already buffered with it. Found by `RealStreamingResponseTest`.
- Tests on a real socket for large uploads and downloads (`tests/real-streaming-smoke.php`, in `ci/run-tests.sh`), OpenID Connect discovery and signing keys over HTTP (`RealOpenIdTest`), event and JSON-lines streams that arrive over time (`RealStreamingResponseTest`), and mutual TLS with a certificate authority made in the test (`RealMutualTlsTest`).
- **Compressed answers, on by default.** The default HTTP client now sends `Accept-Encoding: gzip, deflate` and decodes what comes back (before, it sent nothing, so a server that compresses on request never did). New option `Configuration::$compression` (default `true`; `false` asks for nothing, and an answer that arrives compressed anyway is still decoded). An answer read as a stream (events, downloads) is asked for with `Accept-Encoding: identity`; a header you set yourself is kept. A `$httpClient` you pass decides for itself. Behavior change: every request now carries the header, which a middleware or a test that compares exact headers will see.
- Additive: `Psr18Options::$compression` (the transport adds the `identity` header for streams when set; off by default for a transport you build yourself).
- Tests on a real socket (`RealTransportTest`, `RealSecurityTest`) with a scripted local server.

## [1.13.0] — 2026-11-25

- **Nested `deepObject` data.** A new wire format, `nested`, writes objects, lists and unions at any depth as `a[b][0][c]=v` (a list item by its index, null as nothing, depth 16 at most, no brackets in a name): in the query (`QuerySerializer`), in `application/x-www-form-urlencoded` bodies (`FormSerializer`, via `bodySerialization`) and, with the part metadata `nested: true`, in `multipart/form-data` as text parts (`MultipartSerializer`). It is what Stripe's contract asks for (`collection_options[fields]`, `custom_fields[0][key]`, `expand[0]`). The existing `deepObject` format is unchanged: one level of scalars, anything deeper is still refused.
- Requires `typedarray/typedarray` `^1.3.1` (before `^1.1`): 1.3 checks whole lists in one loop and validates once per `append()`, and 1.3.1 fixes unserializing collections whose type is set in the constructor.
- A collection with no item rules (almost all of them) no longer calls the rules once per item when it is built, appended to or assigned to: the library's own check is the only pass.
- **Path catch-alls.** An operation can list path parameters in `pathAllowReserved`: their `/` is kept (each segment is still percent-encoded), for a placeholder that takes the rest of the path such as `{url_path}`. Additive.
- Type only: the `$path` argument of `executeArguments()` and `executeBody()` accepts an enum case (the runtime already sent its backing value), so a generated method with an enum path parameter passes static analysis.
- Additive: the new values `'nested'` of the operation metadata (`querySerialization`, `bodySerialization`) and the `nested` key of `bodyParts`. The generator's 1.15.0 emits them; an SDK generated with it needs this version.

## [1.12.1] — 2026-11-24

Documentation only. Sizes are now measured in bytes of PHP (code + dependencies), not with `du`, which counts file-system blocks and punishes many small files. The runtime is paid once: with several APIs on it the total is about half of OpenAPI Generator's (three public APIs: 4.4 MB against 9.1 MB); a single very small API is still larger.

## [1.12.0] — 2026-11-23

**A call only serializes, and an answer is trusted.** Measured against the real Casafari contract, validating answers and requests was most of what made a call slower than OpenAPI Generator's. See D25.

- **Behavior change.** A request is no longer validated when it is sent: its parameters and body are serialized as given. An answer is no longer validated when it is read: no rule, required field, model, collection, map, header or stream-item check. Only PHP's own `TypeError` and an enum's `ValueError` refuse a value, wrapped in `InvalidResponseException`.
- What you put in is still checked where you put it: assigning a property (hook), building a model with `new Model($json)`, changing a collection or map, and `$model->validate()`.
- **Timeouts.** The default HTTP client now has a timeout (`Configuration::$timeout`, 30 s) and a connection timeout (`$connectTimeout`, 10 s); before, a call without a server's answer waited forever. `0` waits without limit. A `httpClient` you pass keeps its own. The OAuth2 token endpoint's default client has 15 s and 5 s, as the discovery and key-set clients already had. Additive API.
- `DTO::isReadingResponse()` (internal) tells collections and maps to skip their rules while an answer is read.
- The query and path parameter classes still have no `set` hooks: a range on a parameter is not checked until the generator emits them.

## [1.11.1] — 2026-11-20

- Fix: `multipleOf` refused valid numbers. The schema validator compares floats with a fixed scale, so 392.4 was not a multiple of 0.00001 (the real answer of a currency-rates API did exactly that, and the whole answer was refused as invalid). A number is now compared with the rounding error a double can carry at its size; integers use the remainder. A value that is not a number is not constrained by it, and a divisor that is not positive is a contract error (`LogicException`).

## [1.11.0] — 2026-11-20

- **ID token validation.** `IdTokenValidator` (`new IdTokenValidator($configuration, $clientId)`, then `validate($idToken, nonce:, accessToken:)`) checks an OpenID Connect ID token the way Core 3.1.3.7 asks: the signature with the keys of the provider's `jwks_uri` (RS256/384/512 and ES256/384/512, through OpenSSL; `none`, `HS*`, `PS*`, `crit` and keys carried by the token are refused; RSA under 2048 bits is not used), `iss`, `aud`/`azp`, `exp`/`iat`/`nbf` with a leeway, `sub`, `nonce` and `at_hash`. It returns an `IdToken` or raises `IdTokenException`. Keys are cached and refetched for an unknown `kid` at most once a minute. See [authentication](docs/authentication.md#id-tokens).
- `OAuth2Token::$idToken` holds the `id_token` of a token response (authorization code, password) or of the implicit fragment, unvalidated. `OpenIdConfiguration` has `jwksUri` and `idTokenSigningAlgorithms`, read from the discovery document.
- Additive API: `IdTokenValidator`, `IdToken`, `IdTokenOptions`, `IdTokenException`; new defaulted trailing parameters of `OAuth2Token` and `OpenIdConfiguration`.

## [1.10.1] — 2026-11-20

- Fix: `OpenIdDiscovery::forIssuer()` refused the document of a provider whose issuer ends in a slash (Auth0 does), because it compared the issuer in the document with the one you gave after removing the slash. The issuer is now matched exactly as given, which is what OpenID Connect Discovery requires; the document's URL is still built from the issuer without its final slash. Give such an issuer with its slash.
- The default HTTP client of the discovery has a 15 s timeout (5 s to connect), so fetching a document cannot hang an application at start-up.

## [1.10.0] — 2026-11-20

- **Scope checking.** The OAuth2 providers (and `OAuth2Implicit`) keep the scopes their token was granted: the `scope` of the token response, or the scopes requested when it names none, and a renewed token keeps its scopes. Before a call is sent, the scopes the operation requires (the contract's `security` requirements) are compared with them, and a missing one raises `InsufficientScopeException` (`scheme`, `missing`, `granted`) without sending anything. Only when the scopes are known: a string token, a provider that is not a `ScopeAwareTokenProvider`, or a token whose scopes were not named or requested are trusted. A scheme with alternatives tries each before failing. `ApiException::missingScopes()` and `isInsufficientScope()` read an `insufficient_scope` challenge (RFC 6750) from a `403`. See [authentication](docs/authentication.md#scopes).
- Additive API: `ScopeAwareTokenProvider`, `InsufficientScopeException`, `OAuth2Token::$scopes`, `ApiException::missingScopes()` and `isInsufficientScope()`. The generator needs no change: it already emits each operation's scopes.

## [1.9.0] — 2026-11-20

- **OpenID Connect discovery.** `OpenIdDiscovery::forIssuer($issuer)` (or `forUrl($openIdConnectUrl)`) fetches the provider's configuration document and `configuration()->endpoints()` gives the `OAuth2Endpoints` the OAuth2 flows take. The document is believed only when it comes over TLS, is a JSON object and names the issuer it was fetched for (or, from a URL, one on the same host); it is kept for an hour and read up to 1 MiB. ID tokens are not validated. An SDK whose contract declares an `openIdConnect` scheme offers `Client::openIdDiscovery($scheme)` (sdk-generator 1.10). See [authentication](docs/authentication.md#openid-connect-discovery).
- Additive API: `OpenIdDiscovery`, `OpenIdConfiguration`, `DiscoveryOptions`, `ApiClient::openIdDiscovery()`; the scheme metadata of a generated client may carry an `openIdConnectUrl`.

## [1.8.0] — 2026-11-19

- **OAuth2 password and implicit grants.** `OAuth2Password` (with `ResourceOwner`) is a token provider for the resource owner password credentials grant: cached, renewed with its refresh token, and a new login when it cannot be renewed. `OAuth2Implicit` builds the authorization URL (`start()`) and takes the token from the fragment of the URL the user was sent back to (`complete()`); it has no refresh token. Both are discouraged by RFC 9700 and dropped by OAuth 2.1: the documentation says so, and says when to use them. See [authentication](docs/authentication.md).
- Additive API: `OAuth2Password`, `OAuth2Implicit`, `ResourceOwner`, `OAuth2Options::withSubject()`.

## [1.7.0] — 2026-11-19

- **Mutual TLS.** A `mutualTLS` security scheme (OpenAPI 3.1) is satisfied with a `ClientCertificate`: `ClientCertificate::fromFiles($certificate, $privateKey, $passphrase)`, which the default Guzzle transport presents in the TLS handshake of each call that requires the scheme (and only to the host the call was made to), or `ClientCertificate::configuredOnTheClient()` for a PSR-18 client or a custom transport that presents its own. See [authentication](docs/authentication.md#mutual-tls-client-certificates).
- Additive API: `ClientCertificate`; `Psr18Transport::sendResponse()` takes an optional third argument, the certificate; `SecurityCredentials::forScheme()` can return a `ClientCertificate`.

## [1.6.1] — 2026-11-19

- Faster calls, no change in behavior (about 6% less time per call on PHP 8.4, measured by the `Audit speed` workflow): when no middleware, default headers, retries or redirects are configured, `Psr18Transport` sends a call as one dispatch instead of going through its layers (the redirect loop, the exchange, the retry loop); and a call with no query string builds its URL without the query serializer.

## [1.6.0] — 2026-11-19

- `Hydrator::models()` (internal) builds a model from each JSON object of a list, for a generated model (sdk-generator 1.8) that has checked every item is an object, so a list of nested models is hydrated without the general dispatch per item.

## [1.5.0] — 2026-11-19

- A model sets the members of a JSON object one at a time through `DTO::assignMember()` (protected, `@internal`). The general version is the one `DTO` already had; a generated model (sdk-generator 1.7) overrides it with a `match` that converts scalars, enum cases, plain nested models and lists of scalars inline and hands every other member to `parent::assignMember()`, so what is accepted, converted or refused does not change.
- A collection class is asked for its item type once instead of building an empty collection each time one is hydrated.
- Measured on PHP 8.4 against the published runtime, with an SDK generated by sdk-generator 1.7: about 9% less time per call (the workflow `Audit speed`, mode "checkout"). Hydrating the answer's models went from about 23% of a call to 16%.

## [1.4.2] — 2026-11-19

- Fix: the documented type of `DTO::OPERATION_FIELDS` was wrong (`location => wire name => property`, not a list), so PHPStan rejected the constant in generated parameter classes.

## [1.4.1] — 2026-11-19

- Fix: a property that has a `set` hook and was never set is no longer reported as `null`. PHP 8.4's `get_object_vars()` does that, so a model with hooks sent explicit nulls for every unset optional field and failed on object parameters; the runtime now reads a model's fields with `foreach`, which leaves them out.

## [1.4.0] — 2026-11-19

- **PHP 8.4 is the minimum.** Generated models check each value as it is assigned or hydrated, with a `set` hook on every property that has rules (sdk-generator 1.6 emits them). A value is checked once, where it enters the model, and never again when a request is sent.
- Models, maps and collections check themselves one level when built; the whole-tree walks on construction, on sending and on reading an answer are removed (`validateNestedValue` is no longer called by the runtime, the deferral counters are gone).
- `json_encode($model)` and `(string) $model` only serialize. `validate()`, `validateForRequest()` and `validateForResponse()` stay as the explicit, whole check.
- A model declares its empty defaults once, in `DTO` (`PROPERTY_MAP`, `WIRE_PROPERTY_MAP`, `READ_ONLY_FIELDS`, `WRITE_ONLY_FIELDS`, `OPERATION_FIELDS`, `ADDITIONAL_PROPERTIES_VALIDATION`), and generated classes declare only what they set.
- Changed: a `readOnly` field required in an answer is no longer flagged when absent (the wire direction is not tracked while reading); call `validateForResponse()` for that check. Decision D19.

## [1.3.1] — 2026-11-19

- **Validation is simple again.** The 1.3.0 shortcuts and the opt-in hook mode are removed; the rules are checked when a model is built from JSON, when `validate()` is called, and once when a request is sent. `json_encode($model)` and `(string) $model` only serialize. Decision D18 records why. (1.4.0 then moves validation to the moment a value is assigned: see D19.)
- `json_encode($model)` and `(string) $model` no longer validate: they only serialize. Call `validate()` first if you need the check.
- Decision D18 records why.

## [1.2.0] — 2026-11-18

- **Enum parameters.** A path, query, header or cookie value may be a backed enum case, or a list of them; the request carries the backing value. Before, an enum case in a parameter was refused. sdk-generator 1.5 generates enums for parameters whose schema lists its values.
- `DTO` declares `REQUIRED_FIELDS` as an empty list, like the other defaults, and reads it directly. A model that requires nothing leaves it out (sdk-generator 1.4 does); a model that requires fields declares it as `public const array`, as before.
- Decision D16 recorded: generated code follows the contract, even where it looks wrong.

## [1.1.2] — 2026-11-18

- Faster calls (about 20% less time per call than 1.0.0 on a mocked request): what the client works out about an operation (the `Accept` header, whether its parameter metadata was checked, which statuses succeed and which entry describes each answer) is computed once per operation and reused; `lastResponse()` builds its headers view only when it is asked for; enum fields are no longer walked when validating a model. No behavior change.

## [1.1.1] — 2026-11-18

- Requires `typedarray/typedarray` `^1.1` (before `^1.0`). Version 1.1 of that package validates `exchangeArray()` and unserialization, accepts interfaces and union types, and is generic; the runtime's `TypedArray` now binds that generic parameter so PHPStan max passes against it.
- The check that runs after a release uses the 1.1 client API.

## [1.1.0] — 2026-11-18

This software has no users yet, so these changes ship as a minor release instead of a new major (see D15 in [docs/DECISIONS.md](docs/DECISIONS.md)). They follow the design review in [docs/DECISIONS.md](docs/DECISIONS.md): no function takes more than four arguments, options travel in configuration objects, and a client never changes after it is created. How to move from 1.0.0: [docs/MIGRATING.md](docs/MIGRATING.md). Generated SDKs need the matching sdk-generator release.

- **Client**: `ApiClient::connect()` and the constructor take a `Configuration` (or a base URL string). `Configuration` gains `retryPolicy`, `redirectPolicy`, `server` and `serverVariables`. Removed: `withMiddleware()`, `withRetryPolicy()`, `withRedirectPolicy()`, `useServer()`, `withServerVariables()`, and the protected `$baseUrl` and `$serverOverrides`.
- **Execution**: `executeArguments($operation, $path, $parameters, $body)`, `executeBody($operation, $body, $path, $parameters)` and `executeOperation($operation, RequestInput $input)` replace the 5- and 6-argument versions. New `RequestInput`.
- **OAuth2**: `OAuth2ClientCredentials` and `OAuth2AuthorizationCode` take `(OAuth2Endpoints, OAuth2Client, OAuth2Options)`. The authorization request lifetime is fixed at 10 minutes.
- **ApiException**: `new ApiException($response, $operation, $payload, $previous)`; `error` is derived from `payload`. `ApiException::fromResponse()` is gone.
- **Transport**: `new Psr18Transport($client, new Psr18Options(defaultHeaders:, middleware:, retryPolicy:, redirectPolicy:, sleeper:))`; the setters and `addMiddleware()` are gone; `sendResponse()` takes a PSR-7 request.
- **Operation**: constructed only through `Operation::fromArray()`.
- **Responses**: a field the schema does not declare is ignored when reading an answer (hand-built models stay strict); a success body that does not fit (empty, not JSON, wrong type, missing field, unknown enum value) throws one `InvalidResponseException` with the raw response and the original failure as its previous exception; response models are validated once instead of once per level.
- **Operations**: generated code calls `self::operation(self::GET_BY_ID)`, which builds each `Operation` once per resource class and route; the execute methods also accept an `Operation`.
- **Speed**: about 25% less time per call than 1.0.0 (class kinds and property types are looked up once per class, collection items are validated once, empty rule sets cost nothing). Memory is unchanged. See [docs/AUDIT.md](docs/AUDIT.md) for the comparison with OpenAPI Generator, including where it is still slower.
- **Internals** (not public API): request building, response decoding and server choice moved out of `ApiClient` into `Execution\*`; `SecurityApplier::apply()` returns an `AppliedSecurity`; several long methods were split.

## [1.0.0] — 2026-11-11

First stable release. From here the public API follows Semantic Versioning (see docs/PUBLIC_API.md; the frozen surface is tests/Fixtures/public-api.txt). It accumulates the former 0.2.0 development line: OAuth2 (client credentials, authorization code with PKCE), opt-in retries and redirects, typed response headers, representation selection, relative and dynamic servers, format validation, streaming and the cleanups listed below. Generated SDKs from sdk-generator 1.0.0 require `^1.0.0`.


- Share schema compilation with the generator and accept JSON-encoded declarative guards without losing object/list identity. Disable implicit defaults and Opis execution extensions; format remains an annotation.
- Evaluate model guards against original input JSON and retain validation on mutable values, explicit null bodies and composition direction.
- Extend native union hydration to stdClass/array without converting wire types; delegate enum equality to Opis, including nullable assertions and composition evaluation.
- Centralize HTTP response body eligibility for HEAD and bodyless statuses, skip incompatible payload decoding while preserving raw error status/response, and reject actual TRACE request bodies.
- Coordinated generator implementation is in release/0.2.0. No tests, analysis or release run for this accumulated development, at the user's request; stable runtime remains v0.31.0.
- Add OAuth2 client credentials (RFC 6749 section 4.4): `OAuth2ClientCredentials` obtains, caches and renews tokens over any PSR-18 client, with HTTP Basic or body client authentication, scopes and refresh-token renewal that falls back to a new grant when the refresh token is rejected.
- Add `TokenProviderInterface`, `TokenStoreInterface`, `InMemoryTokenStore` and `OAuth2Token`. `SecurityCredentials` accepts a provider wherever a bearer token string is accepted; `SecurityApplier` applies provider tokens to `http bearer`, `oauth2` and `openIdConnect` schemes. Existing string credentials behave as before.
- `ApiClient` replays a request once with a renewed token after a 401 when a token provider was used and the body is replayable. Static tokens are never replayed. Secrets stay out of debug output and error messages.
- OpenID Connect discovery, scope checking and mTLS remain pending (see pendientes.md); the interactive authorization code flow is described below.
- Add opt-in `RetryPolicy` for the PSR-18 transport (`ApiClient::withRetryPolicy()`): retries 429/502/503/504 and network errors for idempotent methods only by default, with exponential backoff and equal jitter, honoring `Retry-After` (seconds or HTTP date) up to a cap; non-seekable bodies are never replayed. Disabled unless configured.
- Expose typed response headers: `ApiClient::lastResponse()` returns the last response's status and a case-insensitive `ResponseHeaders` view. Operations may append `responseHeaders` metadata (by status, range or default) declaring `string`/`integer`/`number`/`boolean`/simple-list headers, required flags and rules; `get()` converts and validates on demand, so a malformed header never discards a successful body. `Set-Cookie` lines are parsed with Guzzle's `SetCookie` and stay separate on the PSR-18 transport (legacy transports join repeated lines). Signatures of `execute*` are unchanged.
- Add an opt-in redirect policy (`RedirectPolicy`, `ApiClient::withRedirectPolicy()`), applied by the PSR-18 transport on every hop (middleware included). By default nothing changes: redirects are not followed and the 3xx is returned, as before (Guzzle's PSR-18 `sendRequest()` never follows them). `new RedirectPolicy()` follows up to 5 of 301/302/303/307/308 with a `Location`; 301/302 turn POST into GET, 303 turns any method except HEAD into GET, 307/308 keep method and body (a non-seekable body is never resent: the 3xx is returned). Safeguards: no https→http downgrade, only `http(s)` targets without embedded credentials, and only an allowlist of safe headers crosses origins (so `Authorization`, `Cookie` and API-key headers never reach another host). `RedirectPolicy::none()` returns the 3xx untouched. Violations raise `RedirectException` carrying the response. 301/302 keep non-POST methods (RFC 9110).
- Select the response representation from several declared alternatives: response and error entries may append `alternatives` (each with `mediaType`, type, nullability, rules and encoding). The actual `Content-Type` picks the most specific match (exact, `application/*+json`, `text/*`, `*/*`; parameters ignored; ties keep declaration order); a response without `Content-Type` uses the first alternative. `Accept` lists every alternative, ranges last. An undeclared success media type raises `UnexpectedValueException`; an undeclared error media type keeps the HTTP failure with a null `payload`. New `MediaType` helper and `HttpResponse::header()`. Entries without `alternatives` behave as before. Structured XML/CSV models, charset transcoding and q-value weighting are not part of this selection.
- Freeze the public API ahead of 1.0.0: [docs/PUBLIC_API.md](docs/PUBLIC_API.md) defines the stable surface, the generator contract and the internal classes (now tagged `@internal`: `Hydrator`, `JsonHydrator`, `Serializer`, `SchemaValidator`, `QuerySerializer`, `FormSerializer`, `MultipartSerializer`, `Discriminator`, `MediaType`, `SecurityApplier`, and `ServerUrl`, `CookieHeader`, `Constraints` as generator-only helpers), together with the SemVer and deprecation policy. A reflection snapshot (`tests/Fixtures/public-api.txt`, regenerate with `php ci/api-snapshot.php`) and `PublicApiTest` make any API change visible. No runtime behavior changes.
- Support relative and dynamic servers. An operation `serverUrl` may be relative (resolved against the client base URL as a directory, RFC 3986) and an operation may declare selectable `servers` with templated variables (`default`, `enum`) and optional names. New `ApiClient::useServer()`, `withServerVariables()` (inherited by `resource()`), root `SERVERS` and `serverUrl()` to build a base URL, and `ServerUrl::resolve()`/`expand()`. Variable values are checked against their enum and cannot change the URL structure; `serverOverrides` apply to the final expanded URL; an operation cannot declare both `serverUrl` and `servers`. Behavior change: a relative `serverUrl` used to fail and now resolves; templates in a plain `serverUrl` still fail. `ServerUrl::normalize()` is unchanged.
- Add explicit `format` assertions through a new declarative rule (`'format' => 'date-time'`), so formats stay annotations unless a rule asks for them. `FormatValidator` delegates to the maintained Opis format resolver (`date`, `time`, `date-time`, `duration`, `email`, `hostname`, `ipv4`, `ipv6`, `uri`, `uri-reference`, `uuid`, `json-pointer`, `regex` and their IDN/IRI variants) and adds the OpenAPI formats Opis lacks: `byte` (base64) and `int32`/`int64` ranges. Unknown formats and formats that do not apply to the value's type never fail (`float`, `double`, `password`, `binary`, vendor formats). Works for model fields, parameters, responses and list items. See [docs/FORMATS.md](docs/FORMATS.md) for the policy and the Opis differences (optional offset in `time`/`date-time`, optional `P` in `duration`).
- Add streaming. Raw text/binary request bodies accept non-seekable readable PSR-7 streams, sent once (retries, redirects and token replays skip them); multipart uploads still need seekable streams. A success representation may declare `encoding` `jsonl` (also ndjson), `json-seq` (RFC 7464) or `sse` (`text/event-stream`, new `ServerSentEvent`); the operation then returns a lazy `Generator` that reads the stream in chunks, hydrates and validates each item, bounds a record at 1 MiB, fails on stalled reads instead of truncating, and closes the stream when finished or destroyed. `Operation::streamsResponse()` tells the transport not to buffer: `Psr18Transport::sendResponse()` gains a trailing `$stream` flag and calls Guzzle clients with `stream => true`. Errors and bodyless statuses are never streamed. `Accept` includes streaming media types even without an item type. Relaxed: raw non-seekable request bodies used to be rejected.
- Add OAuth2 authorization code with PKCE (RFC 6749 section 4.1, RFC 7636 S256): `OAuth2AuthorizationCode::start()` builds the authorization URL (fresh `state` and verifier, extra parameters that cannot replace protocol ones) and returns an `AuthorizationRequest` to keep in the session; `complete()` rejects expired requests, mismatching or missing `state`, `error` callbacks (code only, server text never echoed) and, when configured, a wrong `iss` (RFC 9207), then exchanges the code with the verifier and stores the token. It is a `TokenProviderInterface`: it renews with the refresh token (following rotation), raises `ReauthorizationRequiredException` when the user must authorize again, and works with the existing 401 replay. Public clients (no secret) send `client_id` in the body; `subject` keeps users apart in a shared store. Endpoint URLs must be https (http only for localhost); redirect URIs may also be private-use schemes with a dot (RFC 8252). `OAuth2ClientCredentials` now shares a new internal `OAuth2TokenEndpoint` and throws `OAuth2Exception` (still a `RuntimeException`); its token URL now also has to be https. The browser redirect itself, OpenID Connect discovery and scope checking are not part of this runtime.
- Cleanup after a review of everything accumulated since 0.31.0 (reuse, single responsibility, efficiency), checked by running the old and the new code side by side on ~10,000 observations (request building, response selection, bodies, parameters, retries, redirects, token flows and a randomized stream-decoding sweep). Only the fixes below changed behavior.
- Fix: `MediaType::normalize()` never matched, because its token pattern contained an unescaped `~` and the pattern uses `~` as delimiter. Every response with `alternatives` ended in a PHP warning and an "undeclared media type" error.
- Fix: an operation declared with the legacy keys `responseEncoding` `jsonl`/`sse` and no `responseType` failed with a `TypeError`.
- Fix: a middleware that sets `Authorization` (or any credential header) put it back on a redirect to another origin. The cross-origin header filter now runs after the middleware, so credentials only travel to the origin of the original call.
- Fix: renewing an authorization-code token no longer treats a server error as "the user must authorize again". Only a rejection by the token endpoint (HTTP 400/401, `OAuth2Exception::isRejection()`) discards the token; anything else keeps it and reaches the caller.
- Faster: `enum` and `const` on string values skip the schema round trip (about 8x on a typical string enum); `StreamDecoder` scans each byte once instead of rescanning accumulated buffers.
- Structure, no change in behavior: `ApiClient::executeRequest()` is now a short script over single-purpose steps (parameters, path, `Accept`, body kind, body serialization, send with token replay, response decoding) and its two transport branches share one path; `Psr18Transport` separates redirect, exchange (middleware) and retry layers, with the redirect rules (`methodAfter()`, `withoutCredentials()`) owned by `RedirectPolicy`; `OAuth2ClientCredentials` and `OAuth2AuthorizationCode` extend one internal `CachedTokenProvider` that owns the token lifecycle; JSON Lines and RFC 7464 decoding share one loop; the response description shapes are declared once as `@phpstan-type` aliases.
- Add `AuthorizationRequest::toArray()`/`fromArray()` to keep an in-flight authorization request in the session, `OAuth2Exception::isRejection()` and status code, `forget()` on `OAuth2ClientCredentials`, and `ServerUrl::isAbsolute()`.
- Behavior change from 0.31.0, already part of the accumulated bodyless-status work and now covered by a test: an operation whose response type is a raw PSR-7 response (`ResponseInterface`) returns `null` for a 204, since there is no body to hand over; 200 and 206 still return the response. Native unions of a scalar with `stdClass` or an array (`int|\stdClass`) are supported, so a test that expected them to be rejected now uses `int|\DateTime`.

## [0.31.0] — 2026-11-10

- Preserve concrete declared MIME types for JSON, opaque text and binary request/success/error codecs. CSV/XML string schemas use raw strings; PNG/PDF and other bounded binary schemas reuse PSR streams. Vendor/problem +json retains JSON hydration with its actual Accept/Content-Type.
- Append optional responseEncoding and per-status encoding metadata without changing earlier constructor positions. Retain legacy binary/text codec inference and header ordering for existing SDKs; explicit codec/media metadata takes precedence.
- Verify actual CSV/XML/vendor JSON exchanges, mixed status codecs, raw errors, a 32 MiB image upload and 32 MiB PDF download under PHP 16 MiB. No XML/CSV model parsing, charset transcoding, wildcard media selection or incompatible representation negotiation is added.

## [0.30.0] — 2026-11-10

- Decode declared HTTP error payloads through existing JsonHydrator, native types, DTO/Map/TypedArray/composition validation and raw text/binary codecs. Append optional Operation errorResponses metadata with exact/range/default selection and bodyless overrides.
- Add readonly ApiException payload while preserving its DTO-only error property, constructor positions and legacy fromResponse path. Valid DTO errors expose the same object through both properties; scalar/null/list/map/enum/composition payloads use payload. Invalid decoding preserves the HTTP response/status and records the cause instead of replacing the HTTP failure.
- Include declared error codecs in Accept and verify actual HTTP, constraints/directions, malformed JSON, bodyless precedence and independent installation. Binary errors remain buffered in the existing HttpResponse; this does not add error-response streaming or arbitrary media negotiation.

## [0.29.0] — 2026-11-10

- Execute text/plain and application/octet-stream native request bodies as raw bytes. Reuse string/PSR-7 stream inputs, existing transport rewinding and middleware; readable seekable streams retain identity and avoid materialization in PSR-18. Legacy transports keep their string fallback.
- Select text/plain response hydration by single or per-status media metadata alongside existing JSON, binary PSR responses and bodyless statuses. Build Accept from declared codecs and retain response constraints. Append optional responseMediaType without changing earlier constructor positions.
- Preserve optional omission versus empty text, reject explicit raw null/non-seekable streams and prevent streams leaking into JSON. Verify actual 32 MiB upload under PHP 16 MiB, mixed response codecs and independent published-package smoke. Raw binary schema constraints and representation negotiation remain unsupported.

## [0.28.0] — 2026-11-10

- Support declared native JSON request bodies: primitive values, null, arrays, maps and existing models/collections. Distinguish body absence from explicit JSON null and enforce required/nullability/constraints before transport.
- Reuse shared argument mapping, nested validation, Serializer and the existing HTTP executor; retain protected executeOperation/executeArguments signatures for consumer overrides. Append optional Operation requestBody metadata without changing constructor positions.
- Preserve query/header/body separation, request-direction model filtering, application/*+json media and mutation checks. Exercise actual HTTP and installed-package smoke; text/binary request bodies and representation negotiation remain separate.

## [0.27.0] — 2026-11-10

- Hydrate primitive PHP unions preserving original JSON kinds, accept finite integral JSON numbers for integers and integer-backed enums, and evaluate declarative boolean/type-set schema guards through existing Opis validation.
- Validate null and post-construction mutations without bypassing false schemas; optional null wire parameters remain omitted, while required parameters cannot silently disappear. Required nullable JSON properties retain JSON null.
- Exercise native schemas, aliases, parameter content and request/response mutations through actual HTTP and an independent installed-package smoke. Object/class unions remain bounded by existing composition support.

## [0.26.1] — 2026-11-10

- Recheck inherited TypedArray item types and rules at validation/serialization boundaries. ArrayObject exchangeArray can bypass append/offsetSet, so boundary validation now delegates item types to the parent library and reapplies declarative rules. The v0.26.0 tag remains immutable.

## [0.26.0] — 2026-11-10

- Reuse maintained opis/json-schema ^2.6.1 for exclusive numeric bounds, multipleOf, uniqueItems, property counts and const instead of adding a second JSON equality/arithmetic implementation. Compile fixed rule sets once; preserve JSON shapes and request/response direction.
- Add declarative model/map/collection constraints and recheck them at hydration/serialization boundaries and after mutations. Nullable const values are validated; composition nullability no longer bypasses const.
- Validate root JSON responses through appended responseValidation metadata or optional per-status rules. Keep old constructor/executor positions and shared collection behavior compatible; direct TypedArray stringification now preserves array shape and validates mutations.
- Verify Unicode code-point length, numeric/object equality, both response metadata paths and actual HTTP in source and installed-package smoke. JSON number precision remains bounded by PHP numeric types.

## [0.25.0] — 2026-11-10

- Complete a form-encoding block through existing QuerySerializer: URL-encoded ssv/tsv/pipes lists and flat object form/exploded/deepObject fields, retaining native form encoding, collision rejection and DTO validation.
- Add JSON multipart part metadata using request-direction DTO/collection serialization and json_encode; Guzzle MultipartStream still builds MIME and preserves uploads/streams. Complex arrays emit repeated JSON parts; explicit JSON scalar parts retain JSON quoting.
- Verify URL/query/header/body separation, Unicode, false/zero, readOnly filtering, nested models, repeated JSON parts and binary bytes with actual HTTP and installed-package smoke. No transport or executor API changes.

## [0.24.0] — 2026-11-10

- Select responses by exact HTTP status, class range and default, in that order, using existing operation metadata. Explicit bodyless errors suppress fallback hydration. Default success applies only to HTTP 2xx.
- Mix JSON, binary PSR-7 streams and bodyless successes by selected status, retaining both transport paths and old metadata behavior. Negotiate JSON/octet-stream when both are declared and preserve binary streams without materialization on PSR-18.
- Verify precedence, typed errors/raw failure retention, exact empty responses, request query/body isolation and real GET/POST HTTP in source and immutable-package smoke.

## [0.23.0] — 2026-11-10

- Support Swagger ssv/tsv/pipes list metadata in path/header through existing QuerySerializer list validation, native encoding and shared ApiClient. Preserve CSV and object formats and executor signatures.
- Percent-encode path delimiters; preserve raw header delimiters and reject ambiguous data or header whitespace that HTTP would trim. Verify GET/POST query/body separation and all three delimiters with actual HTTP and installed-package smoke.

## [0.22.1] — 2026-11-09

- Preserve JSON array shape after removing or explicitly indexing TypedArray elements: append serialized values rather than retaining PHP keys. Map/object keys stay unchanged. Reuse the shared Serializer for root/nested collections, parameters and bodies; verify sparse mutations with real HTTP and installed-package smoke.

## [0.22.0] — 2026-11-09

- Add optional per-location parameterContent operation metadata after existing arguments. Serialize application/json through existing request-direction validation/Serializer/json_encode and text/plain as strings before normal path/query encoding or raw header transmission.
- Support typed model/collection/map parameters without new wrappers or executor signatures. Preserve empty JSON arrays/strings, false/zero, numeric map keys, readOnly filtering and optional-null omission; reject style/media conflicts, malformed headers, invalid JSON and unsupported cookie JSON.
- Assemble text/plain cookie values as RFC6265 raw pairs alongside configured, schema-form and security cookies, without query percent encoding. Verify both transports, mutations and actual GET/POST/scalar-path HTTP in source and installed-package smoke.

## [0.21.0] — 2026-11-09

- Add per-query allowReserved metadata to Operation after existing arguments and reuse QuerySerializer/Guzzle query assembly. Preserve safe reserved characters and valid percent triples in values; names, unflagged parameters and security credentials keep ordinary encoding.
- Support existing primitive lists and flat DTO/Map form/deepObject objects. Reject raw query syntax/illegal URI characters and ambiguous structural delimiters; documented pre-encoding remains the caller's responsibility under OpenAPI Appendix C. RFC1738 reserved expansion is not supported.
- Preserve executor signatures, query/header/cookie/body separation, false/zero/empty/null behavior and existing parameter constraints. Verify both transports, exact wire bytes, credential precedence, mutations and real GET/POST HTTP in source and immutable-package smoke.

## [0.20.0] — 2026-11-09

- Add scalar operation cookies through existing DTO argument execution and percent encoding. Preserve query/body/header independence without changing executor signatures; reject structured values.
- Support raw API key cookie credentials with existing security alternatives/AND selection. Assemble one RFC 6265 Cookie header across operation fields, security and configured headers, preserving case-sensitive cookie names and rejecting malformed/conflicting values without exposing secrets.
- Reuse Guzzle/PSR transport and native parsing/encoding. No cookie jar, response parser or persistence is added. Verify both transports, mutations, conflicts and real HTTP GET/POST in source and installed-package smoke.

## [0.19.0] — 2026-11-09

- Add label/matrix expansion for explicit scalar, list and flat-object path metadata, including both explode modes, finite booleans/numbers, numeric keys, encoded data and empty values. Reuse the existing scalar/list/DTO/Map routines instead of a second URI-template engine.
- Preserve literal path segments in the default Guzzle/cURL client so dot-prefixed empty labels survive transport. Keep injected clients, stream-handler fallback, constructor/executor APIs and existing simple/query/header behavior compatible.
- Verify reference examples from RFC 6570 sections 3.2.5/3.2.7, empty/null/invalid shapes and actual HTTP request targets. Include the real HTTP smoke in source CI and immutable-package installation verification.

## [0.18.0] — 2026-11-09

- Extend the existing flat DTO/Map parameter extraction to simple path/header objects and form query objects. Reuse field serialization, scalar conversion and percent encoding; preserve readOnly filtering, enum values and validation without new transport or object wrappers.
- Add object/object-explode modes to existing path/header metadata and form-object/form-object-explode query modes. Reject expanded query collisions and ambiguous raw header delimiters; retain deepObject and list/legacy execution behavior. Preserve numeric keys, false/zero values and selected native encoding.
- Verify both transports, DTO mutations, typed maps, empty/null/nested policies, query collisions, structural header delimiters and installed-package smoke. Nested objects, cookies and label/matrix remain outside this change.

## [0.17.1] — 2026-11-09

- Preserve numeric path/header list wire names such as 0 after PHP coerces array keys to integers. Model numeric metadata/validation keys honestly and stringify the protocol name before invoking the shared list serializer. Verify both transports and the installed-runtime consumer.

## [0.17.0] — 2026-11-09

- Add optional pathSerialization/headerSerialization CSV list metadata after existing constructor arguments. Reuse scalar-list validation/native item encoding in QuerySerializer::simpleList and the inherited DTO argument executor; keep executeArguments signature unchanged for older SDK overrides.
- Encode path items before comma joining; keep raw simple headers with explicit rejection of commas, control bytes and outer item whitespace. Preserve query/body separation, scalar paths/headers, both transport paths and response behavior. Missing/null path values and lists without metadata fail before HTTP.
- Verify finite scalar lists, exact bytes, encoding/percent/Unicode/slash data, bounds, mutations, empty-list policy, invalid formats, PSR/legacy transport and installed-runtime smoke. Objects, other path/header formats and general nullable/cookie expansion remain pending.

## [0.16.0] — 2026-11-09

- Add optional Operation responseTypes status-to-JSON-type metadata, appended to the constructor without changing existing positional arguments. Select exactly the declared status type/nullability through the existing JsonHydrator; a no-body status returns null.
- Preserve responseType/schemaNullable/noContentAllowed fallback for older SDKs and unmapped statuses, binary PSR responses and typed/raw ApiException errors. Explicit body-bearing statuses reject empty/null/wrong-schema bodies even when another success status permits no content; do not probe alternative schemas.
- Verify both PSR-18 and legacy transport execution, validation, nullable/empty/error cases, partial metadata fallback and independently installed runtime behavior, without new hydrator or response wrappers.

## [0.15.0] — 2026-11-08

- Preserve successful binary response streams through the existing PSR-18 adapter using native ResponseInterface responseType, without a custom download wrapper. Retain status, multi-value headers, empty responses and middleware replacement/rewind behavior.
- Keep JSON hydration, typed/raw ApiException errors, TransportInterface and buffered send() callers compatible. Legacy custom transports adapt via the existing Guzzle Response.
- Add behavior tests plus CI/installed-package 32 MiB download copy/hash smoke under PHP memory_limit=16M. Document client/middleware buffering, temporary disk storage and error-response limits.

## [0.14.0] — 2026-11-08

- Expand binary multipart list fields into repeated parts with the exact same wire name, preserving item order, per-file PSR filename/MIME and raw string bytes. Reuse the existing Guzzle MultipartStream encoder and seekable-stream transport.
- Add the bounded binary item descriptor for native PHP list validation (string or UploadedFileInterface). Revalidate list shape, bounds and mutations; permit PSR objects only in multipart traversal, keeping explicit JSON/urlencoded rejection. Text lists, scalar files and independent-cursor checks retain their behavior.
- Verify mixed inputs, names, per-item MIME conflicts, failed uploads, duplicates, null/empty policies, direction and JSON behavior. Extend CI and installed-package streaming smoke to two independent 16 MiB files (32 MiB aggregate) per request, repeated twice under PHP memory_limit=16M; real default Guzzle/cURL HTTP measured 4 MiB PHP peak and complete files verified by an independent MIME parser.

## [0.13.0] — 2026-11-08

- Preserve Guzzle MultipartStream through the existing PSR-18 adapter instead of casting multipart bodies to strings before sending. Widen Psr18Transport::send contravariantly to accept StreamInterface; keep TransportInterface and legacy custom transports compatible via the existing string fallback. No new transport interface or stream wrapper.
- Rewind seekable request bodies after middleware inspection/replacement and before every PSR-18 send. Reject duplicate PSR stream cursors across parts before they can truncate a subsequent file. Preserve query, headers, body metadata, validations, empty/absent behavior and legacy sends.
- Verify unread streams at the PSR-18 boundary, repeat sends, middleware replacement, legacy custom transport fallback and aliases. Add CI/published-package smokes transferring two 32 MiB multipart bodies under PHP memory_limit=16M; default Guzzle/cURL real HTTP measured a 4 MiB PHP peak, with full bytes checked by an independent MIME parser.
- Document the upload scope: file-backed seekable inputs enable low-memory transfer in the tested standard path; legacy transports, strings, configured clients/middleware and response buffering retain their own memory behavior.

## [0.12.0] — 2026-11-08

- Accept PSR UploadedFileInterface values for multipart binary DTO fields, preserving the existing string input. Reuse Guzzle's UploadedFile/streams and MultipartStream; no new upload wrapper or transport interface.
- Hydrate the explicit string|UploadedFileInterface property union, including nullable properties. Preserve wire names, required/directional rules and mutation validation. JSON serialization rejects upload objects instead of silently emitting empty JSON objects; arbitrary schema unions remain outside this change.
- Null binary part contentType accepts the upload's MIME type or falls back to application/octet-stream. Explicit contract content types remain enforced. Use the client filename with existing safe-name checks, or the declared fallback filename; reject failed uploads and unreadable/non-seekable streams before transport. Seekable streams rewind for repeat sends through Guzzle.
- Multipart requests still buffer complete bodies under the compatible string transport contract. Input streams do not imply streaming HTTP or bounded upload memory. Verify native PSR metadata/bytes, replay, mutations, JSON rejection and immutable installed-package smoke.

## [0.11.1] — 2026-11-08

- Preserve numeric multipart wire names when PHP coerces metadata keys to integers. Reject filename `0`, which older supported Guzzle PSR-7 releases interpret as absent, rather than silently changing file semantics. Add regression coverage before generator adoption.

## [0.11.0] — 2026-11-08

- Add buffered multipart DTO requests using the existing Guzzle PSR-7 MultipartStream, with primitive text fields, repeated primitive lists and binary string file parts. Optional Operation::bodyParts declares static content types and filenames; JSON/form defaults and public transport interfaces remain compatible.
- Preserve binary bytes, wire names, direction filtering, required/value validation and mutation checks. Omit nulls and empty lists, retain empty fields/files, distinguish absent and empty multipart bodies; reject unsupported shapes and unsafe part metadata before transport.
- No streaming/large-file memory guarantees: TransportInterface receives complete string bodies. General per-part headers, nested objects, CSV multipart arrays and request representation negotiation remain outside this slice.

## [0.10.1] — 2026-11-08

- Keep path, query and header buckets separate in the inherited executor so the minimum supported PHPStan version retains each array's exact value types. Remove the result-shape override; wire behavior and public signatures are unchanged.
- Validate both the latest and minimum analysis dependency sets before the generator adopts the shared executor release. The v0.10.0 tag remains immutable.

## [0.10.0] — 2026-11-08

- Move the common generated argument executor and DTO operation-field mapping into ApiClient so new SDKs inherit them once. Add shared Configuration fields for generated configurations to extend while preserving per-SDK defaults/state and public types.
- Reuse Guzzle PSR-7 Query::build for query assembly, retaining only OpenAPI format adaptation, scalar validation and per-item delimiter encoding. Support native RFC3986/RFC1738 encoding selection so forms use urlencode rules directly instead of transforming a completed query string.
- Declare the already-used guzzlehttp/psr7 package as a direct compatible dependency. Keep repeated-key/CSV/delimited/deepObject semantics, boolean text, null omission, percent data, field names, DTO validation and JSON/form payload behavior.
- Existing SDK executor overrides and transport injection remain compatible. Verify inherited execution, independent configuration, encoding and immutable installed runtime behavior; record reuse/inheritance rules in AGENTS.md.

## [0.9.0] — 2026-11-08

- Add URL-encoded form bodies through optional Operation requestMediaType/bodySerialization metadata. Preserve existing JSON defaults and positional querySerialization constructor compatibility.
- Serialize validated DTO request fields using HTML form encoding: spaces as +, escaped literal plus/tilde/percent, scalar backed enums and primitive repeated-key/CSV lists. Preserve wire names, request direction and mutation validation; omit null fields and empty lists, retain empty strings.
- Keep query, headers and body independent. Distinguish absent body (no content type/body) from present empty form (empty bytes with form content type). Reject nested fields, null list items, non-finite values, unsupported modes/media and JSON operations carrying form metadata before transport.
- Verify exact body bytes, headers, legacy behavior and clean installation of the immutable release. Multipart, files, objects and other form encoding styles remain pending.

## [0.8.0] — 2026-11-08

- Add `deepObject` query serialization for flat scalar objects, shared by every HTTP method. Accept stdClass, validated DTOs and typed Maps; use JSON wire names, backed enum values and request-direction filtering.
- Encode brackets and scalar property values once, preserve empty strings, omit absent/null outer parameters and empty objects. Reject nested/null property values, non-finite numbers, bracketed/empty names and collisions with explicit query keys before transport.
- Revalidate DTO/Map mutations before serialization and retain API-key scalar precedence. This does not add HTTP forms, nested deepObject semantics or other object styles.
- Verify encoding, directional fields, mutation rejection, ambiguous names, legacy serializers and the immutable published installation.

## [0.7.0] — 2026-11-08

- Extend normalized query-list formats with `ssv`, `tsv` and `pipes`. Encode separators as `%20`, `%09` and `%7C` so URLs remain RFC3986-compatible; encode item content once and preserve existing repeated-key/CSV behavior.
- Reject items containing their format's space, tab or pipe delimiter before transport, including mutations. These formats cannot distinguish such data from delimiters after percent-decoding; callers can choose repeated-key or CSV serialization when the contract allows it.
- Keep list validation, omission/empty-item behavior, scalar parameters and API-key precedence. Verify exact URLs, encoding, ambiguous values, mutation rejection and clean installation of the immutable release.
- This remains a query primitive-list slice; objects, other locations and undefined OpenAPI explode combinations are not implemented by these formats.

## [0.6.0] — 2026-11-07

- Add declarative query-list serialization to Operation: `querySerialization` maps wire names to `multi` (repeated keys) or `csv`. Encode items individually before joining; preserve legacy scalar order and encoding.
- Allow native JSON-list DTO properties through the shared hydrator and declarative `items` validation for primitive types and existing value rules. Revalidate list mutations before request transmission.
- Keep query API-key credentials scalar and preserve their existing precedence. Reject undeclared arrays, associative/nested/null-item lists, non-finite numbers and unsupported formats before transport.
- Empty lists expand to no URI members; null/absent parameters are omitted, while empty string members remain explicit values. General empty/null policies, objects, other locations and additional styles remain pending.
- Verify clean installation and exact query URLs from the immutable published runtime. Existing operation metadata defaults remain backward compatible through the new optional field.

## [0.5.0] — 2026-11-05

- Execute literal absolute HTTP(S) operation servers in the shared client, preserving path prefixes and existing root-base routing.
- Add per-connection `serverOverrides` for environment substitutions, preserved across shared resources. Reject unsupported operation server URLs before transport.
- Provide the operation-server runtime used by SDK Generator v0.4.0 and its stable `^0.5.0` dependency.
- Verified with 54 runtime tests / 108 assertions, PHPStan max, 216 generator tests / 2,061 assertions and seven exact-URL HTTP mock regressions for Casafari.

## [0.4.0] — 2026-11-05

Coordinated with SDK Generator 0.3.0 ([generator PR #19](https://github.com/dmorenof/sdk-generator/pull/19), [runtime PR #6](https://github.com/dmorenof/sdk-runtime/pull/6)).

### Added

- Shared discriminator dispatch for DTO properties, collections, maps and HTTP responses. `DTO::fromValue()` can construct a subtype while keeping the declared base return type; direct PHP constructors keep their explicitly requested class.
- Evaluate generated original-schema descriptors before composition hydration. `oneOf` requires exactly one valid branch and `anyOf` at least one; discriminator mappings never change schema cardinality.
- Revalidate selected composition values after mutation and serialize their current state. Reject discriminator values that disagree with a concrete subclass, including string-backed enum tags.
- Preserve required-field direction and validate supplied readOnly/writeOnly values in neutral mode.

### Compatibility and limits

- New discriminator/composition metadata requires this runtime release; SDK Generator 0.3.0 emits a stable `^0.4.0` dependency.
- Composition JSON is captured as an independent snapshot. Consumers must compare JSON contents rather than relying on the identity of the input object.
- Legacy composition wrappers without schema descriptors retain hydration-based matching. Multiple `anyOf` variants remain views of the original snapshot; editing several variants is not a payload merge API.
- The descriptor evaluator supports the generator's bounded schema subset, not general JSON Schema, `not` or arbitrary native PHP unions.

### Validation

- PHP 8.3.36: 50 tests / 101 assertions; PHPStan at maximum level.
- Generator integration: 181 tests / 1,916 assertions, including 28 discriminator tests and four installable generated SDKs checked with PHPStan max.
- GitHub CI covers PHP 8.3, 8.4 and 8.5, minimum compatible dependencies and dependency advisory audit.

Earlier versions are documented in [GitHub Releases](https://github.com/dmorenof/sdk-runtime/releases).
