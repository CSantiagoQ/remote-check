# Contexto Compacto de Proyecto — Checador remoto

## 1. Resumen General del Proyecto

**Checador remoto** es un sistema web de verificación facial para personal activo. Verifica la identidad en modalidad presencial y remota con AWS Rekognition, gestiona fotos de referencia y conserva historial y comprobantes PDF por periodo de acreditación. **No registra entradas, salidas ni asistencia.**

### Usuarios principales

- **USER**: persona trabajadora. Accede a las vistas `app/Views/user/` y `VW_welcome_user`; realiza verificación remota y solo puede consultar sus propias fotos, historial y comprobantes.
- **OPERADOR**: accede a las vistas `app/Views/operador/` y `VW_welcome_operador`; consulta el listado de personal, registra o cambia fotos y realiza verificación presencial. No puede generar enlaces remotos ni administrar periodos.
- **ADMIN**: accede al panel de operador y a las funciones de administración; gestiona aprobaciones remotas, genera enlaces de registro, administra periodos y configura los límites de intentos.

### Funcionalidades principales

- Inicio de sesión por rol, expiración por inactividad y gestión de la propia sesión en **Mi cuenta**.
- Registro y cambio de fotos de referencia.
- Verificación facial 1:1 local/presencial y remota.
- Validación de calidad facial: brillo, lentes, ojos abiertos, oclusión, confianza y pose.
- Flujo remoto especial con token, foto pendiente y aprobación/rechazo por admin.
- Historial de intentos de verificación.
- Generación de comprobantes PDF.
- Administración de periodos de acreditación.
- Almacenamiento privado de fotos de perfil, antecedentes, pendientes y comprobantes PDF.

---

## 2. Stack Tecnológico

### Backend

- **PHP**: `^8.2`
- **Framework**: CodeIgniter 4 `^4.7`
- **Patrón**: MVC CodeIgniter.

### Base de datos

- **MariaDB/MySQL** vía XAMPP.
- Base de datos local: `remote-check-web`, configurada en `.env` mediante `database.default.database`.
- El repositorio no incluye un dump ni una migración base para una instalación nueva. El esquema compatible se aprovisiona fuera del repositorio. Los archivos [`schema-login.sql`](../tests/e2e/support/schema-login.sql) y [`schema-registro-remoto.sql`](../tests/e2e/support/schema-registro-remoto.sql) definen esquemas mínimos y sin datos para las pruebas E2E; no son un esquema de instalación.
- Git excluye `app/Database/Migrations/`. En esta copia hay migraciones locales `2026-12-01-000001` a `2026-12-01-000007` para adaptar `users`, las columnas de auditoría, la configuración y las tablas de historial, y `2026-12-01-000008_CreateAuthSessions.php` para crear `auth_sessions`. No están disponibles en un clon limpio y su presencia no acredita que se hayan aplicado en una base determinada. La migración local `000001` del catálogo a `users` está restringida a `remote-check-web` y requiere MariaDB 12.3.4 o posterior. El esquema de destino debe incluir `auth_sessions` antes de activar el login actualizado.

### Librerías PHP

- `aws/aws-sdk-php ^3.378`
  - AWS Rekognition para detección, comparación, indexación y eliminación de rostros.
- `dompdf/dompdf ^3.1`
  - generación de comprobantes PDF.

### Frontend

- Views PHP/CodeIgniter.
- jQuery local.
- DataTables local.
- SweetAlert2 local.
- W3.CSS.
- Font Awesome CDN.
- `public/css/button-press.css` se carga desde `checador-ui.css` y desde el documento del detector de vivacidad incrustado. Da respuesta visual al pulsar controles habilitados solo si el usuario no ha pedido reducir el movimiento.

### Servicios externos

- **AWS Rekognition**.
- Variables `.env` esperadas:
  - `AWS_REGION`
  - `AWS_ACCESS_KEY_ID`
  - `AWS_SECRET_ACCESS_KEY`
  - `AWS_REKOGNITION_COLLECTION`
  - `AWS_LIVENESS_STREAM_ROLE_ARN`: rol que asume STS para emitir las credenciales temporales de la captura. Si falta el rol o `AWS_REGION`, no se crea la sesión de vivacidad. La región debe coincidir con la del detector React (`us-east-1`).

### Infraestructura local

- Proyecto en XAMPP: `C:/xampp/htdocs/remote-check`.
- URL base local predeterminada: `https://remote-check/` (`app/Config/App.php`); puede configurarse por entorno. El acceso al login es `https://remote-check/login`.
- Apache sirve el proyecto sólo desde el host `remote-check`, con `public/` como raíz web. `https://localhost/remote-check/login` ya no publica el proyecto: devuelve `403` sin redirigir.

---

## 3. Arquitectura

### Patrón general

Arquitectura MVC típica de CodeIgniter 4:

- **Controllers**: flujo HTTP, validaciones de sesión/rol, orquestación de modelos/librerías.
- **Models**: acceso a tablas principales.
- **Libraries**: lógica reutilizable: rutas de archivos, PDF, validación facial, factory AWS.
- **Views**: páginas HTML/PHP con JS embebido para DataTables/SweetAlert.

### Separación de responsabilidades actual

- `RekognitionController`: verificación remota/local, comparación facial, historial, PDF.
- `FotoUsuarioController`: prevalidación de calidad, registro y cambio de foto de referencia.
- `ListadoPersonalController`: vista y datos del listado de personal.
- `NombreUsuarioController`: consulta mínima de nombre para flujos protegidos.
- `RegistroRemotoController`: flujo público con token para subir foto pendiente.
- `Admin/AprobacionesController`: revisión, aprobación y rechazo de fotos remotas.
- `Admin/GenerarLinkController`: generación de enlaces de registro remoto para personal.
- `Admin/PeriodosController`: administración/apertura de periodos.
- `HistoricoIntentosVerificacionController`: historial y entrega autorizada de fotos de acreditaciones exitosas.
- `FotoPerfilController`: entrega autorizada de la foto de referencia de personal activo.
- `ComprobanteController`: entrega autorizada del comprobante PDF.

### Vistas que leen registros de `users`

- `VW_actualizarDatos`: usa `user_id` y `user_names` para el selector de personal.
- `VW_fotoUsuario` y `VW_verificacionLocal`: muestran `full_name`, `rfc` y `curp`.
- `VW_bienvenida` y `VW_estado` del registro remoto: muestran `user_names` y `first_last_name`.

### Flujo general de datos

1. Usuario/operador/admin inicia sesión.
2. Periodo activo se obtiene desde `cfg_asistencias.periodo_activo` mediante `ConfAcreditacionesModel::obtenerPeriodoActivo()`. Si `periodo_activo` es `NULL`/vacío, la app debe tratarlo como que no hay periodo activo.
3. Verificaciones exitosas insertan `asistencias_history`, actualizan `users` y generan PDF.
4. Las fotos y los comprobantes se guardan fuera de la raíz web. Los registros de acreditación y las solicitudes de aprobación conservan los nombres de archivo que les corresponden, no rutas públicas.
5. La cuenta conserva el identificador facial de referencia (`face_id`) de AWS Rekognition.
6. La administración de periodos cambia el periodo activo, reinicia el estado de verificación y expira los tokens que corresponden.

---

## 4. Estructura del Proyecto

### Carpetas/archivos críticos

- `app/Config/Routes.php`: definición manual de rutas.
- `app/Config/*`: configuración CI4, DB, sesiones, seguridad.
- `app/Controllers/`: controladores públicos, de usuario y verificación.
- `app/Controllers/Admin/`: módulos de aprobaciones, generación de enlaces, periodos y configuración de límites de intentos.
- `app/Models/`: modelos DB.
- `app/Libraries/`: utilidades compartidas.
- `app/Views/`: vistas PHP.
- `app/Views/plantilla/VW_menu.php`: layout base con menú según rol.
- `app/Views/operador/VW_listadoPersonal.php` y `public/js/listadoPersonal.js`: pantalla y carga de datos del listado.
- `app/Views/operador/VW_fotoUsuario.php`, `public/js/fotoUsuario.js` y `public/css/registro-facial.css`: vista, lógica y estilos del registro o cambio de foto.
- `app/Views/VW_welcome_user.php` y `app/Views/VW_welcome_operador.php`: pantallas de inicio por rol y guía previa a la captura. Comparten `app/Views/plantilla/VW_framing_demo.php` y `public/js/workerWelcome.js`. Solo el inicio de `USER` usa `public/js/employeeVerificationStatus.js` para consultar el estado de verificación.
- `app/Views/plantilla/VW_brand_mark.php`: icono común del encabezado, el inicio de sesión y las pantallas de registro remoto.
- `writable/uploads/`: almacenamiento privado de fotos, antecedentes, pendientes y comprobantes. `public/uploads/` es una ubicación heredada que la aplicación ya no usa.
- `docs/adr/`: decisiones técnicas vigentes, con su contexto y sus consecuencias.

### Naming conventions observadas

- Controladores: `*Controller.php`.
- Vistas: prefijo `VW_`, ej. `VW_aprobaciones.php`.
- Modelos: `*Model.php`.
- Tablas con prefijos funcionales:
  - `cat_*`: catálogos/entidades base.
  - `ctrl_*`: control/historial.
  - `conf_*`: configuración.

### Librerías importantes

- `App\Libraries\RutasArchivos`
  - construye rutas bajo `WRITEPATH . 'uploads/'`, valida sus componentes y verifica que las lecturas queden dentro de ese almacenamiento.
- `App\Libraries\GeneradorPDF`
  - genera nombres aleatorios para antecedentes y PDF, y crea el comprobante a partir de la imagen privada.
- `App\Libraries\RespuestaArchivoPrivado`
  - entrega imágenes PNG/JPEG y comprobantes PDF con cabeceras que impiden su almacenamiento en caché.
- `App\Libraries\CargaImagen`
  - valida las cargas HTTP de fotos antes de enviarlas a Rekognition; los límites se definen en `app/Config/CargasImagen.php` (sección 6).
- `App\Libraries\ValidacionRostro`
  - detección+validación facial reutilizable.
- `App\Libraries\RekognitionFactory`
  - creación centralizada del cliente AWS y resolución del ID de colección; define `MENSAJE_SERVICIO_NO_DISPONIBLE` para los flujos de identidad.

---

## 5. Base de Datos

### Tablas principales

#### `users`

Catálogo de cuentas del personal y cuentas operativas, gestionado por `UsuarioModel`.

- `user_id`: clave primaria autoincremental.
- `rfc`, `curp`, `user_names`, `first_last_name` y `second_last_name`: datos de identificación.
- `full_name` y `full_name_by_lastnames`: columnas virtuales indexadas que se derivan de los nombres y apellidos. La segunda coloca los apellidos primero.
- `email`, `phone_number`, `zip_code` y `photo_name`.
- `password`: `VARCHAR(255)` en el esquema revisado. El inicio de sesión sólo acepta hashes Argon2id (sección 7).
- `role`: `USER|OPERADOR|ADMIN`; `user_state`: `A` indica una cuenta activa.
- `verified_period`: periodo en el que se verificó la cuenta; no es la configuración del periodo activo. `verified`: `S` verificado, `NULL` pendiente.
- `face_id`: ID de AWS Rekognition que se conserva entre periodos.
- `last_attendance_id`: ID de la última verificación exitosa en `asistencias_history`, no de un registro de asistencia.
- `created_at` y `updated_at`; `updated_at` se actualiza automáticamente.

#### `auth_sessions`

Registro que usa `AuthSessionModel` para validar la vigencia y revocar sesiones. Tiene un registro por inicio de sesión:

- `token_hash`: clave primaria; hash SHA-256 de la clave aleatoria interna, no del ID de sesión de PHP.
- `user_id`: cuenta propietaria, con clave foránea a `users.user_id` y borrado en cascada al eliminar la cuenta.
- `expires_at`: vencimiento por inactividad en segundos Unix. El inicio de sesión limpia los registros vencidos de esa cuenta; los cierres eliminan los registros que revocan.

#### `cfg_asistencias`

Configuración global (`ConfAcreditacionesModel`).
Campos críticos:

- `max_intentos_remotos`: límite para la verificación remota de autoservicio y el registro especial por enlace. Cada flujo cuenta sus propios fallos (`F` y `X` sin operario, respectivamente).
- `max_intentos_locales`: límite para la verificación presencial.
- `periodo_meses`
- `periodo_activo` (`YYYY-NN`)
- `created_at` y `updated_at`: auditoría.

#### `asistencias_history`

Histórico de intentos/acreditaciones.
Campos críticos:

- `usuario_id`
- `operario_id`
- `periodo_numero`
- `exito`
- `contador_fallos`
- `foto_nombre`
- `face_id`
- `pdf_nombre`
- `created_at`: fecha que usan el historial y el conteo de fallos consecutivos; la base debe asignarla al insertar.
- `updated_at`: auditoría de actualización.

Códigos `exito` importantes:

- `F`: fallo autoservicio/remoto normal.
- `I`: fallo presencial/local.
- `X`: fallo de registro especial. `operario_id` nulo identifica el registro remoto por enlace; con operario identifica el registro o cambio de foto presencial. Los `X` con operario no consumen ni reinician los cupos de los otros flujos y no tienen un cupo propio.
- `E`: verificación exitosa tras aprobación de registro remoto por administración.

#### `asistencias_motivos_history`

Motivos de fallos de acreditación: `acreditacion_id` enlaza con el intento en `asistencias_history`; también contiene `motivo`, `operario_id` y `created_at`. No tiene `updated_at` en el esquema de prueba ni en la migración local de auditoría.

#### `tokens_registro`

Tokens remotos generados por admin.
Campos:

- `token`
- `id_usuario`
- `id_admin`
- `periodo_numero`
- `fecha_expiracion`
- `estado`: `activo|intentando|esperando|aprobado|fallo|expirado`
- `created_at` y `updated_at`: auditoría gestionada por la base de datos.

#### `aprobaciones_fotos`

Solicitudes de aprobación de foto remota.
Campos:

- `id_token`
- `id_usuario`
- `id_admin_generador`
- `foto_nombre`
- `estado`: `pendiente|aprobada|rechazada`
- `motivo_rechazo`
- `created_at` y `updated_at`: auditoría. El listado de aprobaciones muestra y ordena la fecha de solicitud con `created_at`.

#### `asistencias_periodos_history`

Periodos de acreditación.
Campos base:

- `numero_periodo` (`YYYY-NN`, único)
- `fecha_inicio`
- `fecha_fin`
- `activo` (`1` activo)

Columnas de auditoría:

- `periodo_anterior`
- `id_usuario_apertura`
- `rol_usuario_apertura`
- `usuarios_reseteados`
- `tokens_expirados`
- `created_at` y `updated_at`

### Relaciones del esquema esperado

Las referencias de la aplicación y las restricciones del esquema de prueba se describen abajo. Hay que comprobar las restricciones efectivas en cada base de destino.

- Claves foráneas a `users.user_id`: `asistencias_history.usuario_id`, `asistencias_history.operario_id` y `asistencias_motivos_history.operario_id`. Las tres conservan `RESTRICT` al actualizar y eliminar.
- `asistencias_motivos_history.acreditacion_id` tiene una clave foránea a `asistencias_history.id`.
- `tokens_registro.id_usuario` y `aprobaciones_fotos.id_usuario` conservan sus nombres y se refieren a `users.user_id` mediante relaciones gestionadas por la aplicación.
- `tokens_registro.id` -> `aprobaciones_fotos.id_token`.
- `users.last_attendance_id` se refiere a `asistencias_history.id` sin una clave foránea.
- La fuente de verdad del periodo activo es `cfg_asistencias.periodo_activo`.
- Si `cfg_asistencias.periodo_activo` es `NULL`/vacío, se interpreta como que no hay periodo activo, aunque operacionalmente siempre debería existir uno.
- `asistencias_periodos_history` mantiene el historial/rango/auditoría de periodos; su columna `activo` es estado auxiliar para el registro del periodo, no la fuente primaria para resolver el periodo activo de la app.

---

## 6. Lógica de Negocio

### Periodo activo

- Formato oficial: `YYYY-NN`.
- `NN` secuencial, `01..12`, reinicia por año.
- Solo un periodo activo a la vez.
- Siempre debe existir un periodo activo en operación normal; si `cfg_asistencias.periodo_activo` está `NULL`/vacío, el sistema debe comportarse como “sin periodo activo” y bloquear flujos que lo requieren.
- Nuevo periodo se calcula automáticamente desde el activo actual.
- Rango de fechas se ingresa manualmente.

### Apertura de nuevo periodo

Módulo: `Admin/PeriodosController`.
Reglas:

- Solo `ADMIN`.
- Bloquea si existe cualquier `aprobaciones_fotos.estado = 'pendiente'` globalmente.
- Usuario solo selecciona `fecha_inicio` y `fecha_fin`; no escribe periodo.
- Confirmación requerida: `ABRIR YYYY-NN`.
- `fecha_fin` se normaliza a `23:59:59`.
- `fecha_inicio` no puede estar en futuro.
- `fecha_fin > fecha_inicio`.
- Nuevo rango no puede solaparse con el periodo activo anterior.
- Gaps entre periodos están permitidos.
- Operación transaccional.
- Lee y bloquea `cfg_asistencias`; usa `cfg_asistencias.periodo_activo` como periodo anterior/fuente de verdad.
- Busca el registro correspondiente en `asistencias_periodos_history` para fechas/auditoría.
- Desactiva el registro del periodo anterior, inserta nuevo registro activo en `asistencias_periodos_history` y actualiza `cfg_asistencias.periodo_activo` al nuevo periodo.
- Reinicia el estado de verificación de todos los registros de `users`:
  - `verified_period = NULL`
  - `verified = NULL`
  - `last_attendance_id = NULL`
  - conserva `face_id`.
- Expira tokens no aprobados del periodo anterior en estados `activo`, `intentando`, `esperando`, `fallo`; no modifica `aprobado`.

### Configuración de límites de intentos

- **Límites de intentos**, disponible en el menú de `ADMIN`, muestra los valores actuales. Cada campo admite un entero de `1` a `255`. Tras confirmar, `Admin/LimitesIntentosController` guarda ambos límites en la fila global de `cfg_asistencias`; no cambia el periodo activo.
- El límite presencial se aplica a la verificación local. El remoto se aplica al autoservicio y al registro por enlace, con conteos separados (sección 5). Los cambios se usan en las siguientes comprobaciones del periodo activo sin reiniciar los fallos acumulados ni reactivar enlaces en estado `fallo`.
- **Guardar cambios** abre un diálogo que solicita la contraseña actual. **Cancelar**, antes de enviar, cierra el diálogo y conserva los valores escritos. Durante el envío se bloquean la confirmación repetida y la cancelación. El diálogo permanece abierto ante un rechazo; el aviso aparece bajo la contraseña, encima de los botones. Si la contraseña es incorrecta, el campo se vacía, recupera el foco y usa la animación de error del inicio de sesión si la persona no prefiere movimiento reducido. Solo un guardado confirmado recarga la pantalla y muestra los valores persistidos.

### Preparación y encuadre

- El inicio de `USER` (`/`) conserva el aviso de privacidad de Sinaloa y la ayuda en un bloque desplegable. Al cargar o cuando el navegador restaura la página desde la caché del historial, consulta con `GET /rekognition/estado-verificacion/{id}` si la cuenta en sesión puede iniciar la verificación remota:
  - Si está disponible, muestra los `intentosRestantes` devueltos por el servidor y **Iniciar verificación facial** hacia `/verificacion-liveness`. No anuncia un límite fijo; el servidor aplica `cfg_asistencias.max_intentos_remotos`.
  - Si la cuenta ya verificó su identidad en el periodo activo, ofrece **Ver mi historial** hacia `/mis-verificaciones`.
  - Si falta la foto de referencia, no hay periodo activo o se agotaron los intentos, explica el motivo y no ofrece iniciar la verificación. Si falla la consulta, ofrece **Volver a consultar**; si la sesión terminó, ofrece **Iniciar sesión**. Sin JavaScript se mantiene el enlace de inicio y la disponibilidad se comprueba en el flujo de verificación.
- El inicio de `OPERADOR|ADMIN` (`/Panel`) enlaza a `/listado-personal` y ofrece instrucciones para el registro y la verificación presencial. El resumen y el apartado de ayuda muestran el límite por persona configurado en `cfg_asistencias.max_intentos_locales`, el mismo que aplica la verificación presencial. Si el valor falta, no es un entero no negativo o falla la consulta, se omiten ambos mensajes sin usar un valor fijo y el apartado queda como **Ayuda**.
- Ambos inicios permiten alternar entre un rostro centrado y uno fuera del centro en una ilustración. La práctica no enciende la cámara, no captura imágenes ni verifica la identidad.
- En la vista compacta de verificación presencial, la ficha muestra el nombre, una miniatura y el estado de la fotografía junto a la cámara, antes de iniciar la captura. El RFC y la CURP se consultan en **Ver datos**. La preparación incluye una lista breve y el desplegable **Ver instrucciones**.
- En las pantallas de captura con óvalo compartido, la vista previa se adapta a la altura disponible. El contorno discontinuo y el sombreado exterior reflejan el estado de encuadre; no cambian las reglas de captura ni de validación facial.
- El registro/cambio de foto, la verificación presencial, la verificación remota sin vivacidad y el registro remoto por token usan `face-api.js` en el navegador para detectar el rostro y sus puntos faciales con los modelos Tiny Face Detector y Face Landmark 68. No cargan un modelo de reconocimiento facial ni calculan descriptores en el navegador; cuando se requiere comparar la identidad, el servidor usa AWS Rekognition.

### Validación de cargas de fotos

- `CargaImagen` se aplica a las cinco rutas POST de carga: registro remoto por enlace, prevalidación y guardado de foto presencial, y verificación 1:1 remota y presencial (sección 8).
- El límite de aplicación es de 7 MiB para la solicitud y 5 MiB para la imagen. Para `multipart/form-data` se exige una longitud de solicitud comprobable mediante `Content-Length` y se comprueba el tamaño del archivo antes de leerlo. Para Base64 se limita la entrada antes de decodificarla y se exige una codificación canónica.
- Se verifica el formato por contenido y que GD pueda decodificar la imagen sin advertencias. Se acepta JPEG o PNG, salvo los dos POST de foto presencial, que exigen PNG en `data:image/png;base64,`. Cada lado debe medir de 80 a 4096 px, con hasta 8 millones de píxeles y proporción máxima de 4:1 en cualquier orientación.
- Tras validar la carga, `CargaImagen` intenta recodificarla en memoria con GD para eliminar el EXIF antes de enviarla a Rekognition o guardarla. Mantiene el formato, conserva la transparencia en PNG y aplica la orientación EXIF de JPEG a los píxeles antes de recodificar. La salida no puede superar 5 MiB.
- Si la limpieza falla, se usa el original ya validado, que puede conservar EXIF. No se agrega un aviso al log ni se consume un intento por ese fallo; el flujo biométrico sigue sus reglas habituales. Esto solo aplica a nuevas cargas por estas rutas, incluida la captura que llega a la comparación 1:1 tras la prueba de vida. No modifica el servicio de vivacidad ni las fotos ya guardadas.
- Un rechazo local de la carga no consulta a AWS ni registra un intento. El análisis facial de estas cargas y la indexación al guardar la foto presencial se realizan sin reintentos automáticos del SDK. No se fija un timeout adicional: si PHP termina la solicitud antes de que el SDK devuelva el error, no se garantiza el registro del fallo ni la respuesta JSON.

### Verificación facial

- Las pantallas remotas con y sin prueba de vida muestran **Antes de activar la cámara**. Al elegir **Activar cámara**, vuelven a consultar la disponibilidad y muestran en la página los mensajes si no pueden iniciar la captura.
- En el flujo con prueba de vida, si el detector incrustado no confirma el inicio en 30 segundos, se cierra y se ofrece reintentar. Al concluir el análisis se cierra el detector y se consulta el resultado. Si la confianza es de al menos 80 y hay una imagen de referencia, comienza la comparación 1:1 sin pedir otra confirmación. La pantalla solo confirma la identidad si la comparación tiene éxito; si falla la prueba de vida o la comparación, vuelve a la preparación con un mensaje.
- Usa AWS Rekognition.
- Validación de calidad en `ValidacionRostro`:
  - brillo mínimo variable
  - sin lentes/gafas
  - ojos abiertos
  - landmarks de ojos/nariz/boca presentes
  - confianza >= 80
  - pose dentro de ±15 grados
- Brillo mínimo:
  - registro/cambio/remoto especial: `80`
  - verificación normal/local: `60`

Los nuevos desacuerdos de rostro se guardan y se devuelven como «El rostro no coincide con la foto de referencia.», con el detalle de similitud cuando aplica. El historial muestra el motivo de fallo tal como se guardó, incluso si contiene terminología anterior. Para los fallos presenciales con un motivo registrado, antepone `Presencial:`.

Si Rekognition falla durante la detección o la comparación 1:1, incluso por un timeout reportado por el SDK, el servidor devuelve el mensaje común de servicio no disponible y registra un solo fallo para la persona verificada en el periodo activo (`F` en autoservicio, `I` en presencial). El fallo consume un intento del cupo correspondiente, igual que un rechazo por calidad facial o por falta de coincidencia.

### Flujo registro/cambio de foto

1. **Confirmar trabajador**: revisar el nombre, ID, RFC, CURP y el estado de la fotografía de referencia antes de continuar.
2. **Capturar foto**: activar la cámara. La captura es automática cuando se cumplen las indicaciones de encuadre. Si la foto pasa la prevalidación, la pantalla detiene la cámara y el detector antes de mostrarla.
3. **Revisar y guardar**: revisar la foto validada y elegir **Volver a tomar** o **Guardar foto**. Si el guardado falla o no se puede confirmar, la pantalla vuelve al paso de captura sin reenviar el comprobante, que el servidor ya podría haber consumido. Si se confirma el guardado, muestra **Fotografía guardada** y un enlace al listado.

- `FotoUsuarioController` recibe una captura PNG en Base64 y el identificador `user_id`.
- La prevalidación comprueba la calidad del rostro y devuelve `token_validacion` si es aceptada. Es de un solo uso, dura cinco minutos y queda ligado a la sesión, a la persona, al periodo activo y al SHA-256 de los bytes originales de la captura, no de la imagen recodificada.
- Para una solicitud elegible, el procesamiento valida la carga con `CargaImagen` antes de comprobar `token_validacion`: una carga inválida conserva su propio error aunque falte el comprobante. Una carga válida exige el comprobante de esa misma captura antes de indexar en Rekognition. Los rechazos por carga o comprobante no llaman a AWS ni registran intentos. Si se guarda un cambio, se intenta eliminar el `face_id` anterior.
- Cada solicitud que falla en la validación facial o al indexar registra un solo `X` para la persona fotografiada y el periodo activo, con el operador en `operario_id`. No se aplica un cupo propio ni se afecta el de verificación o el de registro por enlace.
- Guarda el perfil en `writable/uploads/fotos/{id}.png` y el antecedente, con nombre aleatorio, en `writable/uploads/fotos/antecedentes/{anio}/{periodo}/`. La verificación 1:1 usa ese perfil como referencia y archiva su captura en el mismo directorio de antecedentes del periodo.
- Intenta generar el PDF en `writable/uploads/comprobantesVerificaciones/{anio}/{periodo}/`. Si no se genera, la acreditación se guarda sin un comprobante asociado. El registro o cambio de foto actualiza el estado de verificación de la cuenta.

### Flujo remoto especial por token

- Administración genera un token `activo` para la persona seleccionada y el periodo activo. Su vigencia es de 24 horas.
- La persona trabajadora abre `registro-remoto/{token}` sin iniciar sesión.
- `RegistroRemotoController::index()` es tolerante y muestra estado según token/solicitud usando 4 vistas: `VW_error`, `VW_estado`, `VW_bienvenida`, `VW_registroRemoto`.
- `captura()` y `procesarFoto()` solo permiten tokens procesables: `activo` o `intentando`.
- Token debe no estar expirado y pertenecer al periodo activo.
- El límite del registro por enlace se toma de `cfg_asistencias.max_intentos_remotos`; si ese valor no está disponible, este flujo usa 5. Cuenta sólo los fallos `X` sin operario de la persona en el periodo activo.
- Estados de `tokens_registro.estado`:
  - `activo`: vigente, sin intentos.
  - `intentando`: al menos un intento fallido, aún quedan intentos.
  - `esperando`: foto válida enviada, pendiente de aprobación admin.
  - `aprobado`: flujo remoto aprobado exitosamente.
  - `fallo`: intentos agotados o foto rechazada; debe acudir presencialmente.
  - `expirado`: vencido por fecha o periodo cerrado; bloquea procesos.
- Un fallo devuelto por la validación facial registra `asistencias_history.exito = X` en el periodo activo y su motivo en `asistencias_motivos_history`. Esto incluye un error de AWS/Rekognition al analizar la imagen: la interfaz muestra el mensaje de servicio no disponible, pero el fallo consume un intento. El token pasa a `intentando` si quedan intentos o a `fallo` si se agotan. Si falta la imagen o la carga se rechaza localmente, no se registra intento ni cambia el estado del token.
- La foto válida se guarda con nombre aleatorio en `writable/uploads/fotos/pendientesAprobacion/{tokenId}/`. Una vez guardada, se crea `aprobaciones_fotos.estado = pendiente` y el token pasa a `esperando`.
- Admin aprueba o rechaza.

### Aprobación remota

- `Admin/AprobacionesController`.
- Pendientes muestran foto pendiente.
- Aprobadas muestran foto actual de perfil para auditoría.
- Rechazadas ocultan botón `.btn-visualizar`.
- Aprobar:
  - indexa rostro
  - elimina face anterior si existe
  - copia antecedente
  - genera PDF
  - mueve foto a perfil
  - inserta `asistencias_history` con `exito = E`
  - actualiza `verified = 'S'`, `verified_period`, `face_id` y `last_attendance_id` en `users`
  - marca solicitud aprobada
  - marca token como `aprobado`
- Rechazar:
  - elimina foto pendiente
  - marca la solicitud `rechazada` con `aprobaciones_fotos.motivo_rechazo`, sin registrar un motivo en `asistencias_motivos_history`
  - marca el token como `fallo`.

---

## 7. Sistema de Autenticación y Seguridad

### Autenticación

- Basada en sesiones CodeIgniter. `UsuarioModel::validarCredenciales()` requiere una única cuenta activa con el correo indicado y comprueba un hash Argon2id con `password_verify()`. Rechaza contraseñas almacenadas en texto claro, otros algoritmos y correos activos ambiguos. No devuelve el hash al controlador.
- Al autenticar, `AuthController` registra la sesión mediante `AuthenticatedSession`, que regenera el ID con `regenerate(true)` para destruir el anterior. El controlador renueva el token CSRF.
- Variables de sesión relevantes:
  - `logged_in`
  - `id_usuario`
  - `correo`
  - `nombre`
  - `rol`
  - `auth_session_key`: clave interna que vincula la sesión de CodeIgniter con su registro en `auth_sessions`.
- Las claves de sesión no coinciden necesariamente con las columnas: el inicio de sesión asigna `users.user_id`, `email`, `user_names` y `role` a `id_usuario`, `correo`, `nombre` y `rol`, respectivamente.
- El guardado de límites requiere volver a comprobar la contraseña con `UsuarioModel::validarCredenciales()`. La cuenta debe estar activa, coincidir con el ID de la sesión y conservar el rol `ADMIN`. `Throttler` asigna a cada administrador un cupo de cinco confirmaciones con reposición gradual en 300 segundos; una credencial válida restablece el cupo. La contraseña no se conserva en los mensajes ni en los datos temporales de la sesión.

### Gestión de sesiones

- Los filtros `auth` y `permission` exigen un registro vigente en `auth_sessions`. Una sesión vencida, revocada o anterior a la incorporación de este registro requiere volver a iniciar sesión. Si la validación de sesión falla, los filtros responden `401` para AJAX/JSON o redirigen a `/login` para HTML. En una solicitud de escritura, el filtro CSRF global puede rechazarla antes.
- El plazo por inactividad se renueva con peticiones protegidas y autorizadas que cuentan como actividad. La consulta automática del estado de verificación en el inicio de `USER` está marcada como pasiva y no renueva el plazo. Dejar una pestaña abierta sin actividad en el servidor tampoco lo renueva.
- Los valores predeterminados están en `app/Config/SessionPolicy.php`. En el `.env` de la raíz se pueden ajustar, en segundos, con `sessionpolicy.adminIdleSeconds` (predeterminado: `900` para `ADMIN`) y `sessionpolicy.idleSeconds` (predeterminado: `1800` para `OPERADOR` y `USER`). Una reducción no acorta vencimientos ya registrados; para comprobar el nuevo plazo desde el inicio, cerrar sesión y volver a entrar. Este control es independiente de la expiración y regeneración de `app/Config/Session.php`.
- **Cerrar sesión**, en el encabezado, revoca sólo la sesión actual. **Mi cuenta → Sesión → Cerrar sesión en todos los dispositivos** revoca todas las sesiones de la propia cuenta, incluida la actual. Los demás dispositivos pierden acceso en su siguiente petición protegida; no se cierran las sesiones de otras cuentas.
- En `/Panel`, sólo `ADMIN` ve un aviso si su cuenta tiene otras sesiones vigentes. El aviso muestra el número de sesiones adicionales y enlaza a **Mi cuenta**. No muestra IP ni identificadores de sesión.

### Roles

- `USER`
- `OPERADOR`
- `ADMIN`

### Mapa centralizado de permisos

Archivo: `app/Config/Permissions.php`.

Permisos relevantes:

- `USER`:
  - `dashboard.user`
  - `verification.remote`
  - `user.name.view`
  - `history.own.view`
  - `profile.photo.own.view`
  - `receipt.own.view`
- `OPERADOR`:
  - `dashboard.operator`
  - `staff.list`
  - `staff.photo.manage`
  - `user.name.view`
  - `verification.local`
  - `verification.status`
  - `history.staff.view`
  - `profile.photo.staff.view`
  - `receipt.staff.view`
- `ADMIN`:
  - permisos operativos del `OPERADOR`
  - `history.staff.view`
  - `admin.approvals.manage`
  - `admin.periods.manage`
  - `admin.attendance_limits.manage`
  - `admin.remote_links.create`
  - `rekognition.maintenance`

### Control de acceso actual

- Centralizado en mapa de permisos `app/Config/Permissions.php`.
- Filtros CI4:
  - `App\Filters\AuthFilter` (`auth`) valida sesión.
  - `App\Filters\PermissionFilter` (`permission`) valida permisos declarados por ruta.
- `Routes.php` declara permisos por endpoint con `filter => permission:permiso`.
- Redirección sin permiso en vistas:
  - `USER` -> `/` (`VW_welcome_user`).
  - `OPERADOR|ADMIN` -> `/Panel` (`VW_welcome_operador`).
- Para AJAX/API sin permiso responde JSON con HTTP `401/403`.
- Algunas validaciones manuales permanecen solo como reglas de negocio/propiedad, por ejemplo que USER consulte únicamente su historial/comprobante.

### CSRF

- `app/Config/Filters.php` aplica `App\Filters\CsrfFilter` como filtro previo global. CodeIgniter valida `POST`, `PUT`, `PATCH` y `DELETE`, incluido el inicio de sesión y el envío público de foto por token.
- El token se guarda en la sesión. Puede enviarse en el campo `csrf_test_name` o en la cabecera `X-CSRF-TOKEN` con los nombres configurados por defecto. No se rota en cada solicitud: `AuthController` lo renueva al iniciar sesión correctamente y el cierre de sesión lo invalida al destruir la sesión.
- Una solicitud AJAX sin token válido recibe HTTP `403` con `success: false`, `code: "csrf_invalid"` y `message`. El frontend pide recargar antes de volver a intentar y no reenvía la operación automáticamente. En producción, el filtro de CodeIgniter redirige de vuelta con un error cuando la petición no es AJAX.

### Cabeceras de seguridad y CSP

- `app/Config/Filters.php` aplica `SecureHeaders` como filtro posterior obligatorio: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, `X-Download-Options: noopen` y `X-Permitted-Cross-Domain-Policies: none`. `SecurityHeadersExceptionHandler` conserva las cabeceras para errores 400, 404 y 500 de CodeIgniter sin cambiar el estado ni el formato HTML/JSON.
- `PermissionsPolicyFilter` deniega cámara y micrófono por defecto. Permite cámara del mismo origen para verificación sin prueba de vida, verificación presencial, registro/cambio de foto y captura por enlace cuando la vista contiene video. Sólo el anfitrión de vivacidad permite además micrófono y delega ambos al iframe del mismo origen. Geolocalización, pagos, USB y captura de pantalla se deniegan.
- `app/Config/App.php` habilita CSP. `app/Config/ContentSecurityPolicy.php` configura por defecto `Content-Security-Policy-Report-Only`, sin recolector de reportes. Los estilos de las pantallas y errores revisados se sirven desde archivos CSS; SweetAlert2 usa los archivos locales `public/js/sweetalert2.min.js` y `public/css/sweetalert2.min.css`.
- `CspEnforcementFilter` cambia al modo de bloqueo (`Content-Security-Policy`) sin alterar las directivas. El cambio sólo se aplica en entorno `production` con `CI_DEBUG` desactivado, y sólo en respuestas HTML HTTP 200 a GET de estas rutas exactas: `/login`, `/`, `/Panel`, `/mi-cuenta`, `/mis-verificaciones`, `/listado-personal`, `/admin/aprobaciones`, `/admin/periodos` y `/admin/limites-intentos`. Se habilita con `contentsecuritypolicy.enforceValidatedPages = true`; ponerlo en `false` o quitarlo restaura el modo sólo reporte. La bandera está desactivada por defecto. Las demás rutas (incluidas captura facial y registro remoto), las redirecciones, los errores, JSON y archivos no pasan a modo de bloqueo.
- `public/.htaccess` usa `mod_headers` para agregar `nosniff`, `Referrer-Policy: same-origin` y `X-Frame-Options: SAMEORIGIN` a los recursos estáticos que coinciden con sus reglas. Para `public/liveness-app/index.html` define aparte una CSP en sólo reporte y permite cámara y micrófono del mismo origen; la bandera de CodeIgniter no afecta al detector.

### Debug Toolbar

- El alias `toolbar` sigue configurado como filtro posterior obligatorio, mediante `App\Filters\DebugToolbarFilter`. El filtro omite la barra y la recopilación de sus datos para las solicitudes de prevalidación y procesamiento de fotos, verificación 1:1 presencial y remota, creación de sesiones y consulta de resultados de vivacidad, procesamiento de fotos por token, aprobación de fotos remotas y rutas GET de entrega de archivos privados descritas en la sección 8. Para las demás solicitudes conserva el comportamiento de CodeIgniter.

- `POST /admin/limites-intentos` también se excluye de la recopilación de la barra. La vista HTML de excepciones oculta el campo POST `confirmacion_password`.

### Entrega de archivos privados

- Los controladores verifican permisos y, según el recurso, titularidad, autor de la operación, administrador solicitante o estado del registro. No leen desde `public/uploads/` ni devuelven rutas físicas o nombres internos.
- Las respuestas binarias usan `Cache-Control: no-store, private`, `X-Content-Type-Options: nosniff` y `Content-Disposition: inline` con nombre genérico. El controlador devuelve HTTP `404` si el archivo no existe, no se puede servir o no supera la comprobación de acceso a ese recurso. Los filtros de sesión y permiso siguen aplicándose antes del controlador.
- `public/.htaccess` deniega el acceso directo a `/uploads/` si Apache aplica el archivo con `mod_rewrite`. La regla no sustituye la verificación de la raíz web y del contenido del artefacto de despliegue.

### Validaciones relevantes

- `ValidacionEntrada` aplica reglas de servidor a los datos de inicio de sesión, los formularios administrativos de apertura de periodo, rechazo de foto y límites de intentos, los identificadores de persona y de registro, y los parámetros de verificación facial. Distingue los límites de IDs según el tipo de registro y valida fechas de calendario y texto UTF-8 donde corresponde. Los tokens de registro remoto y de prevalidación presencial exigen 64 dígitos hexadecimales en minúsculas; el identificador de vivacidad exige el formato UUID en minúsculas. La comprobación del formato no reemplaza los permisos, la titularidad ni las reglas de vigencia y estado.
- En el registro remoto, las rutas GET muestran el estado del enlace sin cambiar el estado del token. El POST de procesamiento, además de validar CSRF, expira el token cuando corresponde, por ejemplo si `tokens_registro.periodo_numero !== periodoActivo`.
- Apertura de periodo usa transacción y `FOR UPDATE` sobre `cfg_asistencias` y el registro del periodo anterior en `asistencias_periodos_history`.
- Aprobaciones requieren que el admin generador coincida.
- `USER` opera sobre su propia cuenta en las rutas protegidas de historial, foto de perfil, comprobante, consulta mínima de nombre y verificación remota.
- `OPERADOR` y `ADMIN` pueden consultar el historial del personal mediante `history.staff.view`.
- `OPERADOR` no tiene permiso `admin.remote_links.create`; generar enlaces remotos es exclusivo de `ADMIN`.
- Las pantallas `/registro/{id}`, `/verificacion-local/{id}`, `/actualizarDatos/{id}` y `/mis-verificaciones/{id}` reciben el ID como parámetro de ruta, no como query string.

### Deuda de seguridad

- Quedan pendientes una política de contraseñas, el alta y restablecimiento seguros, la limitación de intentos y MFA para `ADMIN`. Las contraseñas compartidas de prueba no deben usarse para cuentas reales.
- La destrucción del ID anterior se aplica al autenticarse, no a la renovación periódica de sesión. Queda por definir la invalidación de otras sesiones al cambiar la contraseña, el rol o el estado de la cuenta.
- Las rutas sensibles `rekognition/setup`/`indexar` están bajo permiso `rekognition.maintenance` solo para `ADMIN`; conviene mantenerlas deshabilitadas o protegidas adicionalmente en producción si ya no se usan.

---

## 8. Endpoints y Flujo API

Los campos de las solicitudes y las claves JSON se documentan junto a cada endpoint. Los nombres anteriores de los campos renombrados no se mantienen como alias; los consumidores deben usar los nombres vigentes. Las rutas, métodos, permisos y claves de sesión de la sección 7 no cambian con estos renombres.

### Inicio/login

- `GET /login` -> vista login.
- `POST /login` -> autentica con los campos de formulario `email`, `password` y el token CSRF. Antes de consultar las credenciales, valida un correo de hasta 254 bytes y una contraseña no vacía de hasta 1024 bytes, sin recortarla. La clave de sesión para el correo sigue siendo `correo`.
  - Con un token CSRF válido y `X-Requested-With: XMLHttpRequest`, responde con JSON y HTTP `200`: `success: true` y `redirect` (URL de `/` para `USER` o de `/Panel` para los demás roles) al iniciar sesión; `success: false`, `code` (`incomplete_data` o `invalid_credentials`) y `message` al rechazar la solicitud.
  - Ante `invalid_credentials` del intento vigente, el formulario conserva el correo, limpia y enfoca la contraseña y anuncia el error sin recargar ni desplazar el formulario. La alerta tiene espacio reservado; sólo el campo de contraseña se anima si el navegador no solicita movimiento reducido.
  - Con un token CSRF válido y sin ese encabezado, el envío normal del formulario conserva las redirecciones: al destino del rol si el inicio de sesión tiene éxito, o de vuelta al formulario si falla la autenticación.
- `GET /mi-cuenta` -> vista **Mi cuenta → Sesión** para `USER`, `OPERADOR` y `ADMIN` autenticados. La sección contiene el formulario de cierre global; abrir la vista no revoca sesiones.
- `POST /logout` -> requiere sesión y token CSRF. Revoca y destruye sólo la sesión actual y redirige a `/login`. No se admite GET.
- `POST /logout-all` -> requiere sesión y token CSRF. Revoca todas las sesiones de la cuenta autenticada, destruye la sesión local y redirige a `/login`. No acepta un ID de cuenta ni admite GET.
- `GET /` -> inicio de `USER` con consulta del estado de verificación remota (véase «Preparación y encuadre» en la sección 6).
- `GET /Panel` -> home `OPERADOR|ADMIN`.

### Verificación local/liveness

- `GET /verificacion-local` -> redirige a `/listado-personal` si no hay una persona seleccionada.
- `GET /verificacion-local/{id}`
- `GET /verificacion-local/usuario`
- `GET /verificacion-liveness` -> vista de verificación con prueba de vida.
- `POST /verificacion-liveness/crear-sesion` -> requiere CSRF. Devuelve `success`, `sessionId`, `accessKeyId`, `secretAccessKey`, `sessionToken` y `csrf_token` si tiene éxito. El servidor solicita credenciales STS mediante `AssumeRole` por 900 segundos con una política de sesión que solo permite `rekognition:StartFaceLivenessSession` en `AWS_REGION`.
- `GET /verificacion-liveness/resultados/{id}` -> antes de consultar AWS, comprueba que el ID corresponda a la captura vigente en la sesión autenticada, al usuario y a la operación `verification.remote`. El vínculo vence a los 180 segundos; crear una captura nueva reemplaza la anterior en esa sesión. Si la consulta tiene éxito, devuelve `success`, `confidence`, `status` y, solo si el estado es `SUCCEEDED` y AWS la incluye, `imagenReferencia` en Base64.
- `GET /verificacion-SinLiveness`

Las rutas de vivacidad requieren `verification.remote`. Los endpoints de creación y consulta usan `Cache-Control: no-store, private`. Un vínculo inexistente, ajeno, de otra operación o vencido devuelve `success: false` y un mensaje en `error`, sin consultar AWS. Ante fallos de AWS, la respuesta usa el mensaje común de servicio no disponible y el servidor registra un código de error, no el detalle de la excepción.

`public/js/verificacionLiveness.js` abre `public/liveness-app/index.html` en un iframe del mismo origen, sin parámetros. Responde una sola vez a `LIVENESS_INIT_REQUEST` con `LIVENESS_INIT` tras verificar el origen y la ventana del iframe. El detector React verifica que el mensaje venga de su ventana padre del mismo origen, conserva las credenciales en memoria y envía `LIVENESS_READY`. Deben publicarse juntos el anfitrión y el detector compilado para mantener compatible este intercambio.

### Registro/cambio de foto

Estas rutas requieren `staff.photo.manage`.

- `GET /registro` -> redirige a `/listado-personal` si no hay una persona seleccionada.
- `GET /registro/{id}` -> muestra la pantalla de registro o cambio de foto.
- `POST /foto-usuario/validar-calidad` -> recibe JSON con `imagen` (PNG en Base64) y `user_id` (entero positivo o su representación como cadena); devuelve `token_validacion` en caso de éxito.
- `POST /foto-usuario/procesar-imagen` -> recibe los mismos datos y `token_validacion` para procesar la foto. Si tiene éxito, `ruta_foto` contiene la URL autorizada de perfil y `pdf_url` apunta al controlador del comprobante o es `null` si éste no se generó.
- `GET /puede-cambiar-foto/{id}` -> consulta si se puede registrar o cambiar la foto.

Los dos POST esperan solicitudes AJAX (`X-Requested-With: XMLHttpRequest`). Si la cuenta indicada no existe o está inactiva, devuelven `usuario_invalido` en la clave JSON `razon`. Si AWS falla al detectar o indexar el rostro, devuelven `success: false`, `razon: "aws"` y el mensaje común en `message`; para volver a procesar tras un fallo de indexación se requiere otro `token_validacion`, porque el anterior ya se consumió. La pantalla de registro muestra mensajes de acceso para HTTP `401/403` o un mensaje alternativo cuando no puede usar la respuesta de validación o de guardado.

### Rekognition/verificación

- `POST /rekognition/setup` y `POST /rekognition/indexar` -> requieren `rekognition.maintenance` (`ADMIN`) y token CSRF; no se admiten por GET.
- `POST /rekognition/verificar-1a1`
- `POST /rekognition/verificar-1a1-presencial`
- `GET /rekognition/estado-verificacion/{id}`

Los dos POST de verificación 1:1 reciben `foto_test` (archivo) y `user_id` en un formulario `multipart/form-data`. Si la comparación tiene éxito, la respuesta JSON incluye `user_id`, la URL autorizada del antecedente en `ruta_foto` y la URL autorizada del comprobante en `pdf_url` (o `null` si no se generó). Ante errores de AWS durante la detección o la comparación, devuelven `success: false`, `razon: "aws"` y el mensaje común en `message`.

### Listado/historial/comprobante

- `GET /usuario/nombre/{id}` -> devuelve `success: true` y `user_names` en caso de éxito. Requiere `user.name.view`; `USER` solo puede consultar su propio nombre.
- `GET /usuario/foto/{id}` -> foto de referencia de una cuenta `USER` activa. `USER` puede consultar solo la propia (`profile.photo.own.view`); `OPERADOR|ADMIN` pueden consultar las del personal activo (`profile.photo.staff.view`).
- `GET /listado-personal` -> muestra el listado; `GET /listado-personal/obtener-datos` devuelve sus datos para DataTables. Ambos requieren `staff.list`. Los filtros opcionales por columna se envían como parámetros de consulta: `search_user_id`, `search_user_names`, `search_first_last_name`, `search_second_last_name`, `search_rfc`, `search_curp` y `search_email`.
- `GET /actualizarDatos` y `GET /actualizarDatos/{id}` -> muestran la pantalla de actualización de datos.
- `GET /actualizarDatos/getPersonaData/{id}` -> devuelve `success: true`, `user_names`, `phone_number`, `email` y `rfc` cuando encuentra a la persona. Los valores nulos de esos cuatro campos se devuelven como cadenas vacías.
- `GET /mis-verificaciones` y `GET /mis-verificaciones/obtener-datos` -> historial propio y datos para `USER`.
- `GET /mis-verificaciones/{id}` y `GET /mis-verificaciones/{id}/obtener-datos` -> historial de la persona seleccionada y datos para `OPERADOR|ADMIN`.
- `GET /mis-verificaciones/verificacion/foto/{id}` -> antecedente de una acreditación exitosa; `{id}` identifica la acreditación. Requiere `history.own.view` para el titular o `history.staff.view` para `OPERADOR|ADMIN`.
- `GET /verificacion/comprobante/{id}` -> PDF de una acreditación exitosa. El titular requiere `receipt.own.view`. `OPERADOR|ADMIN` requieren `receipt.staff.view` y deben coincidir con `operario_id` de una verificación presencial (`P`), registro (`R`) o cambio de foto (`C`).

La configuración JSON de la vista de historial usa la clave `historicoIntentosConfig.usuarioId`.

### Registro remoto

- `POST /admin/generar-enlace/{id}` -> solo `ADMIN`
- `GET /registro-remoto/{token}`
- `GET /registro-remoto/captura/{token}`
- `POST /registro-remoto/procesar-foto` -> el cliente envía `token` y la imagen como archivo `foto` o como Base64 en `imagen`. El token CSRF se envía por separado en `X-CSRF-TOKEN`. Un rechazo local devuelve `success: false` y `message` sin consumir intentos. Si falla la validación facial, devuelve además `razon` e `intentosRestantes`; `razon: "aws"` identifica un fallo del servicio sin eximirlo del límite de intentos.

### Aprobaciones admin

- `GET /admin/aprobaciones`
- `GET /admin/aprobaciones/obtener-datos`
- `GET /admin/aprobaciones/ver-foto/{id}` -> sólo el administrador que generó la solicitud puede ver su foto: la pendiente si está en revisión o la de perfil actual si fue aprobada. No sirve fotos de solicitudes rechazadas.
- `POST /admin/aprobaciones/aprobar/{id}` -> ante una excepción de AWS capturada durante la aprobación, devuelve `success: false` y el mensaje común en `message`.
- `POST /admin/aprobaciones/rechazar/{id}`

### Periodos

- `GET /admin/periodos` -> solo `ADMIN`
- `POST /admin/periodos/abrir` -> solo `ADMIN`

### Límites de intentos

Ambas rutas requieren sesión vigente y el permiso `admin.attendance_limits.manage`, exclusivo de `ADMIN`.

- `GET /admin/limites-intentos` muestra la configuración global vigente.
- `POST /admin/limites-intentos` recibe los campos de formulario `max_intentos_remotos`, `max_intentos_locales`, `confirmacion_password` y el token CSRF. En AJAX (`X-Requested-With: XMLHttpRequest`), devuelve HTTP `200` con `success: true` si guardó, o `success: false`, `code` y `message` si el controlador rechaza la operación. Los códigos de negocio son `invalid_limits`, `password_required`, `invalid_credentials`, `confirmation_throttled` y `save_failed`. Los filtros mantienen los HTTP `401/403` según la sección 7. Una petición HTML que llega al controlador retorna HTTP `303` a la misma pantalla con el resultado en la sesión.

### Respuestas API típicas

Las operaciones con JSON de negocio suelen devolver `success` y `message`; los campos adicionales dependen del endpoint. Por ejemplo, los POST de registro/cambio de foto también devuelven `csrf_token`. El rechazo del filtro CSRF es distinto: ocurre antes del controlador y, para AJAX, devuelve HTTP `403` con `code: "csrf_invalid"` (sección 7).

Ejemplo de error de negocio:

```json
{ "success": false, "message": "Faltan datos: imagen o user_id.", "csrf_token": "..." }
```

DataTables: `EntradaDataTables` valida los parámetros que consumen el listado de personal, el historial y las aprobaciones. Admite páginas de 1 a 100 filas, desplazamientos de 0 a 100 000, columnas de orden permitidas por cada tabla y dirección `asc` o `desc`. La búsqueda general admite hasta 254 caracteres UTF-8; cada endpoint valida sus filtros específicos. Una entrada inválida conserva HTTP `200` y la estructura de DataTables, con un `draw` válido (o `0` si es inválido), recuentos en cero, `data` vacío y una clave `error`.

```json
{ "draw": 1, "recordsTotal": 0, "recordsFiltered": 0, "data": [] }
```

---

## 9. Estado Actual del Desarrollo

### Cobertura funcional

- Alcance funcional: flujos de identidad de las secciones 1 y 6, listado de personal, gestión de periodos y configuración de límites de intentos. No hay módulo de asistencia.
- El listado, la consulta de nombre y la gestión de fotos usan las rutas de la sección 8, sin alias heredados.
- Los nombres de los nuevos antecedentes, pendientes y PDF son aleatorios. El nombre interno del perfil conserva el ID de la persona y el directorio de pendientes se identifica por el ID del token.

### Validación y pendientes

- Los archivos PHP y JavaScript del cambio de campos de la sección 8 pasaron las comprobaciones de sintaxis (`php -l` y `node --check`). Los E2E descritos abajo cubren la búsqueda de personal y el envío de campos de foto y verificación con datos sintéticos; no acreditan las consultas específicas de datos y nombre.
- La comprobación de la migración a `users` en `remote-check-web` confirmó los nombres de las columnas, el mismo conteo de filas antes y después, las dos expresiones virtuales con sus índices y las tres claves foráneas entrantes. Pasó `php -l` en los archivos modificados. Esa comprobación es anterior a los cambios de nombres de tablas y columnas de las secciones 2 y 5. La suite E2E descrita abajo crea una base con los nombres vigentes, pero no verifica su aplicación en `remote-check-web`: sigue pendiente allí la comprobación en navegador del inicio de sesión para los tres roles, listado y búsqueda, consulta de datos, historial, aprobaciones y las vistas de foto y registro remoto afectadas. La reversión no se ejecutó.
- La tabla de rutas de CodeIgniter confirma el registro de las rutas de listado, nombre y fotos con sus permisos. El usuario reportó haber verificado las rutas nuevas. Estas comprobaciones no acreditan una validación integral del flujo biométrico ni un despliegue.
- Las pruebas de humo de inicio en Edge, con cámara sintética y respuestas de prueba locales, confirmaron que las cuatro pantallas que usan `face-api.js` llegan a la búsqueda de rostro, cargan los modelos de detección y puntos faciales y no solicitan el modelo de reconocimiento. No se comprobaron la comparación facial, el envío de fotos, las escrituras en base de datos ni las llamadas a AWS.
- La ficha de registro/cambio de foto y verificación presencial se comprobó en Edge con datos simulados, en ventanas de móvil vertical y horizontal, tableta y escritorio. Se verificaron el acceso a **Ver datos** por teclado y el ajuste de nombres largos. No se probó en un teléfono físico.
- `tests/feature/CsrfProtectionTest.php` comprueba que se rechacen tokens ausentes, inválidos o de otra sesión, que se acepte el token válido por formulario o cabecera, que el envío público y el cierre global también exijan validación y que ambos cierres y el mantenimiento de Rekognition sean sólo POST. Las pruebas de aceptación usan una ruta de prueba; no validan los recorridos de navegador de extremo a extremo.
- `tests/feature/AuthenticatedSessionTest.php` comprueba con reloj de prueba y SQLite los límites por rol, la renovación, las consultas pasivas, el rechazo de sesiones sin registro y el alcance de la revocación.
- Se verificó la aplicación y reversión de la migración `000008` en MariaDB temporal. En XAMPP se aplicó únicamente `000008` a `remote-check-web` y se comprobó la tabla, su clave foránea y su registro en el historial de migraciones. El usuario confirmó un inicio de sesión correcto en Brave tras la aplicación; no se verificó allí la matriz de roles ni se hicieron pruebas en staging.
- Se migraron las 48 cuentas de prueba de la base local `remote-check-web` sin cambiar el esquema. La comprobación posterior confirmó 48 hashes Argon2id distintos, compatibles con las contraseñas de prueba existentes, y ninguna cuenta pendiente.
- `tests/database/UsuarioCredencialesTest.php` pasó con SQLite en memoria. Comprueba la aceptación de Argon2id y el rechazo de credenciales incorrectas, texto claro, otros algoritmos, cuentas inactivas y correos activos ambiguos. No consulta la base local migrada.
- `tests/feature/LimitesIntentosTest.php` pasó en SQLite en memoria: comprueba el guardado con la credencial de la cuenta activa, el rechazo sin cambios persistidos, el control de intentos, los filtros y el contrato JSON del diálogo. En Chromium, con respuestas simuladas, se verificaron la espera con el diálogo abierto, el error bajo la contraseña, el reintento y el movimiento reducido en escritorio y móvil.
- `tests/unit/ValidacionEntradaTest.php`, `tests/unit/EntradaDataTablesTest.php` y `tests/feature/ValidacionEntradasTest.php` cubren formatos, tipos y límites de los campos, casos válidos, los contratos de rechazo y la precedencia del error de carga de foto. Las comprobaciones de integración usan SQLite en memoria; no sustituyen la comprobación en MariaDB de los recorridos E2E.
- Pasaron las 24 pruebas de Playwright en `tests/e2e/` con Chromium, la cuenta E2E dedicada de MariaDB local, bases desechables, cuentas sintéticas con Argon2id y almacenamiento y PDF reales. En los escenarios faciales se simula AWS y se sustituye la captura o el detector; no se validaron cámara física, encuadre, AWS real, Apache ni staging:
  - **Sesión:** formulario, inicio de sesión, destino, acceso a **Mi cuenta** según el rol y cierre local para `USER`, `OPERADOR` y `ADMIN`. El rechazo de credenciales no navega ni mueve la tarjeta o el botón, con o sin movimiento reducido. Con dos sesiones de `ADMIN` se comprueban el aviso y el cierre global, que deniega el acceso siguiente sin afectar a otra cuenta.
  - **Registro por enlace:** envío, aprobación y rechazo, comprobante del titular, control de qué administrador puede aprobar y bloqueo del reenvío durante la revisión sin duplicar la solicitud ni reemplazar la foto pendiente.
  - **Verificación:** recorridos presencial, con y sin prueba de vida y consulta de comprobantes. En autoservicio con prueba de vida se comprueban la confianza insuficiente y la falta de coincidencia, así como el bloqueo del sexto intento tanto en pantalla como en el servidor tras cinco comparaciones fallidas.
  - **Foto de referencia:** registro, cambio e historial; si la persona completa la verificación después de validar una foto nueva, se rechaza guardarla y se conserva la foto original sin registrar un cambio.
  - **Validación de cargas y fallos de AWS:** el Base64 inválido del registro presencial se rechaza aunque falte `token_validacion`. Los rechazos locales de prueba no consumen intentos; los errores simulados de detección, comparación e indexación se contabilizan según el flujo. Los fallos del registro presencial quedan en el historial sin afectar los cupos 1:1; el error de indexación genera una sola llamada al simulador. `tests/unit/CargaImagenTest.php` y `tests/database/FallosEspecialesTest.php` cubren límites de carga y separación de cupos, incluido el de registro por enlace.
  - **Eliminación de EXIF:** PHPUnit comprueba con imágenes sintéticas la limpieza y orientación de JPEG, la limpieza y transparencia de PNG y el respaldo al original con EXIF dañado. Playwright verifica con Rekognition simulado que el PNG llega sin EXIF al servicio y se guarda limpio, que un archivo con los mismos píxeles y distinto EXIF no reutiliza el comprobante de prevalidación y que el registro por enlace conserva el JPEG original cuando falla la limpieza.
  - **Periodos:** apertura y caducidad del enlace anterior, bloqueo de apertura mientras hay una revisión pendiente y regreso a estado pendiente de una persona ya verificada, que puede verificarse de nuevo y consultar ambos comprobantes.
  - **Límites de intentos:** sólo `ADMIN` puede guardar los límites globales y el servidor exige que ambos valores sean válidos.
- Para repetir la suite, usar MariaDB local en `127.0.0.1` con una cuenta dedicada a E2E, no `root`. El ejecutor `tests/e2e/support/run-login.php` no usa `.env` ni la base de la aplicación: crea y elimina una base desechable `remote_check_e2e_*` por ejecución y genera cuentas y archivos sintéticos sobre los esquemas mínimos de `tests/e2e/support/`. La cuenta de conexión queda disponible para futuras ejecuciones.
  - En esta instalación local se aprovisionó `remote_check_e2e_runner`@`127.0.0.1` para el puerto `3308`. Sus permisos directos (`CREATE`, `DROP`, `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `REFERENCES`) se limitan al patrón `remote\_check\_e2e\_%`. La instancia concede además acceso a `test.*` mediante el rol `PUBLIC`; el ejecutor no usa esa base. Se verificaron la conexión desde PHP y los permisos efectivos. Las pruebas E2E descritas arriba se ejecutaron con esta cuenta.
  - En Git Bash, configurar las variables en la terminal desde la que se ejecutarán las pruebas. Si se ejecutan desde otro proceso, iniciarlo después de exportarlas desde esa misma terminal. Al ejecutar `read`, esperar el aviso e introducir la contraseña antes de continuar con el siguiente comando. No guardarla en `.env`, en scripts ni en el historial de comandos. Para otra instalación, usar su cuenta y puerto locales (el puerto predeterminado del ejecutor es `3306`).

  ```bash
  export E2E_DB_USER=remote_check_e2e_runner E2E_DB_PORT=3308
  IFS= read -r -s -p 'Contraseña de MariaDB para E2E: ' E2E_DB_PASSWORD
  echo
  export E2E_DB_PASSWORD
  ```

  Ejecutar cada escenario de periodos y el de límites de intentos por separado:

  ```sh
  php tests/e2e/support/run-login.php --registro-remoto --presencial --liveness --sin-liveness --foto-usuario
  php tests/e2e/support/run-login.php --periodos
  php tests/e2e/support/run-login.php --periodo-bloqueado
  php tests/e2e/support/run-login.php --periodo-reinicio
  php tests/e2e/support/run-login.php --limites-intentos
  ```

  Sin opciones, `php tests/e2e/support/run-login.php` ejecuta solo la suite de sesión.
- **Cabeceras y CSP:** `tests/feature/SecurityHeadersTest.php` cubre el modo por defecto, cabeceras de error y permisos de captura. La suite `tests/e2e/csp-enforcement.spec.js` comprueba las nueve rutas, sus flujos y las exclusiones con respuestas del servidor de pruebas sin reescribir cabeceras. Chromium comprueba que los scripts y estilos no autorizados se bloquean con la bandera activa y sólo se reportan al desactivarla, con las mismas directivas. Ejecutar cada modo por separado:

  ```sh
  php tests/e2e/support/run-login.php --csp-enforcement
  php tests/e2e/support/run-login.php --csp-report-only
  ```

  En Apache local (`https://remote-check`) se comprobó que `/login` enviara una sola cabecera CSP, que al desactivar la bandera volviera a sólo reporte con las mismas directivas y que la redirección de `/mi-cuenta` sin sesión y `/liveness-app/index.html` conservaran sólo reporte. Se restauró la configuración local. No hay validación de despliegue.
- **CSP del detector de vivacidad:** la prueba de humo del detector compilado servido por Apache llegó a `LIVENESS_READY` con entradas sintéticas, sin tráfico a AWS. Chromium reportó `wasm-eval` en `script-src` al intentar compilar WebAssembly. No se comprobó el efecto de bloquearlo ni el flujo completo y el reintento con cámara física y AWS real en escritorio y móvil; el detector se mantiene en sólo reporte.
- `.github/workflows/ci.yml` ejecuta GitHub Actions en cada `pull_request`, en `push` a `main` y de forma manual, con PHP 8.5 en Ubuntu. Una ejecución semanal repite sólo la auditoría de dependencias. Los trabajos son dos:
  - **`Checks`:** reúne tres comprobaciones cortas, porque GitHub factura cada trabajo por minuto completo. El fallo de una no impide ejecutar las demás.
    - **Auditoría de dependencias:** `composer audit` y `npm audit` fallan ante cualquier aviso, sin importar su severidad.
    - **Control de comentarios:** impide comentarios nuevos respecto de `.comment-baseline.json`, también en los archivos YAML.
    - **PHPUnit:** `composer test -- --no-coverage`.
  - **`Playwright E2E`:** los siete escenarios descritos arriba, uno tras otro, contra un contenedor desechable de MariaDB 12.3.4 y con AWS simulado. A diferencia del entorno local, usa la cuenta `root` de ese contenedor. Si falla una prueba, conserva las trazas, que sólo contienen datos sintéticos, durante siete días.

  Ambos trabajos pasaron en GitHub en el PR #6. No se han comprobado la ejecución semanal ni el comportamiento de `Checks` cuando falla una comprobación. Esto no acredita Apache, AWS real, cámara física ni staging. Las dependencias y las acciones de GitHub, fijadas a un SHA, se actualizan a mano.
- `tests/feature/ArchivosPrivadosTest.php` pasó localmente con archivos sintéticos y datos simulados. Cubre acceso por rol y pertenencia, perfiles inactivos, archivos ausentes y tipos rechazados, validación de rutas, cabeceras y generación del PDF desde un antecedente privado. No ejercita los flujos biométricos de extremo a extremo, AWS, la base desplegada ni las reglas de Apache.
- En XAMPP local no hay archivos heredados que trasladar: `public/uploads/` está vacío, las personas activas con referencia facial registrada tienen su foto en `writable/uploads/` y no hay solicitudes pendientes en `remote-check-web`. La prueba con marcadores sintéticos previa al retiro del alias de `localhost` verificó que Apache no los servía directamente. Su alcance y los requisitos de liberación se detallan en el hallazgo 3 de [Security.MD](Security.MD).
- No hay lectura de respaldo ni se requiere trasladar fotos históricas o PDF emitidos. Los registros históricos se pueden conservar, pero sus archivos sólo se podrán consultar si están en el almacenamiento privado.
- El control de sesiones de vivacidad se verificó con `tests/feature/VerificacionLivenessTest.php` y AWS simulado. La compilación del detector pasó con Node.js 26; las comprobaciones locales en Chromium usaron credenciales sintéticas para verificar el intercambio sin parámetros en la URL, el rechazo de mensajes no válidos y el reintento cuando el detector no responde. Quedan pendientes la compilación con Node.js 22 y la prueba en staging con cámara real y permisos efectivos de IAM.
- En el entorno de destino quedan pendientes la validación de apertura de periodos y la revisión del tamaño de `asistencias_history.foto_nombre`.

---

## 10. Convenciones y Restricciones

### Convenciones de código

- **Respuestas:** usar `$this->response->setJSON()` sin `setStatusCode()` distinto de 200 para errores de negocio. Las rutas de entrega de archivos conservan la respuesta binaria y pueden devolver `404` cuando el recurso no está disponible para quien lo solicita.
- Mantener cambios mínimos y localizados.
- Usar «Personal» para el colectivo y «persona trabajadora» o redacción directa al dirigirse a alguien. Para el comportamiento existente, usar «verificación facial», no «registro de asistencia».
- Usar modelos/librerías existentes antes de duplicar lógica.
- Validar sintaxis con `php -l` tras cambios PHP.
- Preferir `RutasArchivos` para rutas filesystem.
- Preferir `GeneradorPDF` para nombres PDF/fotos asociadas.
- Preferir `RekognitionFactory` para AWS.
- Preferir `ValidacionRostro::detectarYValidar()` para detección facial.
- Usar `ConfAcreditacionesModel::obtenerPeriodoActivo()` para periodo activo.
- Usar `UsuarioModel::estaVerificadoEnPeriodo()` para condición de verificado.

### Decisiones arquitectónicas

- No usar múltiples periodos activos.
- `face_id` se conserva al abrir nuevo periodo.
- La apertura de periodo reinicia el estado de verificación sin eliminar las fotos de referencia.
- Aprobaciones pendientes bloquean apertura de periodo.
- Tokens viejos no aprobados deben expirar al abrir periodo.
- El usuario no escribe nuevo periodo; sistema lo calcula.

### Restricciones

- No introducir nuevas dependencias sin necesidad.
- Conservar rutas, permisos y claves de integración vigentes salvo cambio explícito de contrato.
- No cambiar estructura DB sin SQL explícito/manual o confirmación.
- No asumir FKs inexistentes.

---

## 11. Riesgos Técnicos

### Seguridad

- El login exige Argon2id. Antes de liberar, falta definir el alta y restablecimiento de cuentas reales, excluir las credenciales compartidas de prueba y limitar intentos de autenticación.
- Mantener actualizado el mapa centralizado de permisos para evitar rutas nuevas sin protección.
- No versionar secretos de AWS. Para vivacidad, verificar en staging la identidad efectiva que usa el SDK para STS y los permisos del rol configurado (véase [Security.MD](Security.MD)).

### Integridad de datos

- Las relaciones que solo controla la aplicación, como las referencias de usuarios en tokens y aprobaciones, pueden admitir registros huérfanos.
- Verificar el ancho de `asistencias_history.foto_nombre` en la base de destino para evitar truncar nombres o rutas.

### Concurrencia

- Apertura de periodo usa transacción y locks, pero conviene probar en MySQL/MariaDB real.
- Aprobación concurrente vs apertura de periodo: apertura bloquea si hay pendientes; backend aprobación también valida estado.

### Escalabilidad

- El reinicio masivo del estado de verificación en `users` puede ser costoso si hay muchos registros.
- Operaciones filesystem no están transaccionadas con DB.
- AWS calls síncronas pueden ralentizar requests.

### Code smells/deuda

- Muchos controladores aún tienen lógica de negocio pesada.
- Persisten algunas validaciones manuales en controladores solo para reglas de negocio/propiedad; evitar reintroducir validaciones duplicadas de auth/rol.
- Falta capa de servicios para procesos complejos (aprobación, acreditación exitosa, apertura periodo).
- Las vistas protegidas que cargan `public/js/httpGlobalHandlers.js` manejan las respuestas HTTP `401/403` de `fetch`, jQuery y DataTables. Ante `401` muestran “Sesión expirada” y redirigen a `/login`. El wrapper de `fetch` y el manejador jQuery distinguen el `403` por `csrf_invalid` y piden recargar en lugar de mostrar “No tiene permiso”. Login y registro remoto público manejan ese rechazo por separado. **Límites de intentos** muestra el mensaje del filtro dentro del diálogo, sin redirección ni reintento automático.

---

## 12. Contexto Compacto Final

**Checador remoto** verifica identidad y administra fotos de referencia para personal activo; no registra asistencia. Funciona con CodeIgniter, AWS Rekognition, MySQL/MariaDB y Dompdf. Los roles `USER`, `OPERADOR` y `ADMIN` operan con sesiones y permisos por ruta (sección 7).

Para ubicar una operación, consultar las rutas de la sección 8 y los controladores de la sección 3. Las secciones 5 y 8 documentan las claves vigentes del esquema y de los contratos JSON.

La verificación se organiza en torno al periodo activo de `cfg_asistencias.periodo_activo`. La sección 6 describe los flujos de foto y registro remoto, las decisiones de aprobación, las reglas de apertura de periodo y la configuración de límites de intentos. Las secciones 9 y 11 reúnen las validaciones pendientes y los riesgos activos.
