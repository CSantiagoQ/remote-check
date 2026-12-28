# Seguridad para producción — Checador remoto

## Propósito y alcance

Checador remoto verifica la identidad y gestiona fotos de referencia del personal activo; no registra asistencia. El alcance funcional se describe en [System.MD](System.MD).

La evaluación estática de base toma como referencia `1dc0552` y el contraste previo de los controles toma como referencia `f0e2dbc`. El estado del login, la regeneración de sesión, los controles de vivacidad y las cabeceras de seguridad incorpora los cambios posteriores verificados localmente. Una casilla marcada acredita sólo el alcance indicado, no su funcionamiento en staging o producción.

La evaluación de base no revisó `.env` ni la configuración efectiva del servidor, la base desplegada, AWS/IAM, los certificados o los procesos de la organización. Tampoco incluyó pruebas contra un entorno desplegado ni un escaneo del historial de Git. Las verificaciones de infraestructura siguen pendientes.

## Resultado ejecutivo

La evidencia **no acredita que el sistema esté listo para producción**.

- **Implementado y verificado localmente:** CSRF está aplicado y las fotos y comprobantes se guardan fuera de `public/` y se entregan mediante rutas autorizadas. Las dos suites específicas pasaron en `f0e2dbc` con PHP 8.5.13 y PHPUnit 10.5.63: **35 pruebas y 210 aserciones**. En XAMPP no se requiere trasladar archivos heredados y se comprobó el bloqueo de acceso directo. Queda pendiente validar CSRF en staging y completar la verificación de liberación de archivos privados del hallazgo 3.
- **Login corregido en código y verificado localmente:** requiere Argon2id y destruye el ID de sesión anterior al autenticar. Se migraron las 48 cuentas de prueba locales. Quedan pendientes el alta y restablecimiento seguros para cuentas reales, el control de abuso y la validación en el entorno de despliegue.
- **Controles de sesión implementados y verificados localmente:** expiración por inactividad, cierre en todos los dispositivos y aviso de otras sesiones propias para `ADMIN`. Antes de desplegar, hay que aprovisionar `auth_sessions` y validar los tres controles en staging.
- **Vivacidad corregida en código y verificada con datos sintéticos:** la política de sesión de STS se restringe a iniciar la captura, el servidor valida la titularidad del resultado y las credenciales no viajan en la URL. Falta comprobar los permisos efectivos de IAM y el recorrido con cámara real en staging antes de habilitarlo.
- **Cabeceras de seguridad y CSP verificadas localmente:** la aplicación y el detector de vivacidad emiten CSP en modo sólo reporte por defecto. La aplicación puede aplicar la misma política en nueve pantallas sin captura; el ajuste está desactivado por defecto y no quedó activado en Apache local. No se verificó un entorno de despliegue.
- **Pendiente de evidencia:** PHPUnit, Playwright y la auditoría de dependencias pasaron en GitHub Actions en el PR #1, pero CI no incluye SAST ni escaneo de secretos. El grupo principal de base de datos no trae usuario ni contraseña y no hay volcados SQL con datos versionados en la revisión actual. Los archivos SQL de `tests/e2e/support/` contienen sólo esquemas de prueba; esto no acredita que el historial esté limpio ni que se hayan rotado credenciales.

## Controles ya presentes y verificables

### Identidad, autorización y sesiones

- [x] Las rutas sensibles autenticadas declaran filtros `auth` o `permission` en `app/Config/Routes.php`; los permisos se centralizan por rol (`USER`, `OPERADOR`, `ADMIN`) en `app/Config/Permissions.php`. El registro remoto público no requiere sesión: se habilita mediante un token y sus reglas de vigencia y estado.
- [x] Para peticiones AJAX/JSON, `AuthFilter` y `PermissionFilter` devuelven 401 si falta sesión; `PermissionFilter` devuelve 403 si falta el permiso. Para HTML redirigen al login o al panel correspondiente.
- [x] Hay validaciones de propiedad en puntos relevantes: un `USER` sólo puede consultar su propio historial, comprobante, nombre, foto de perfil y fotografías de intentos.
- [x] El panel de aprobaciones limita el listado, la consulta de fotos y las decisiones al administrador que generó la solicitud.
- [x] Al autenticar, `AuthController` delega en `AuthenticatedSession` el registro de la sesión y la regeneración con `regenerate(true)` para destruir el ID anterior. La configuración de CodeIgniter declara una expiración de dos horas y un intervalo de regeneración de cinco minutos, separados de la política de inactividad. `Cookie.php` declara `HttpOnly` y `SameSite=Lax`; los atributos efectivos deben comprobarse en el despliegue.
- [x] **Expiración por inactividad.** El servidor verifica la vigencia en `auth_sessions`. El plazo se renueva con actividad autorizada: 15 minutos para `ADMIN` y 30 para `OPERADOR` y `USER` por defecto. Las consultas marcadas como pasivas no renuevan el plazo. La configuración por entorno se detalla en [System.MD](System.MD), sección 7.
- [x] **Cierre de sesión global.** Los tres roles pueden usar **Mi cuenta → Sesión** para revocar todas las sesiones de su propia cuenta, incluida la actual. Ambos cierres requieren `POST` y CSRF. **Cerrar sesión** en el encabezado sólo revoca la sesión actual. Los demás dispositivos con sesión revocada pierden el acceso en la siguiente petición protegida.
- [x] **Aviso a administradores.** En `/Panel`, `ADMIN` ve el número de otras sesiones vigentes de su propia cuenta y un enlace a **Mi cuenta**. No se muestran IP, identificadores ni datos de otras cuentas.
- [x] La comprobación local con PHPUnit pasó **43 pruebas y 248 aserciones** en las suites de sesión, CSRF y archivos privados. La suite de sesión de Playwright pasó **8 pruebas** en Chromium con MariaDB temporal; verificó la navegación por rol, ambos cierres, el aviso a `ADMIN` y que revocar una cuenta no afecta a otra. La migración `000008` se verificó y se aplicó a `remote-check-web`; el usuario confirmó que pudo volver a iniciar sesión en Brave. Esto no verifica los tres controles en Apache ni en staging.

### Integridad de procesos y datos

- [x] La apertura de periodos usa transacción y bloqueos `FOR UPDATE` sobre la configuración y el periodo anterior.
- [x] Los tokens de registro remoto se generan con `random_bytes(32)` y el modelo les asigna 24 horas de vigencia. El procesamiento comprueba el periodo activo, el estado del token y el límite de intentos del flujo; este límite no sustituye la limitación de solicitudes HTTP.
- [x] El registro/cambio de foto presencial exige un comprobante de prevalidación (`token_validacion`). `FotoUsuarioController` lo guarda en la sesión, lo liga a la persona, al periodo activo y al SHA-256 de los bytes originales de la captura, y lo consume al comprobarlo. Caduca a los cinco minutos; no sustituye CSRF ni la validación de archivos.
- [x] Las operaciones de base de datos usan el Query Builder/Model de CodeIgniter en los flujos revisados, reduciendo el riesgo habitual de inyección SQL.
- [x] `.gitignore` excluye `.env`, `vendor/` y los datos de `writable/uploads/` y `public/uploads/`. Esta exclusión no controla el acceso HTTP en el servidor.

### Transporte y servidor

- [x] `App.php` declara `forceGlobalSecureRequests = true` y `Filters.php` incluye `forcehttps`; esto no acredita TLS efectivo ni cubre archivos servidos directamente por el servidor web.
- [x] `public/.htaccess` deshabilita el listado de directorios y la firma del servidor si Apache aplica ese archivo. Deshabilitar el listado no impide solicitar un archivo conocido.

### Tratamiento de salida

- [x] Varias vistas y campos construidos para HTML aplican `esc()`.
- [x] Las consultas DataTables limitan tamaño de página y restringen la dirección de ordenamiento a `asc|desc`.

## Hallazgos críticos y estado de remediación

### 1. Contraseñas: Argon2id aplicado, controles de cuenta pendientes

- [x] `UsuarioModel::validarCredenciales()` autentica una única cuenta activa por correo y verifica su hash Argon2id con `password_verify()`. No acepta texto claro ni otros algoritmos. El hash no se devuelve al controlador.
- [x] En la base local `remote-check-web` se migraron 48 cuentas de prueba a hashes Argon2id distintos, conservando la contraseña de acceso de cada cuenta, sin texto claro en `users.password` tras la migración y sin cambiar el esquema. El comando local no es un flujo de aprovisionamiento ni de recuperación para cuentas reales.
- [x] La validación local anterior registró **15 pruebas de PHPUnit y 58 aserciones** para credenciales, migración y CSRF, y **6 pruebas de Playwright** de login y logout con cuentas sintéticas en una base aislada. El total de PHPUnit corresponde a esa ejecución: el checkout actual incluye las pruebas de credenciales y CSRF, pero no incluye una suite específica de migración que permita reproducir ese total. Playwright usa una base temporal y no verifica el login contra Apache local ni contra la base migrada o un entorno desplegado.
- [ ] Definir el alta y el corte para cuentas reales: generar hashes Argon2id para credenciales nuevas, exigir el restablecimiento de credenciales heredadas débiles y excluir las contraseñas compartidas de prueba del despliegue.
- [ ] Aplicar política de contraseñas, restablecimiento seguro con token de un solo uso, caducidad, invalidación tras uso y notificación al usuario.
- [ ] Añadir limitación progresiva de intentos por cuenta e IP, detección de credential stuffing y, para `ADMIN`, MFA resistente a phishing (WebAuthn/passkeys preferentemente).

### 2. CSRF aplicado en código, validación en staging pendiente

- [x] `app/Config/Filters.php` aplica el filtro previo global `App\Filters\CsrfFilter`, que valida `POST`, `PUT`, `PATCH` y `DELETE` mediante CodeIgniter. El inicio de sesión y el envío público de fotos también están cubiertos. Un rechazo AJAX devuelve HTTP `403` con `code: "csrf_invalid"` antes de ejecutar la operación.
- [x] El token se guarda en la sesión, no se rota por petición, se renueva al iniciar sesión correctamente y se invalida al destruirla. Los cierres de sesión local y global y el mantenimiento de Rekognition sólo admiten POST. Las vistas GET del registro remoto no cambian el estado del token.
- [x] `tests/feature/CsrfProtectionTest.php` pasó localmente. Comprueba el rechazo de tokens ausentes, inválidos o de otra sesión, la aceptación de un token válido por formulario o cabecera en una ruta de prueba, la exigencia de CSRF en el envío público y en el cierre global, y que los dos cierres y el mantenimiento de Rekognition se registren sólo por POST. No verifica recorridos completos en navegador.
- [ ] Verificar en staging el envío del token y el manejo del rechazo o la renovación en formularios, `fetch` y jQuery. Probar los recorridos completos de login/logout, creación de sesión de vivacidad, registro/cambio de foto, verificaciones, generación de enlace, aprobación/rechazo, apertura de periodo y mantenimiento de Rekognition.

### 3. Fotografías y comprobantes: almacenamiento privado, despliegue por verificar

- [x] El código guarda fotos de perfil, antecedentes, pendientes y comprobantes en `writable/uploads/`, fuera de `public/`, sin lectura de respaldo desde la ubicación heredada. `public/.htaccess` incluye una regla para denegar `/uploads/` si Apache la aplica con `mod_rewrite`.
- [x] Los archivos se sirven por controladores con permisos por ruta y controles sobre el recurso. El titular puede consultar su foto de perfil activa, sus antecedentes de acreditaciones exitosas y sus comprobantes. El personal autorizado puede consultar perfiles activos y antecedentes; para servir un comprobante a `OPERADOR` o `ADMIN`, éste debe corresponder a una operación presencial realizada por esa cuenta. La foto de una solicitud pendiente o aprobada sólo se sirve a quien la generó, con permiso de administración.
- [x] Nuevos antecedentes, pendientes y comprobantes usan nombres aleatorios. El nombre interno de la foto de perfil conserva el ID; las respuestas no revelan rutas físicas ni nombres internos. La entrega binaria usa `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff` y `Content-Disposition: inline` con nombre genérico.
- [x] `tests/feature/ArchivosPrivadosTest.php` pasó localmente: **28 pruebas y 182 aserciones**. Usó archivos sintéticos y datos simulados para comprobar permisos y titularidad, rechazo de archivos ausentes o de tipos no admitidos, cabeceras de entrega, validación de rutas y generación del PDF. No verifica el servidor web desplegado, la base real ni AWS.
- [x] En XAMPP local, `public/uploads/` está vacío. El cruce con `remote-check-web` confirmó que las referencias faciales registradas del personal activo tienen su foto en `writable/uploads/` y que no hay solicitudes pendientes. No se requiere traslado local.
- [x] Con la configuración de XAMPP anterior al retiro del alias de `localhost`, Apache devolvió `403` por acceso directo mediante `/uploads/` y `404` mediante `/writable/uploads/` en ambas entradas HTTPS de entonces (`https://remote-check/` y `https://localhost/remote-check/`), sin servir los marcadores sintéticos. La comprobación no incluyó el artefacto de despliegue ni las rutas autorizadas en staging.
- [x] Con el alias retirado, la comprobación de Apache en ejecución confirmó que `https://remote-check/login` entrega el formulario (`200`) y `https://localhost/remote-check/login` devuelve `403` sin formulario ni redirección. Esta comprobación verificó las entradas al proyecto; no repitió la prueba con marcadores.
- [ ] **Bloqueo de despliegue.** Inspeccionar el artefacto real y confirmar que no contenga archivos sensibles. En staging, verificar que `public/` sea la única raíz web, que las URLs heredadas y `writable/` no permitan acceso directo y que las rutas de entrega sirvan o denieguen fotos y comprobantes según el permiso sobre cada recurso.
- [ ] Definir y automatizar retención, borrado seguro, respaldo y recuperación de fotos pendientes, perfiles, antecedentes, comprobantes y logs.

### 4. Credenciales AWS y autorización de resultados de vivacidad

- [x] `VerificacionLivenessController::crearSesion()` usa `AssumeRole` por 900 segundos y solicita una política de sesión que solo permite `rekognition:StartFaceLivenessSession` en la región configurada. Sin el rol configurado no se crea una sesión de vivacidad. La política limita la acción y la región; no vincula la credencial a un `SessionId` específico.
- [x] El servidor vincula el `SessionId` al usuario, a la sesión autenticada y a la operación `verification.remote` durante 180 segundos. Rechaza vínculos ajenos, inexistentes, vencidos o de otra operación antes de consultar AWS. Las respuestas de creación y consulta usan `Cache-Control: no-store, private`.
- [x] El navegador abre el detector sin parámetros y le entrega las credenciales temporales una sola vez mediante `postMessage`. Ambas partes comprueban el origen y la ventana emisora y usan un origen exacto como destino. El detector conserva las credenciales en memoria durante la captura.
- [x] `tests/feature/VerificacionLivenessTest.php` pasó con AWS simulado: **8 pruebas y 41 aserciones**. Las comprobaciones en Chromium con credenciales sintéticas verificaron la URL sin parámetros, el rechazo de mensajes no válidos y la recuperación si no responde el detector. No validan el servicio AWS ni la cámara real.
- [x] En creación y consulta de resultados de vivacidad, ante una excepción el controlador registra un código de error y responde con un mensaje genérico.
- [ ] **Bloqueo de despliegue.** Configurar el rol y comprobar en IAM que las credenciales del navegador solo permiten iniciar capturas en la región esperada. Publicar el anfitrión y el detector compatibles y validar en staging el flujo completo con cámara real, las denegaciones y que las credenciales no aparezcan en la URL.
- [ ] Aplicar respuestas genéricas a las rutas de mantenimiento de Rekognition, que aún devuelven detalles de AWS a `ADMIN`, y añadir identificadores de correlación.

## Controles pendientes de alta prioridad

### Autenticación y control de acceso

- [ ] Endurecer la renovación automática de la sesión: `Session::$regenerateDestroy` sigue en `false`. Definir y verificar la invalidación de otras sesiones al cambiar contraseña, rol o estado de cuenta. La destrucción del ID anterior al autenticar ya se aplica.
- [ ] Configurar `Cookie::$secure = true` para producción y comprobar atributos efectivos de la cookie de sesión. HSTS debe activarse sólo tras disponer de TLS válido en el dominio real.
- [ ] Usar un nombre de cookie no genérico y definir dominio/path mínimos necesarios.
- [ ] Revisar todos los endpoints para autorización a nivel de objeto (IDOR/BOLA), no sólo los ya revisados. Para cada ID de persona, acreditación, token, archivo o sesión, comprobar pertenencia o permiso explícito.
- [ ] Separar las cuentas de `USER` (personal), `OPERADOR` y `ADMIN`; prohibir cuentas compartidas y registrar altas, bajas, cambios de rol y acciones privilegiadas.
- [ ] Requerir reautenticación/MFA para acciones críticas: abrir periodo, aprobar/rechazar, generar enlace remoto, mantenimiento Rekognition y exportar datos.
- [ ] Aprovisionar `auth_sessions` antes de publicar el código de autenticación y comprobar en staging los plazos configurados, la revocación desde dos navegadores y el aviso para `ADMIN`. La migración local `000008` está excluida por Git y no viaja en un clon limpio.

### Validación de entrada, archivos y XSS

- [x] Para los flujos revisados, el servidor aplica reglas explícitas de tipo, formato, longitud, rango y listas permitidas: inicio de sesión, formularios administrativos de periodos, rechazo y límites de intentos, IDs de rutas, tokens de registro remoto y de prevalidación presencial, parámetros de verificación facial y consultas DataTables de personal, historial y aprobaciones. `ValidacionEntrada` y `EntradaDataTables` no sustituyen CSRF, los permisos ni la titularidad. Los casos automatizados de aceptación, rechazo y regresión se describen en [System.MD](System.MD), sección 9; se ejecutaron localmente con datos sintéticos, no en staging.
- [ ] Revisar las entradas y rutas no cubiertas antes de dar por completa la validación de servidor. La validación del navegador es sólo ayuda de UX.
- [x] Las cinco rutas de carga aplican `CargaImagen`: Base64 estricto cuando corresponde, 7 MiB por solicitud a nivel de aplicación y 5 MiB por imagen; de 80 a 4096 px por lado, hasta 8 millones de píxeles y proporción máxima de 4:1. Se limita el tamaño antes de decodificar Base64 o leer el archivo temporal. Un rechazo local no llama a AWS ni consume un intento biométrico.
- [x] Se comprueba el formato por contenido y la decodificación con GD: sólo JPEG o PNG, y únicamente PNG para los dos POST de foto presencial. No se admiten SVG ni documentos ejecutables como formatos de carga. Por separado, `RespuestaArchivoPrivado` comprueba el tipo por contenido al servir imágenes guardadas.
- [x] Los fallos de Rekognition reportados por el SDK se registran para la persona fotografiada y el periodo activo; los fallos del registro o cambio de foto presencial no consumen los cupos existentes. El cliente usado para analizar las cargas no reintenta automáticamente. Se verificaron los flujos con AWS simulado y una base temporal, no en staging.
- [ ] Añadir una cuota de solicitudes por frecuencia de usuario/token y definir los límites de procesamiento en la infraestructura. No se agregó un timeout personalizado; si PHP corta la solicitud antes de que el SDK responda, no se garantiza registrar el fallo.
- [x] `CargaImagen` intenta recodificar las nuevas cargas JPEG y PNG para eliminar el EXIF antes de enviarlas a Rekognition o guardarlas. Es una limpieza de mejor esfuerzo: si falla, se usa el original ya validado, por lo que el EXIF (incluida la ubicación GPS, si venía en el archivo) puede llegar a AWS y quedar almacenado. No se agrega un log específico para ese fallo ni se procesan fotos ya guardadas.
- [x] `RutasArchivos` solicita el modo `0700` al crear directorios privados.
- [ ] Verificar los permisos efectivos del almacenamiento y confirmar que el servidor no permita acceso HTTP directo ni ejecución de scripts desde ese directorio.
- [ ] Escapar siempre datos al renderizar HTML, atributos, JavaScript, URL y PDF según su contexto. Revisar en particular HTML armado con strings para DataTables/SweetAlert y valores procedentes de base de datos.
- [ ] Aplicar una política de codificación consistente UTF-8 y pruebas de XSS almacenado/reflejado/DOM.

### Cabeceras, navegador y exposición web

- [x] Habilitar CSP en la aplicación (`CSPEnabled = true`), con sólo reporte por defecto y sin recolector. Se movieron estilos a archivos externos en las pantallas y páginas de error revisadas; SweetAlert2 carga JS y CSS locales separados. No se agregaron `unsafe-inline` ni `unsafe-eval`.
- [x] Activar `SecureHeaders` como filtro posterior obligatorio de CodeIgniter. Emite `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin` y protección de enmarcado del mismo origen, entre otras cabeceras. `Permissions-Policy` reserva cámara y micrófono a las pantallas que los necesitan. Se cubren también los errores 400, 404 y 500 generados por el framework. Los recursos estáticos que coinciden con las reglas de `public/.htaccess` reciben sus cabeceras de Apache; el detector de vivacidad tiene su propia CSP en sólo reporte.
- [x] Implementar y verificar localmente la aplicación selectiva y reversible de CSP para nueve pantallas sin captura. Chromium comprobó las nueve con la bandera encendida y apagada, usando las cabeceras reales del servidor de pruebas. En Apache local se comprobó la aplicación y la reversión en `/login` con las mismas directivas, y que la redirección de `/mi-cuenta` sin sesión y el detector siguieran en sólo reporte. El ajuste local se restauró. Véase [System.MD](System.MD), secciones 7 y 9.
- [ ] Verificar las cabeceras y la reversión en el entorno de destino antes de dejar activada la aplicación selectiva. No hay staging configurado; las pruebas locales no acreditan un despliegue.
- [ ] Antes de considerar el bloqueo en las pantallas de captura y en el detector, determinar el efecto de bloquear la compilación WebAssembly (`wasm-eval`), que el detector compilado reportó, y validar el flujo y el reintento con AWS real y cámara física en escritorio y móvil. Ambos quedan fuera de la aplicación selectiva.
- [ ] Configurar `allowedHostnames` con el/los dominios reales y proteger contra Host-header injection. Configurar `proxyIPs` únicamente con proxies reales y confiables.
- [ ] Asegurar que sólo `public/` sea el document root real. Comprobar que el servidor no exponga `.env`, `writable/`, `app/`, `system/`, `tests/`, `vendor/`, respaldos, logs ni dumps SQL, incluso si se generan o copian durante el despliegue.
- [ ] Excluir del artefacto de producción dumps SQL, resultados de carga, archivos de desarrollo y material de prueba. Los SQL versionados de E2E son material de prueba, no volcados de una base real. El contenido del artefacto de despliegue queda por verificar.
- [x] `app/Config/Boot/production.php` desactiva por defecto `display_errors` y `CI_DEBUG` al arrancar en producción. `DebugToolbarFilter` además omite la barra y su recopilación en rutas de procesamiento facial y de entrega de archivos privados; en las demás conserva el comportamiento de CodeIgniter.
- [ ] Confirmar el entorno y la configuración efectivos: sin depuración, sin datos de la barra y con errores genéricos en producción.

### Base de datos y secretos

- [x] El grupo principal (`default`) de `app/Config/Database.php` no trae usuario ni contraseña. `RekognitionFactory` lee las claves AWS desde variables de entorno. El cliente STS de vivacidad usa la cadena de credenciales por defecto del SDK; falta comprobar qué identidad usa efectivamente en el entorno de despliegue y cómo se custodia.
- [x] Confirmar si se expusieron secretos en revisiones previas, remotos, copias o respaldos; rotar y revocar los que se hayan expuesto sin esperar a que se limpie el historial. La ausencia de esos valores en la revisión actual no acredita la rotación.
- [ ] Cargar credenciales por entorno o desde un gestor de secretos, limitar los permisos de las cuentas de aplicación y mantener un ejemplo de configuración sin valores reales. Añadir escaneo de secretos en pre-commit y CI para impedir que se versionen credenciales, llaves privadas o dumps con datos reales.
- [ ] Desactivar `DBDebug` en producción y evitar mensajes de excepción SQL al cliente; el valor del grupo `default` en el repositorio es `true`.
- [x] El grupo `default` declara `utf8mb4` con `utf8mb4_general_ci`; esto no verifica el esquema desplegado ni la consistencia de sus tablas y columnas.
- [ ] Verificar charset y collation en la base desplegada, evaluar una collation moderna y activar el modo SQL estricto tras revisar compatibilidad (`strictOn` está en `false` en el repositorio).
- [ ] Restringir red de MariaDB: no exponerla a Internet, TLS entre aplicación y base si salen de la misma máquina/red de confianza, cuentas separadas por entorno y privilegios mínimos por tabla/operación.
- [ ] Cifrar respaldos y probar restauraciones. Controlar acceso a dumps, logs, binlogs y snapshots.
- [ ] Mantener claves AWS en gestor de secretos/IAM role, rotarlas y auditar su uso; no depender de claves de larga duración en servidores.

### API, abuso y disponibilidad

- [ ] Implementar rate limiting y cuotas para login, liveness, verificaciones, generación/uso de tokens, carga de imágenes, exportaciones y endpoints públicos. Incluir límites por IP, usuario y token.
- [ ] Añadir límites de tamaño de request en Apache/PHP/reverse proxy, timeouts, límites de concurrencia y protección WAF/CDN cuando sea aplicable.
- [ ] Evitar que mensajes de error revelen existencia de cuentas, IDs, tokens, configuración, paths, SQL o detalles AWS.
- [ ] Registrar eventos de seguridad con identificador de solicitud: login exitoso/fallido, denegación de permisos, cambios de rol, tokens, aprobaciones, aperturas de periodo, descargas de documentos y errores de AWS. No registrar contraseñas, tokens completos, CURP/RFC completos, imágenes ni credenciales.
- [ ] Centralizar auditoría inmutable de acciones administrativas, incluyendo quién, cuándo, IP/origen, objeto afectado y resultado. Protegerla contra alteración por administradores ordinarios.
- [ ] Definir alertas para fuerza bruta, accesos administrativos anómalos, fallos de autorización, picos de descargas, cambios de configuración y llamadas AWS inesperadas.

### Dependencias y ciclo de desarrollo

- [ ] Mantener PHP, CodeIgniter, AWS SDK, Dompdf, JavaScript de terceros y Apache/MariaDB con versiones soportadas y parcheadas.
- [x] `.github/workflows/ci.yml` ejecuta PHPUnit, incluidas las pruebas de CSRF y archivos privados, y los escenarios de Playwright con AWS simulado en cada `pull_request` y en `push` a `main`. Ambos pasaron en GitHub en el PR #1. El detalle está en [System.MD](System.MD).
- [x] CI falla ante cualquier aviso de `composer audit` o `npm audit` y repite la auditoría cada semana. Las acciones de GitHub están fijadas a un SHA; la auditoría no las cubre y se actualizan a mano.
- [ ] Exigir los trabajos de CI para fusionar en `main`: la rama no está protegida y un fallo no bloquea los cambios.
- [ ] Añadir a CI SAST y escaneo de secretos. Ampliar la cobertura de las rutas críticas y revisar los avisos antes de desplegar.
- [ ] Generar un SBOM y conservar inventario de versiones, licencias y responsables.
- [ ] Separar entornos dev/test/staging/producción con cuentas, DB, buckets/colecciones AWS y secretos independientes. Prohibir datos biométricos reales en desarrollo.
- [ ] Revisión de código obligatoria, pruebas automatizadas de autenticación/autorización/CSRF/IDOR, y pruebas de regresión para los flujos de acreditación.
- [ ] Definir proceso de parches, gestión de vulnerabilidades, ventana de actualización y plan de reversión.

### Privacidad y biometría

- [ ] Antes de operar, realizar una evaluación de impacto en la privacidad y una revisión legal del tratamiento de datos biométricos del personal activo para verificar su identidad en el contexto laboral. El área responsable de asuntos legales y de privacidad debe determinar la base jurídica, si se requiere consentimiento, si el aviso de privacidad vigente cubre este tratamiento y cómo se atenderán los derechos de las personas titulares. El código no determina estas obligaciones.
- [ ] Aplicar minimización: conservar únicamente fotos, embeddings/`face_id`, PDFs y metadatos estrictamente necesarios; documentar finalidad y periodos de retención por tipo de dato.
- [ ] Cifrar datos sensibles en tránsito y en reposo, incluyendo volúmenes, backups y almacenamiento de objetos. Administrar claves con rotación, acceso mínimo y auditoría.
- [ ] Crear mecanismos verificables para acceso, corrección, eliminación/bloqueo, exportación y atención a incidentes, conforme a la normativa aplicable.
- [ ] Separar identificadores personales de registros biométricos cuando sea posible; restringir el acceso humano a fotografías y registrar toda visualización/descarga.
- [ ] Formalizar contratos/DPA con AWS y demás encargados, regiones autorizadas, transferencias, subprocesadores y borrado al finalizar el servicio.

### Operación y respuesta a incidentes

- [ ] Definir responsables 24/7, runbooks, contactos, clasificación de incidentes, preservación de evidencia, comunicación y criterios de notificación.
- [ ] Monitorear disponibilidad, errores, consumo AWS, latencia, integridad de jobs y capacidad de disco; las fallas de filesystem/AWS no son transaccionales con la DB.
- [ ] Automatizar respaldos cifrados y pruebas periódicas de restauración/recuperación ante desastre.
- [ ] Ejecutar pentest independiente antes del lanzamiento y después de cambios mayores; corregir hallazgos según severidad y volver a probar.
- [ ] Mantener inventario de activos, diagrama de flujo de datos, responsables de cada sistema y evidencias de aprobación para despliegues.

## Verificaciones obligatorias de infraestructura antes de liberar

- [ ] Dominio real con certificado TLS válido, renovación automática y prueba externa de redirección HTTP→HTTPS/HSTS.
- [ ] Apache/PHP ejecutándose con usuario sin privilegios; sistema operativo endurecido, actualizado, firewall mínimo, acceso administrativo con MFA y llaves SSH.
- [ ] Document root apuntando exclusivamente a `public/`; no usar XAMPP/local host como plataforma de producción.
- [ ] Entorno `production`, depuración y toolbar deshabilitados; páginas de error genéricas; logs enviados a una plataforma restringida.
- [ ] Prueba manual y automatizada de matriz de roles, CSRF, sesiones, subida de imágenes, acceso directo a archivos, IDOR, fuerza bruta y exposición de cabeceras.
- [ ] IAM revisado por seguridad: roles separados, mínimo privilegio, CloudTrail/auditoría, alertas de uso anómalo y límites de gasto.
- [ ] Restauración de backup, revocación de credenciales y procedimiento de incidente ensayados.

## Orden recomendado de ejecución

1. Completar la verificación de liberación de archivos privados del hallazgo 3: inspeccionar el artefacto y validar en staging el bloqueo directo y la entrega autorizada. En paralelo, verificar exposición histórica de secretos y revocar y rotar de inmediato los que se hayan expuesto.
2. Preparar el alta y restablecimiento de cuentas reales compatibles con el login Argon2id, limitar intentos de autenticación, completar el endurecimiento de sesiones y cookies y comprobar en staging el login y la protección CSRF ya aplicada.
3. Verificar en staging los controles de vivacidad: permisos efectivos del rol, consulta de resultados ligada a la sesión autenticada y captura real con el detector integrado sin credenciales en la URL.
4. Verificar en el entorno de destino las cabeceras, CSP y su reversión; completar la validación robusta de archivos, los errores seguros y la auditoría.
5. Completar privacidad biométrica, CI de seguridad, endurecimiento de infraestructura, monitoreo, respaldos y pruebas de seguridad.

## Criterio de salida

El producto puede considerarse candidato a producción sólo cuando los hallazgos críticos estén cerrados con evidencia verificable, los puntos de infraestructura hayan sido comprobados en staging, las pruebas de autorización/CSRF/archivos hayan pasado y seguridad, operaciones y privacidad hayan aprobado formalmente el despliegue.
