# Pendientes — sdk-runtime

> **Estado (2026-12-04):** publicada la **2.0.0**: el namespace pasa de `Dmorenof\SdkRuntime` a `SDKGenerator\Runtime`, sin alias (de ahí la versión mayor; nada más cambia). Antes la **1.16.0** (uniones `anyOf`/`oneOf` resueltas por marcas, `SELECTOR`, en vez de esquemas embebidos), la **1.15.0** (traslado a la organización `sdk-generator` y paquete `sdk-generator/sdk-runtime`; `dmorenof/sdk-runtime` queda abandonado apuntando aquí) y la **1.14.2** (la primera llamada carga solo las clases que usa). A la par: sdk-generator 2.0.0, typed-array 1.4.0 y los 26 SDK de la organización con runtime `^2.0.0`.
>
> **Qué es este fichero:** lo que **falta**. Lo que ya está hecho y publicado no se repite aquí: está en [CHANGELOG.md](CHANGELOG.md) y en [docs/DECISIONS.md](docs/DECISIONS.md). Cada punto de abajo se comprobó en el código en la fecha de arriba; si deja de ser cierto, se borra.
>
> **Principio:** el runtime concentra transporte, ejecución, seguridad e hidratación. Los SDKs generados solo declaran tipos y metadatos de operación. Se reutiliza PHP, Guzzle, PSR y Opis antes de escribir utilidad propia.

## Regla de publicación

Una versión se publica cuando el trabajo está **terminado y probado**, y solo cuando el titular lo confirma. No se suben versiones intermedias. El runtime se prueba contra la CI del generador antes de publicarse (D23).

## Hecho (resumen; el detalle está en el CHANGELOG)

- **Contrato público congelado** desde la 1.0.0 ([docs/PUBLIC_API.md](docs/PUBLIC_API.md)).
- **Seguridad:** apiKey, HTTP basic/bearer, OAuth2 (client credentials, authorization code con PKCE, password, implicit), OpenID Connect con descubrimiento y **validación de ID tokens**, mTLS, comprobación de scopes.
- **Transporte:** Guzzle/PSR-18, reintentos con `Retry-After` (opt-in), redirecciones (opt-in), middleware, streaming de cuerpos y respuestas, servidores relativos y variables.
- **Modelos:** hidratación tipada, enums, colecciones y mapas, validación de reglas al asignar con *hooks* de PHP 8.4.

## Pendiente (verificado en el código)

**Autenticación**
- [ ] OAuth2: `refreshUrl` distinto del `tokenUrl`.

**Transporte**
- [ ] Persistencia general de cookies (no hay *cookie jar*) y cookies estructuradas, JSON, arrays y objetos.
- [ ] Método HTTP `QUERY`.
- [ ] Políticas completas para respuestas sin contenido (HEAD/205 y combinaciones restantes).
- [ ] Compresión: el cliente Guzzle por defecto no envía `Accept-Encoding` (no se fija `decode_content`), así que un servidor que comprime solo a petición nunca comprime para un SDK; una respuesta gzip que llegue sí se descomprime. Decidir si el cliente por defecto lo pide (`RealTransportTest::testADeflatedAnswerArrivesDecoded` fija hoy el comportamiento).

**Formatos**
- [ ] Códecs para modelos XML y CSV estructurados (hoy son cadenas opacas).
- [ ] Transcodificación de charsets.
- [ ] Multipart secuencial (`itemSchema`/`itemEncoding`), errores binarios sin buffer completo, multipart con entradas no seekables y reconexión automática de SSE.

**Modelos**
- [ ] Política configurable para propiedades JSON desconocidas (hoy: una respuesta las ignora y un modelo que construyes las rechaza; no se puede cambiar).
- [ ] Diferencias de `pattern` entre JSON Schema (ECMA-262) y PCRE.

**Rendimiento**
- [ ] **Coste de la primera llamada en un proceso nuevo.** Medido el 2026-12-02 con `audit/bench-cold.php` (workflow `Audit speed`, opción `cold`), PHP 8.4, mediana de 41 procesos por caso, escenarios `accounts` y `orders`, contra OpenAPI Generator 7.26 en la misma máquina:
  - **Dónde se va el tiempo:** sin OPcache, ~90 % de la primera llamada es **compilar** los ficheros PHP que carga; con todos compilados de antemano, la primera llamada cuesta 0,67 ms frente a 0,46 ms de OpenAPI Generator. Calcular metadatos (plan de la operación, tipos, reflexión) no es el problema: el plan, la entrada y el decodificado suman unos 0,1 ms. El primer `preg_match` del proceso cuesta ~0,1 ms (arranque del JIT de PCRE), pero Guzzle lo paga igualmente.
  - **Publicado en la 1.14.2:** una llamada sin cuerpo no carga `RequestBody` (ni `MediaType`); una operación sin seguridad no carga `SecurityApplier`; sin credenciales ni cabecera Cookie no se carga `CookieHeader`; un transporte sin reintentos ni redirecciones no carga `RetryPolicy` ni `RedirectPolicy`; los errores pasan a `Execution\ResponseFailure` (una llamada que va bien no la carga), y `plain()` pasa de `ParameterValues` a `InputBuilder`, su único uso. 6 ficheros menos (74 → 67 en el proceso). Primera llamada sin OPcache: 5,1 → 4,5 ms (OpenAPI Generator 3,6: de 1,41× a 1,25×); con OPcache (`file_cache`): 1,57 → 1,40 ms (1,17: de 1,34× a 1,19×). Proceso completo sin OPcache: de 1,24× a 1,15×. Sin cambio de comportamiento (730 pruebas del runtime, *smokes* y 768 del generador).
  - **Lo que queda:** el runtime que carga una llamada compila en ~3 ms frente a ~1,6 ms del código propio de OpenAPI Generator; la diferencia es volumen de código (`Hydrator`, `DTO`, `ApiClient`, `Operation`, `Psr18Transport`, `RequestParameters`), no un punto concreto. Probado: separar la validación y la serialización de `DTO` (−8 KB) no da una diferencia medible. Los comentarios pesan poco (5–15 % de la compilación).
  - **`opcache.preload`:** con el runtime y la ruta de Guzzle precargados, la primera llamada baja a ~0,75 ms. Falta decidir si el runtime trae un `preload.php` y documentarlo (en servidor la precarga se paga una vez al arrancar).
  - **En el runner de GitHub** (`Audit speed`, `cold`, 2026-12-02, runtime 1.14.2 y generador 1.16.0 publicados, escenario `accounts`): primera llamada 3,83 ms frente a 3,07 ms (1,25×), con OPcache 1,23 frente a 0,99 ms (1,24×); proceso completo 1,13× (1,17× con OPcache); 36 ficheros frente a 26 en la primera llamada. Es lo que dice `docs/why.md`.

**Pruebas con servidor real (local)**
- [x] `RealTransportTest` y `RealSecurityTest` (servidor guionizado en `127.0.0.1`, cliente Guzzle por defecto): reintentos y `Retry-After`, redirecciones y credenciales entre orígenes, tiempo de espera, conexión rechazada, gzip, middleware, Bearer, Basic, claves de API y OAuth2 (credenciales de cliente, renovación, password, código con PKCE).
- [x] También con servidor real: subida y descarga de 32 MiB con 16 MiB de memoria (`tests/real-streaming-smoke.php`, en `ci/run-tests.sh`), OIDC (descubrimiento, claves y rotación; `RealOpenIdTest`), flujos de eventos y JSON Lines que llegan con el tiempo (`RealStreamingResponseTest`) y mTLS con una CA creada en el test (`RealMutualTlsTest`).
- [ ] Sin cubrir con servidor real: reconexión automática de SSE (no existe: ver arriba), HTTP/2 y proxies.

**Limitaciones conocidas de PHP 8.4 (no se pueden arreglar aquí)**
- Una propiedad con *hook* no se puede `unset` ni editar en sitio, así que las listas nativas no tienen *hook* y sus reglas no se comprueban al asignar (use colecciones tipadas).

## Publicado en la 1.13.0

- Serialización anidada `nested` (consulta, formularios urlencoded y multipart), `pathAllowReserved` (resto de ruta con barras) y el tipo del argumento `$path` (acepta un caso de enum).
- `sdk-generator/typed-array` pasa de `^1.1` a `^1.3.1` y las colecciones sin reglas por elemento ya no recorren los elementos con `Constraints::validate` (antes en el PR #39, ya integrado). Nota: `docs/PUBLIC_API.md` dice que estrechar un rango de dependencia es un cambio mayor; el precedente (`^1.0` → `^1.1`) lo trató como menor.

## Pendiente en el resto del proyecto

**Runtime / diseño (propuestas, sin empezar)**
- [ ] Unificar las clases raíz de los clientes generados (`Client`, `Configuration`, la fachada `<Nombre>SDK`) en el runtime. Mueve `configure()`/`current()` al runtime; es un cambio incompatible para los SDKs generados.
- [ ] Valores de enum desconocidos en respuestas: hoy el runtime lanza `ValueError` aunque «la respuesta se da por buena» (Redsys lo sufrió y usa cadenas para conjuntos abiertos). Decidir si se tolera.
- [ ] Hacer protegido `checkAll()` en TypedArray para que `validateForMode()` use su bucle rápido (otro release de TypedArray; beneficio pequeño).
- [ ] Documentación: revisar `docs/AUDIT.md` y los README del generador y de casafari-sdk con la nueva medida (bytes de PHP, no `du`).

**sdk-generator**
- [ ] Deduplicar enums de parámetros idénticos entre operaciones (Wikimedia).
- [ ] Ergonomía de la navegación por parámetros de ruta profundos (`ByProject\ByAccess\…`).
- [ ] weather.gov: el refinamiento `allOf` de elementos de lista y objetos libres se arregló (PR #102 del generador), pero falta generar desde su especificación completa (el host está bloqueado en el contenedor cloud).
- [ ] Menos archivos por SDK (hoy una clase por archivo: ~1.200 frente a ~420 de OpenAPI Generator en los tres contratos medidos).
- [ ] Quitar los restos inertes de `SDK_RUNTIME_REF` en `live-apis.yml` y en los scripts *smoke*.

**redsys-sdk**
- [ ] No cubiertos: API de consultas, Bizum e InSite.
- [ ] Rama `claude/project-thread-i269up`: 16 commits sin fusionar con la batería de pruebas en vivo contra el entorno de pruebas de Redsys (`tests/live/`, redirección con navegador, devoluciones, preautorizaciones). Es anterior a la 2.0.0 y choca con el cambio de namespace. Falta que el titular decida si se fusiona (adaptada a `SDKGenerator\Runtime`) o se descarta.

**SDKs generados**
- [ ] eLife, commercetools y Rick and Morty se generaron antes de las uniones por marcas (generador 1.19.0): aún llevan `BRANCH_SCHEMAS`. Regenerarlos cambia sus uniones; va en una versión menor de cada uno.
- [ ] Mollie: probarlo contra la API real (necesita una clave `test_` del titular).


## Historial de seguimiento

| Fecha | Cambio | Referencia |
| --- | --- | --- |
| 2026-11-10 | Se crea esta hoja de ruta con la leyenda común y el orden global runtime → generador → Casafari. | Conversación de planificación |
| 2026-11-11 | Revisión de limpieza de lo acumulado (reutilización, responsabilidad única, eficiencia) con comparación lado a lado del código anterior y el nuevo; corrige `MediaType::normalize()`, un `TypeError` con SSE sin tipo, la fuga de credenciales con middleware entre orígenes y la renovación OAuth ante errores transitorios. | Ver CHANGELOG |
| 2026-11-23 | Se reescribe la hoja de ruta: lo hecho remite al CHANGELOG y solo quedan como pendientes los puntos comprobados en el código. Se fija la regla de publicación. | Revisión de limpieza |
| 2026-11-24 | Publicadas TypedArray 1.3.1, runtime 1.12.0/1.12.1, generador 1.14.0, casafari-sdk 0.7.0 y redsys-sdk 0.1.0. Se anotan todos los pendientes del proyecto. | PR #35, #37, #39 |
| 2026-11-25 | Limpieza de ramas y PR de los tres repos principales; el PR #39 (1.12.2) se integra en la 1.13.0. | Limpieza |
| 2026-12-04 | Cabecera al día con la 2.0.0; fuera lo ya hecho (rama por defecto de redsys-sdk es `main`; `ci/verify-published.php` pasó en la release 2.0.0 del generador); weather.gov, arreglado a medias. | Recopilación de pendientes |
