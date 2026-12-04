# Design decisions

Decisions taken during the quality review that led to the next 1.x release. Each entry says what was decided and why, so a later change can be judged against the reason and not only the result. Newest decisions go at the bottom.

## Rules adopted

| # | Rule | Reason |
| --- | --- | --- |
| R1 | A function takes at most 3 arguments, 4 in justified cases. More options travel in a configuration object. | Long argument lists are hard to read, easy to misorder and impossible to extend without breaking callers. |
| R2 | A class that only carries named options (a *configuration object*) may list its options in its constructor, up to 6, always used with named arguments. Splitting it further would hide options inside nested objects without making anything simpler (KISS). | The rule R1 exists to keep logic simple; a record of settings is not logic. |
| R3 | A method named `with…` must not modify the object it is called on. A method that changes state is named `set…`, `add…` or `use…`. | A name must not lie about what a method does. |
| R4 | One class, one reason to change (SRP). A class larger than about 300 lines, or a method larger than about 40 lines, is reviewed and split unless splitting makes it harder to follow. | Smaller units are easier to read, test and replace. |
| R5 | Internal helpers are `final` and marked `@internal`. The public surface is what `tests/Fixtures/public-api.txt` lists. | The public API stays small and every public name is a promise. |

## Decisions

Filled in as the review progresses.

### D1. `Operation` is built only with `fromArray()`
Its constructor had 27 parameters and was never meant to be called by hand: generated code always supplies an array. The constructor is now private. One way in, no 27-argument signature to document or keep stable.

### D2. OAuth2 providers take three value objects
`OAuth2ClientCredentials` had 9 constructor parameters and `OAuth2AuthorizationCode` had 14. Both now take `(OAuth2Endpoints $endpoints, OAuth2Client $client, OAuth2Options $options = new OAuth2Options())`:

- `OAuth2Endpoints`: token URL, authorization URL, issuer (where the server is).
- `OAuth2Client`: id, secret, redirect URI, secret-in-body (who the application is).
- `OAuth2Options`: scopes, HTTP client, store, subject, leeway, clock (everything with a default).

Each value object validates its own data, so the providers only hold behavior. `requestLifetime` stopped being an option: a started authorization flow lives 10 minutes, and nobody needs to tune that (KISS). The credentials-in-body flag moved to `OAuth2Client` because it describes how that client authenticates.

### D3. `ApiException` only carries data; decoding moved to `ResponseDecoder`
The exception built itself from a response, with two decoding strategies, and took five constructor arguments. It is now `ApiException(HttpResponse $response, string $operation, mixed $payload = null, ?Throwable $previous = null)`: the response, what failed, the decoded error and the reason decoding failed. `$error` (the payload when it is a model) is derived, not passed. All decoding lives in the internal `Execution\ResponseDecoder`, next to the code that decodes successes, so a response has one place that knows how to read it.

### D4. `Operation::declares()` replaces looking into the raw array
The client used to keep the generated array only to ask "did the generator set `responseEncoding`, or is that the default?". `Operation` now remembers which keys were given, so nothing downstream needs the raw array and several methods lose a parameter.

### D5. `ApiClient` is split by responsibility (797 → 363 lines)
The client mixed sending, building requests, reading responses and server choice in one class. Request and response work moved to small internal classes in `Execution\`, each with one job:

| Class | Job |
| --- | --- |
| `InputBuilder` | Turn what a generated method receives (path values, a parameter object, a body) into a `RequestInput` |
| `RequestParameters` | Validate and serialize path, query, header and cookie values |
| `RequestBody` | Decide how the body is carried, check it against its contract, produce its bytes |
| `RequestBuilder` | Combine the two into a `PreparedRequest` (path, query, headers, body) |
| `ResponseDecoder` | The `Accept` header, decoding a success, building an `ApiException` |

The code was moved, not rewritten; the existing 499 tests and 19 smoke scripts are the proof it still behaves the same.

### D6. The three execute methods take at most 4 arguments
`executeArguments`, `executeBody` and `executeOperation` had 5 and 6 parameters (`identifier`, `identifierName`, `bodyPresent`, separate path/query/header arrays…). They are now:

- `executeArguments($operation, $path = [], ?DTO $parameters = null, ?DTO $body = null)`
- `executeBody($operation, $body, $path = [], ?DTO $parameters = null)`
- `executeOperation($operation, RequestInput $input = new RequestInput())`

`$path` is an array of path values or a parameter object that declares them, which replaces `identifier` + `identifierName`. "Body present" is no longer a flag: a method that sends an optional body calls `executeBody()` when it has one and `executeArguments()` when it does not. `RequestInput` is a configuration object (R2) with five named options.

### D7. A client is configured once, through `Configuration`, and never changes
`ApiClient::__construct` and `connect()` took six loose arguments, and five methods (`withMiddleware`, `withRetryPolicy`, `withRedirectPolicy`, `useServer`, `withServerVariables`) changed a client that other code might share. They lied twice: `with…` suggests a copy, and a policy set on a client silently reached every resource built from it, even earlier ones.

Now `connect(Configuration|string $configuration)` is the only way in (a string is shorthand for a base URL with the defaults) and `Configuration` carries every option: base URL, HTTP client, headers, credentials, transport, middleware, retry and redirect policies, server choice and variables, server overrides. After connecting, nothing changes; to use other options, connect another client, which is cheap. `resource()` hands the new resource the same transport and server choice. Options that need the default PSR-18 transport are rejected up front when a custom transport is given, instead of failing later.

`Configuration` is a bag of public properties set by name, not a constructor with eleven arguments (R2 is about constructors).

### D8. Security is applied by returning a value
`SecurityApplier::apply` took six arguments, three of them by reference to receive results, and one method did four things. It now takes three (`credentials`, `requirements`, `schemes`) and returns an `AppliedSecurity` (headers, query, token providers); the work is split into choosing a satisfiable requirement and building its headers and query. Outputs by reference are hard to follow and impossible to test without scaffolding.

### D9. `Psr18Transport` is immutable and sends a PSR-7 request
Its constructor took five arguments and three setters (`setRetryPolicy`, `setRedirectPolicy`, `addMiddleware`) changed it after creation, which broke D7 one level down. It is now `new Psr18Transport($client, new Psr18Options(defaultHeaders:, middleware:, retryPolicy:, redirectPolicy:, sleeper:))` with no setters. `sendResponse` takes a `RequestInterface` instead of method, URL, headers and body: the request already is the object that groups those four values.

### D10. Long methods were split where they mixed several jobs
`SchemaValidator::matches` (91 lines, 5 parameters) now has one small method per job (references, compositions, kinds, objects, items) and its extra parameters live in the instance. `Hydrator::convert` (87 lines) dispatches to one method per target type (`object`, `enum`, `model`). `QuerySerializer::encode` (75 lines) has one method per parameter format; `MultipartSerializer::encode` (65 lines) has `element()` and `uploadedFile()`. `ApiClient::sendWithAuthRetry` is now the retry loop only, with `exchange()` (one round trip) and `outcome()` (what the caller receives) next to it.

Left as they are on purpose: `StreamDecoder::sse` is a small state machine whose lines read in order, and `Constraints::validate` is a flat sequence of independent checks. Splitting either would scatter a single idea over several methods without making it easier to follow (KISS).

### D11. `Operation` keeps a 28-parameter private constructor
It is the one place where the length is honest: the object has 28 immutable properties, one per metadata key. The constructor is private (D1), so no caller sees it, and `fromArray()` is the only door. Replacing it with 28 setters or a builder would add code to hide a list that is already the specification of the format.

### D12. `QuerySerializer` was three things and is now three classes
At 357 lines it wrote query strings, wrote path and header styles (simple, label, matrix) and serialized parameters carried as media. They share only how to read a value, so it is now `QuerySerializer` (query strings), `ParameterStyles` (path, header and content parameters) and `ParameterValues` (finite scalars, flat objects, lists). Each can be read and changed without the others.

### D13. `ApiClient` handles PSR-7 responses only
It kept two code paths for the two kinds of transport (PSR-7 and a custom one answering a buffered `HttpResponse`), with the same `instanceof` test repeated five times. A custom transport's response is now wrapped into a PSR-7 response once, right after the round trip, and everything after that is a single path.

### D14. Tolerant reading and one failure type for bad answers (from the audit against OpenAPI Generator)
The audit ([AUDIT.md](AUDIT.md)) ran the same scenarios against both SDKs and found two things where the other tool behaved better:

- **A field the schema does not declare broke the call.** Now it is ignored when reading an answer; a model built by hand from JSON stays strict, so mistakes in what you send are still caught.
- **Bad answers raised four unrelated exception types** (`JsonException`, `ValueError`, `UnexpectedValueException`, `InvalidArgumentException`). Now one `InvalidResponseException` carries the raw response and the original failure.

Still open: `lastResponse()` is instance state (not safe to share between concurrent tasks); `sdk-generator` rejects `oauth2` and `openIdConnect` security schemes.

### D15. Versioning: the next release is a 1.x minor, not 2.0.0
The software is new and has no users, and the 1.0.0 that exists was published before this review. A new major for the redesign would signal a compatibility history that does not exist. The changes in this review therefore ship as the next 1.x release, and the changelog and the migration guide say plainly what changed. Major versions are reserved for packages that other projects already depend on (the TypedArray library is one). When this software has real users, the Semantic Versioning promise in [PUBLIC_API.md](PUBLIC_API.md) applies as written.

### D16. Generated code follows the contract, even where the contract looks wrong
When regenerating the Casafari CRM SDK, the contract defines `Success` as an object with no properties, so the generator emits an empty model class for it, and `FilterRq::Locations` as one object where the previous hand-written SDK used a list. Both are kept as the contract says: the generator does not guess what an API "really" means, and a deviation belongs in the contract (or in a documented override), not in generated code. A difference from a previous hand-written SDK is reported in the migration notes and checked against the real service before release, not silently corrected. Empty object schemas are therefore still emitted as their own class; mapping them to `\stdClass` was considered and rejected on this ground.

### D17. Generator constructors: logic classes take at most four arguments, records keep their fields
`PhpResourceEmitter` took 12 constructor arguments and `PhpOperationRequestEmitter` 6, most of them maps the contract emitter had already built. They now take a `ResourceContext` and a `ParameterTypes` value object (3 and 4 arguments); the generated output of every fixture is byte-identical. One of those maps, the query types, was passed empty at every call site and was removed. The `Contract\*` records (`SchemaDefinition` has 19 fields, `OperationDefinition` 11) and `Diagnostic` (7) keep their long constructors: they are immutable records with one named argument per field of the format, the same case as `Operation` in D11, and nesting them would only move the list.

### D18. Validation stays simple: native types, rules when a model is built or sent
1.2.1 and 1.3.0 added caches, deferral counters and opt-in PHP 8.4 property hooks to avoid re-running checks. They grew `DTO` by a third, needed a second generator mode, and the audit against OpenAPI Generator showed validation was not what made calls slower. They were reverted. The rule now: the PHP type system rejects wrong types on its own; declared rules and required fields are checked when a model is built from JSON, when `validate()` is called, and once when a request is sent. Serializing (`json_encode`, `(string)`) does not validate, so it cannot loop over a tree. Assignment-time validation is not offered: PHP 8.3 cannot do it without a hook, and PHP 8.4 hooks cost more complexity than they save. Speed work, if needed, goes into generated per-model hydration, not into the base class.

### D19. Models validate where a value enters them: PHP 8.4 `set` hooks, no walk on send (supersedes D18's "once when sent")
The goal is that a model validates itself, and only when it is set or changed. PHP 8.4 `set` hooks do that with plain public properties: no getters, setters or magic methods, and reads stay at native speed. The generator writes the hook on properties that have rules; format-derived limits such as `int32` become range rules checked in the hook, since PHP has no native `int32`. The minimum PHP is therefore 8.4 (runtime 1.4.0).
What follows from it: building from JSON assigns through the hooks, then checks the model's own level (required fields, whole-model rules); sending checks only the operation input; `json_encode` only serializes; `validate()` is the explicit whole check. What a hook cannot see is listed in [validation.md](validation.md). Required fields cannot be seen by a hook (nothing is assigned), so they are checked when the model is built and in `validate()`; the readOnly/writeOnly direction of an answer is no longer enforced while reading.

### D20. What the PHP 8.4 hooks taught us (found by the generator's CI)
- `get_object_vars()` reports an uninitialized hooked property as `null`; the runtime reads a model's fields from an array cast, which leaves them out (1.4.1).
- A hooked property cannot be edited in place or unset (both are Errors), so the generator puts no hook on native array properties: lists are checked when the model is built and by typed collections.
- Publishing the runtime before the generator's CI had run against it cost three versions in one afternoon (1.4.0 to 1.4.2). From now on a runtime release is proposed only after the generator's CI has passed against its branch.

### D21. Security: what each scheme asks of the SDK, and what it does not do
- **Mutual TLS** is a credential (`ClientCertificate`), not a header. The default Guzzle transport presents it per call, only to the host the call was made to; a client that cannot take one per call is told so (`configuredOnTheClient()` says the client has its own). Passing files to such a client is an error, never a call without the certificate.
- **OAuth2 password and implicit grants** exist because APIs still declare them, and the generator refused none of them. They are documented as discouraged (RFC 9700) and offered only as providers; nothing recommends them.
- **OpenID Connect discovery** believes a document only when it comes over TLS, is a JSON object and names the issuer it was fetched for exactly (from a bare URL: one on the same host). A provider with a final slash in its issuer is given with it.
- **ID tokens are not validated automatically** (superseded in part by D24: a validator is offered, never applied behind your back). An SDK needs the access token to call an API.
- **Scopes are checked only when known.** The token keeps the scopes the server granted (or the ones requested when it says none). A string token or a provider that cannot tell is trusted, and the API has the last word; the SDK never guesses, and never asks for more scopes by itself.

### D22. Speed: structure, not tricks
The profile showed Guzzle at about half of a call and our code at a third. Micro-optimizations that did not show up in the CI measurement were dropped. What paid off: generated models convert the common JSON members inline (about 10%), and a call with nothing around the send is one dispatch (about 6%). The measurement is the `Audit speed` workflow, in the same runner against OpenAPI Generator; a change that does not move it is not kept.

### D23. Releases
A version is published when the work is finished and proven: the runtime's CI, and the generator's CI (tests, PHPStan on generated SDKs, smoke scripts) against the runtime branch before the runtime is published. A patch that does not touch what generated code uses may skip the second step; 1.10.1 (the issuer match of the discovery) did.

### D24. ID token validation
Requested explicitly, replacing the earlier decision not to validate them.
- **Own verifier on OpenSSL, no new dependency.** A JWT library would add a dependency to every generated SDK for a feature most never use. The verifier is small (JWS compact form, RS/ES algorithms, JWK to public key) and cryptography stays in OpenSSL. It was checked against tokens made by PyJWT/cryptography (fixtures in `tests/fixtures/id-tokens.json`), not only against itself.
- **Closed allow-list, keys only from the provider.** `none`, `HS*`, `PS*` (OpenSSL's `openssl_verify` has no PSS) and `crit` are refused; keys in the token header are never used; RSA under 2048 bits is refused; the key must suit the algorithm. The provider's `jwks_uri` is cached and refetched for an unknown `kid` at most once a minute.
- **Explicit, not implicit.** The token is exposed (`OAuth2Token::$idToken`) and validated only when asked: the SDK needs the access token, and an ID token needs your `nonce`, which only you know.
- **Not done:** PS256 and EdDSA, encrypted ID tokens (JWE), `max_age`/`auth_time`/`acr` checks, logout tokens. Say so in the docs; use a JWT library for those.

### D25. The call only serializes; an answer is trusted
Supersedes what D19 and D20 said about validating on send and when reading an answer. Decided after measuring one call against the real Casafari contract: the validation of the answer's models, collections and the operation input was about 12–15 µs of the 21 µs by which a call was slower than OpenAPI Generator's.
- **A request is serialized, not validated.** Parameters and body go on the wire as given (JSON, a form, multipart, raw bytes). Only what cannot be written at all fails (a missing path parameter, a value a format cannot express). `RequestParameters::validateParameters`, the body rules and `validateLevel('request')` are gone from the send path.
- **An answer is read as the API sent it.** No rule, no required field, no model, collection, map, header or stream-item check. What still refuses a value is PHP itself (`TypeError` on a typed property) and an enum case that does not exist (`ValueError`); the runtime wraps them in `InvalidResponseException` with the raw response. A wrong answer is the API owner's to fix at the source. Unions still choose a branch, since they need it to build a model.
- **What you put in is still checked, where you put it** (D19/D20 unchanged): a property you assign (hook), a model you build with `new Model($json)`, a collection or map you change, and `$model->validate()`. The hook skips its rules while an answer is being read.
- **The price:** an answer with a missing required field or a value outside a rule is returned without complaint (the field is simply not set). Reading it throws `Error` for an uninitialized property. The tests that fixed the old behavior now fix this one.
- **Not done here:** the query and path parameter classes of an operation still have no `set` hooks, so their ranges (a latitude of 91) are not checked at all now. The generator can emit hooks for them so they are checked when assigned.


### D26. Namespace `SDKGenerator\Runtime` (2.0.0)
Decided by the owner on 2026-12-04, after the move to the [sdk-generator](https://github.com/sdk-generator) organization and the `sdk-generator/*` package names: a public namespace does not carry a person's name. `Dmorenof\SdkRuntime` became `SDKGenerator\Runtime` and the generator's `Dmorenof\SdkGenerator` became `SDKGenerator\Generator` (`SDKGenerator` with *SDK* in capitals, as in the generated SDKs' own namespaces such as `StripeSDK`).
- **Direct rename, no alias.** There were very few installations, and a `class_alias` layer would keep the old name alive in every stack trace and autoloader. Released as **2.0.0** so that a `^1.x` constraint never receives the rename on `composer update`.
- **`TypedArray\` stays.** It never carried the name, and the old package `typedarray/typedarray` still reads the same repository.
- Every SDK of the organization was released again on runtime `^2.0.0` the same day; how to upgrade is in [MIGRATING.md](MIGRATING.md).
