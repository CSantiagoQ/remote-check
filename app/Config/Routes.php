<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

//
// Rutas de pantalla de inicio
//
$routes->get('/Panel', 'HomeController::indexOperador', ['filter' => 'permission:dashboard.operator']);
$routes->get('/',      'HomeController::indexUser',     ['filter' => 'permission:dashboard.user']);

//
// Rutas para la Verificacion Local
//
$routes->group('verificacion-local', ['filter' => 'permission:verification.local'], function ($routes) {
  $routes->get('',        'VerificacionLocalController::index');
  $routes->get('(:num)',  'VerificacionLocalController::index/$1');
  $routes->get('usuario', 'VerificacionLocalController::obtenerUsuario');
});

//
// Rutas de Verificacion Remota con Liveness
//
$routes->group('verificacion-liveness', ['filter' => 'permission:verification.remote'], function ($routes) {
  $routes->get('',                  'VerificacionLivenessController::index');
  $routes->post('crear-sesion',     'VerificacionLivenessController::crearSesion');
  $routes->get('resultados/(:segment)', 'VerificacionLivenessController::obtenerResultados/$1');
});

//
// Ruta de Vista de Verificacion Sin Liveness (Remota)
//
$routes->get('/verificacion-SinLiveness', 'VerificacionSinLivenessController::index', ['filter' => 'permission:verification.remote']);

//
// Registro y cambio de foto
//
$routes->get('registro',                             'FotoUsuarioController::index',           ['filter' => 'permission:staff.photo.manage']);
$routes->get('registro/(:num)',                      'FotoUsuarioController::index/$1',        ['filter' => 'permission:staff.photo.manage']);
$routes->post('foto-usuario/validar-calidad',        'FotoUsuarioController::validarCalidadImagen', ['filter' => 'permission:staff.photo.manage']);
$routes->post('foto-usuario/procesar-imagen',       'FotoUsuarioController::procesarImagen',       ['filter' => 'permission:staff.photo.manage']);
$routes->get('puede-cambiar-foto/(:num)',            'FotoUsuarioController::puedeCambiarFoto/$1', ['filter' => 'permission:staff.photo.manage']);

//
// Rutas de Rekognition
//
$routes->group('rekognition', function ($routes) {
  $routes->post('setup',                     'RekognitionController::setup',                 ['filter' => 'permission:rekognition.maintenance']);
  $routes->post('indexar',                   'RekognitionController::indexarFotosLocales',   ['filter' => 'permission:rekognition.maintenance']);
  $routes->post('verificar-1a1',             'RekognitionController::verificarUnoAUno',      ['filter' => 'permission:verification.remote']);
  $routes->post('verificar-1a1-presencial',  'RekognitionController::verificarPresencial',   ['filter' => 'permission:verification.local']);
  $routes->get('estado-verificacion/(:num)', 'RekognitionController::estadoVerificacion/$1', ['filter' => 'permission:verification.status,verification.remote']);
});

// Rutas de Login
$routes->group('login', function ($routes) {
  $routes->get('',  'AuthController::index');
  $routes->post('', 'AuthController::login');
});

// Cuenta y cierre de sesión
$routes->get('/mi-cuenta', 'CuentaController::index', ['filter' => 'auth']);
$routes->post('/logout', 'AuthController::logout', ['filter' => 'auth']);
$routes->post('/logout-all', 'AuthController::logoutAll', ['filter' => 'auth']);

//
// Actualización de datos del personal
//
$routes->group('actualizarDatos', ['filter' => 'permission:staff.photo.manage'], function ($routes) {
  $routes->get('',                      'ActualizarDatosController::index');
  $routes->get('(:num)',                'ActualizarDatosController::index/$1');
  $routes->get('getPersonaData/(:num)', 'ActualizarDatosController::getPersonaData/$1');
});

// Consulta de datos del usuario para procesos protegidos
$routes->get('usuario/nombre/(:num)', 'NombreUsuarioController::nombre/$1', ['filter' => 'permission:user.name.view']);
$routes->get('usuario/foto/(:num)', 'FotoPerfilController::mostrar/$1', ['filter' => 'permission:profile.photo.own.view,profile.photo.staff.view']);

// Listado de personal
$routes->group('listado-personal', ['filter' => 'permission:staff.list'], function ($routes) {
  $routes->get('',              'ListadoPersonalController::index');
  $routes->get('obtener-datos', 'ListadoPersonalController::obtenerDatos');
});

// Historial de intentos de verificación
$routes->group('mis-verificaciones', function ($routes) {
  $routes->get('',                         'HistoricoIntentosVerificacionController::index',        ['filter' => 'permission:history.own.view']);
  $routes->get('obtener-datos',            'HistoricoIntentosVerificacionController::obtenerDatos', ['filter' => 'permission:history.own.view']);
  $routes->get('(:num)',                   'HistoricoIntentosVerificacionController::index/$1',     ['filter' => 'permission:history.staff.view']);
  $routes->get('(:num)/obtener-datos',     'HistoricoIntentosVerificacionController::obtenerDatos/$1', ['filter' => 'permission:history.staff.view']);
  $routes->get('verificacion/foto/(:num)', 'HistoricoIntentosVerificacionController::foto/$1',      ['filter' => 'permission:history.own.view,history.staff.view']);
});

// Comprobante para el titular o quien realizó la operación presencial
$routes->get('verificacion/comprobante/(:num)', 'ComprobanteController::consultarComprobante/$1', ['filter' => 'permission:receipt.own.view,receipt.staff.view']);

// Rutas para el Registro Remoto público con token
$routes->post('admin/generar-enlace/(:num)',   'Admin\GenerarLinkController::generar/$1', ['filter' => 'permission:admin.remote_links.create']);
$routes->get('registro-remoto/captura/(:segment)', 'RegistroRemotoController::captura/$1');
$routes->get('registro-remoto/(:segment)',         'RegistroRemotoController::index/$1');
$routes->post('registro-remoto/procesar-foto', 'RegistroRemotoController::procesarFoto');

// Panel de Aprobaciones (ADMIN)
$routes->group('admin/aprobaciones', ['filter' => 'permission:admin.approvals.manage'], function ($routes) {
  $routes->get('',                 'Admin\AprobacionesController::index');
  $routes->get('obtener-datos',    'Admin\AprobacionesController::obtenerDatos');
  $routes->get('ver-foto/(:num)',  'Admin\AprobacionesController::verFoto/$1');
  $routes->post('aprobar/(:num)',  'Admin\AprobacionesController::aprobar/$1');
  $routes->post('rechazar/(:num)', 'Admin\AprobacionesController::rechazar/$1');
});

// Panel de Periodos (ADMIN)
$routes->group('admin/periodos', ['filter' => 'permission:admin.periods.manage'], function ($routes) {
  $routes->get('',       'Admin\PeriodosController::index');
  $routes->post('abrir', 'Admin\PeriodosController::abrir');
});

// Configuración de límites de intentos (ADMIN)
$routes->group('admin/limites-intentos', ['filter' => 'permission:admin.attendance_limits.manage'], function ($routes) {
  $routes->get('',  'Admin\LimitesIntentosController::index');
  $routes->post('', 'Admin\LimitesIntentosController::guardar');
});
