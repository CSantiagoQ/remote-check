<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__, 3);
$registroRemoto = in_array('--registro-remoto', $argv, true);
$presencial = in_array('--presencial', $argv, true);
$liveness = in_array('--liveness', $argv, true);
$fotoUsuario = in_array('--foto-usuario', $argv, true);
$sinLiveness = in_array('--sin-liveness', $argv, true);
$usaRekognition = $registroRemoto || $presencial || $liveness || $fotoUsuario || $sinLiveness;
$abrirPeriodo = in_array('--periodos', $argv, true);
$periodoBloqueado = in_array('--periodo-bloqueado', $argv, true);
$periodoReinicio = in_array('--periodo-reinicio', $argv, true);
$limitesIntentos = in_array('--limites-intentos', $argv, true);
$historial = in_array('--historial', $argv, true);
$escenariosPeriodo = count(array_filter([$abrirPeriodo, $periodoBloqueado, $periodoReinicio]));
$periodos = $escenariosPeriodo > 0;
$cspEnforcement = in_array('--csp-enforcement', $argv, true);
$cspReportOnly = in_array('--csp-report-only', $argv, true);
$csp = $cspEnforcement || $cspReportOnly;
if (($cspEnforcement && $cspReportOnly) || ($csp && ($usaRekognition || $periodos || $limitesIntentos))) {
    fwrite(STDERR, "Ejecute cada modo de CSP sin otros escenarios.\n");
    exit(1);
}
if (($periodos && $usaRekognition) || $escenariosPeriodo > 1 || ($limitesIntentos && ($periodos || $usaRekognition))) {
    fwrite(STDERR, "Ejecute cada escenario de periodos o límites de intentos por separado.\n");
    exit(1);
}
if ($historial && ($usaRekognition || $periodos || $limitesIntentos || $csp)) {
    fwrite(STDERR, "Ejecute el escenario del historial por separado.\n");
    exit(1);
}
$usaSimulador = $usaRekognition || $periodoBloqueado || $periodoReinicio;
$user = getenv('E2E_DB_USER');
$port = filter_var(getenv('E2E_DB_PORT') ?: '3306', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
if ($user === false || $user === '' || $port === false) {
    fwrite(STDERR, "Configure E2E_DB_USER y, si aplica, E2E_DB_PASSWORD y E2E_DB_PORT.\n");
    exit(1);
}

$host = '127.0.0.1';
$dbPassword = getenv('E2E_DB_PASSWORD');
$dbPassword = $dbPassword === false ? '' : $dbPassword;
$suffix = bin2hex(random_bytes(8));
$database = 'remote_check_e2e_' . $suffix;
$runtime = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $database;
$playwright = $root . '/node_modules/@playwright/test/cli.js';
$server = null;
$simulador = null;
$created = false;
$hasRuntime = false;
$result = 1;

$platform = [];
foreach (['PATH', 'SystemRoot', 'WINDIR', 'TEMP', 'TMP', 'HOME', 'USERPROFILE', 'LOCALAPPDATA', 'APPDATA', 'XDG_CACHE_HOME'] as $key) {
    if (($value = getenv($key)) !== false) {
        $platform[$key] = $value;
    }
}

try {
    if (!is_file($playwright) || !is_file($root . '/vendor/autoload.php')) {
        throw new RuntimeException('Instale las dependencias del proyecto antes de ejecutar la prueba.');
    }
    if (!mkdir($runtime, 0700)) {
        throw new RuntimeException('No se pudo crear el directorio temporal.');
    }
    $hasRuntime = true;
    foreach (['cache', 'logs', 'session'] as $dir) {
        if (!mkdir($runtime . '/' . $dir, 0700)) {
            throw new RuntimeException('No se pudo preparar el directorio temporal.');
        }
    }

    $db = new mysqli($host, $user, $dbPassword, null, $port);
    $db->query("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $created = true;
    $db->select_db($database);
    $esquemas = ($usaRekognition || $periodos || $csp || $historial)
        ? ['schema-login.sql', 'schema-registro-remoto.sql']
        : ['schema-login.sql'];
    foreach ($esquemas as $esquema) {
        $db->multi_query(file_get_contents(__DIR__ . '/' . $esquema));
        while ($db->more_results()) {
            $db->next_result();
        }
    }

    $fixturePassword = bin2hex(random_bytes(16));
    $insert = $db->prepare('INSERT INTO users (email, password, user_names, role) VALUES (?, ?, ?, ?)');
    $cuentas = [
        'user' => 'USER', 'operador' => 'OPERADOR', 'admin' => 'ADMIN',
        'admin-sesiones' => 'ADMIN', 'operador-sesiones' => 'OPERADOR',
    ];
    foreach ($cuentas as $alias => $role) {
        $hash = password_hash($fixturePassword, PASSWORD_ARGON2ID);
        $insert->execute([$alias . '@login.example.invalid', $hash, 'Prueba ' . $role, $role]);
    }
    if ($registroRemoto) {
        foreach ([
            ['rechazo', 'Prueba rechazo', 'USER'],
            ['propiedad', 'Prueba propiedad', 'USER'],
            ['reenvio', 'Prueba reenvio', 'USER'],
            ['cabeceras', 'Prueba cabeceras', 'USER'],
            ['camara', 'Prueba camara', 'USER'],
            ['admin-secundario', 'Prueba ADMIN secundario', 'ADMIN'],
        ] as [$cuenta, $nombre, $rol]) {
            $insert->execute([$cuenta . '@login.example.invalid', password_hash($fixturePassword, PASSWORD_ARGON2ID), $nombre, $rol]);
        }
    }
    foreach ([
        'presencial' => $presencial,
        'liveness' => $liveness,
        'liveness-fallo' => $liveness,
        'liveness-limite' => $liveness,
        'sin-liveness' => $sinLiveness,
        'periodo-reinicio' => $periodoReinicio,
        'csp-revision' => $csp,
    ] as $cuenta => $habilitada) {
        if ($habilitada) {
            prepararPersonaConFoto($db, $insert, $fixturePassword, $runtime, $cuenta);
        }
    }
    $coleccion = [];
    if ($fotoUsuario) {
        $insert->execute(['foto-registro@login.example.invalid', password_hash($fixturePassword, PASSWORD_ARGON2ID), 'Prueba foto-registro', 'USER']);
        foreach ([
            'foto-cambio' => '33333333-3333-4333-8333-333333333333',
            'foto-verificada' => '33333333-3333-4333-8333-333333333334',
            'foto-intentos' => '33333333-3333-4333-8333-333333333335',
            'foto-borrado' => '77777777-7777-4777-8777-777777777777',
        ] as $cuenta => $faceId) {
            prepararPersonaConFoto($db, $insert, $fixturePassword, $runtime, $cuenta);
            $idCambio = $db->insert_id;
            $db->query("UPDATE users SET face_id = '$faceId' WHERE user_id = $idCambio");
            $coleccion[$faceId] = (string) $idCambio;
        }
    }
    if ($periodoBloqueado) {
        $insert->execute(['enlace-vigente@login.example.invalid', password_hash($fixturePassword, PASSWORD_ARGON2ID), 'Prueba enlace-vigente', 'USER']);
    }
    $insert->close();
    if ($periodos || $csp) {
        $db->query("INSERT INTO cfg_asistencias (id, periodo_activo) VALUES (1, '2020-01')");
        $db->query("INSERT INTO asistencias_periodos_history (numero_periodo, fecha_inicio, fecha_fin, activo) VALUES ('2020-01', '2020-01-01', '2020-01-31 23:59:59', 1)");
    } elseif ($usaRekognition) {
        $db->query("INSERT INTO cfg_asistencias (id, periodo_activo) VALUES (1, '2040-01')");
        $db->query("INSERT INTO asistencias_periodos_history (numero_periodo, fecha_inicio, fecha_fin, activo) VALUES ('2040-01', '2040-01-01', '2040-01-31 23:59:59', 1)");
    } else {
        $db->query('INSERT INTO cfg_asistencias (id) VALUES (1)');
    }
    if ($csp) {
        prepararDatosCsp($db);
    }
    if ($historial) {
        prepararHistorial($db);
    }

    $rekognitionURL = 'http://127.0.0.1:1';
    $rekognitionLog = $runtime . '/rekognition.log';
    $rekognitionTraffic = $runtime . '/rekognition-traffic.log';
    if ($usaSimulador) {
        if (file_put_contents($runtime . '/coleccion.json', json_encode($coleccion, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT)) === false) {
            throw new RuntimeException('No se pudo preparar la colección sintética.');
        }
        $rekognitionAddress = direccionLibre($host);
        $rekognitionURL = 'http://' . $rekognitionAddress;
        $simulador = proc_open(
            [PHP_BINARY, '-d', 'sys_temp_dir=' . $runtime, '-d', 'error_log=' . $rekognitionLog, '-S', $rekognitionAddress, '-t', $runtime, __DIR__ . '/rekognition-router.php'],
            [0 => STDIN, 1 => ['file', $rekognitionLog, 'a'], 2 => ['file', $rekognitionLog, 'a']],
            $pipes,
            $root,
            $platform + ['REKOGNITION_E2E_TRAFFIC' => $rekognitionTraffic],
        );
        if (!is_resource($simulador) || !servidorListo($simulador, $rekognitionURL . '/health', '{"ready":true}')) {
            throw new RuntimeException('No se pudo iniciar el simulador local de Rekognition.');
        }
    }
    $address = direccionLibre($host);
    $baseURL = 'http://' . $address . '/';
    $log = $runtime . '/server.log';
    $server = proc_open(
        [PHP_BINARY, '-d', 'sys_temp_dir=' . $runtime, '-d', 'error_log=' . $log, '-S', $address, '-t', $root . '/public', __DIR__ . '/login-router.php'],
        [0 => STDIN, 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $root,
        $platform + [
            'CI_ENVIRONMENT' => 'production',
            'LOGIN_E2E_WRITABLE' => $runtime,
            'app.baseURL' => $baseURL,
            'app.forceGlobalSecureRequests' => 'false',
            'database.default.hostname' => $host,
            'database.default.port' => (string) $port,
            'database.default.database' => $database,
            'database.default.username' => $user,
            'database.default.password' => $dbPassword,
            'AWS_REGION' => 'us-east-1',
            'AWS_ACCESS_KEY_ID' => 'fixture',
            'AWS_SECRET_ACCESS_KEY' => 'fixture',
            'AWS_LIVENESS_STREAM_ROLE_ARN' => 'arn:aws:iam::000000000000:role/e2e-liveness',
            'AWS_REKOGNITION_COLLECTION' => 'e2e-registro-remoto',
            'AWS_ENDPOINT_URL_REKOGNITION' => $rekognitionURL,
            'AWS_ENDPOINT_URL_STS' => $rekognitionURL,
        ] + ($csp ? ['contentsecuritypolicy.enforceValidatedPages' => $cspEnforcement ? 'true' : 'false'] : []),
    );
    if (!is_resource($server) || !servidorListo($server, $baseURL . 'login', '<h1 class="ui-title">Iniciar sesión</h1>')) {
        throw new RuntimeException('La instancia de pruebas no sirvió el formulario de login.');
    }

    $browserEnv = $platform + ['PLAYWRIGHT_BASE_URL' => $baseURL, 'PLAYWRIGHT_LOGIN_PASSWORD' => $fixturePassword];
    $specs = ($registroRemoto || (!$usaRekognition && !$periodos && !$limitesIntentos && !$historial)) ? ['tests/e2e/login.spec.js'] : [];
    if ($csp) {
        $browserEnv['PLAYWRIGHT_CSP_MODE'] = $cspEnforcement ? 'enforce' : 'report';
        $specs = ['tests/e2e/csp-enforcement.spec.js'];
    }
    if ($limitesIntentos) {
        $browserEnv['PLAYWRIGHT_LIMITES_INTENTOS'] = '1';
        $specs[] = 'tests/e2e/limites-intentos.spec.js';
    }
    if ($historial) {
        $browserEnv['PLAYWRIGHT_HISTORIAL'] = '1';
        $specs[] = 'tests/e2e/historial.spec.js';
    }
    if ($registroRemoto) {
        $browserEnv['PLAYWRIGHT_REGISTRO_REMOTO'] = '1';
        $specs[] = 'tests/e2e/registro-remoto.spec.js';
        $specs[] = 'tests/e2e/security-headers.spec.js';
    }
    if ($presencial) {
        $browserEnv['PLAYWRIGHT_PRESENCIAL'] = '1';
        $specs[] = 'tests/e2e/verificacion-presencial.spec.js';
    }
    if ($liveness) {
        $browserEnv['PLAYWRIGHT_LIVENESS'] = '1';
        $browserEnv['PLAYWRIGHT_E2E_REKOGNITION'] = $rekognitionURL;
        $specs[] = 'tests/e2e/verificacion-liveness.spec.js';
    }
    if ($sinLiveness) {
        $browserEnv['PLAYWRIGHT_SIN_LIVENESS'] = '1';
        $specs[] = 'tests/e2e/verificacion-sin-liveness.spec.js';
    }
    if ($fotoUsuario) {
        $browserEnv['PLAYWRIGHT_FOTO_USUARIO'] = '1';
        $browserEnv['PLAYWRIGHT_E2E_REKOGNITION_TRAFFIC'] = $rekognitionTraffic;
        $specs[] = 'tests/e2e/foto-usuario.spec.js';
    }
    if ($periodos) {
        $browserEnv['PLAYWRIGHT_PERIODOS'] = '1';
        $specs[] = 'tests/e2e/periodos.spec.js';
    }
    if (($browserPath = getenv('PLAYWRIGHT_BROWSERS_PATH')) !== false) {
        $browserEnv['PLAYWRIGHT_BROWSERS_PATH'] = $browserPath;
    }
    $filtro = match (true) {
        $abrirPeriodo => ['--grep', '@abrir-periodo'],
        $periodoBloqueado => ['--grep', '@periodo-bloqueado'],
        $periodoReinicio => ['--grep', '@periodo-reinicio'],
        default => [],
    };
    $browser = proc_open(
        ['node', $playwright, 'test', ...$filtro, ...$specs],
        [0 => STDIN, 1 => STDOUT, 2 => STDERR],
        $pipes,
        $root,
        $browserEnv,
    );
    if (!is_resource($browser)) {
        throw new RuntimeException('No se pudo iniciar Playwright.');
    }
    $result = proc_close($browser);
    if ($usaSimulador) {
        $esperadas = ['DetectFaces'];
        if ($registroRemoto || $fotoUsuario) {
            $esperadas[] = 'IndexFaces';
        }
        if ($fotoUsuario) {
            $esperadas[] = 'DeleteFaces';
        }
        if ($presencial || $liveness || $sinLiveness || $periodoReinicio || $fotoUsuario) {
            $esperadas[] = 'CompareFaces';
        }
        if ($liveness) {
            array_push($esperadas, 'AssumeRole', 'CreateFaceLivenessSession', 'GetFaceLivenessSessionResults');
        }
        $trafico = is_file($rekognitionTraffic) ? file($rekognitionTraffic, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $observadas = array_unique(array_map(static fn (string $op): string => str_replace('RekognitionService.', '', $op), $trafico ?: []));
        fwrite(STDOUT, 'Operaciones observadas en el simulador: ' . (implode(', ', $observadas) ?: 'ninguna') . PHP_EOL);
        if ($result === 0 && array_diff($esperadas, $observadas) !== []) {
            fwrite(STDERR, "El simulador no recibió todas las operaciones del escenario.\n");
            $result = 1;
        }
        if ($result === 0 && ($registroRemoto || $fotoUsuario) && !coleccionCoincide($db, $runtime . '/coleccion.json')) {
            $result = 1;
        }
    }
} catch (mysqli_sql_exception $e) {
    fwrite(STDERR, 'No se pudo preparar la base temporal MariaDB (código ' . $e->getCode() . ").\n");
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
} finally {
    foreach ([$server, $simulador] as $proceso) {
        if (is_resource($proceso)) {
            proc_terminate($proceso);
            proc_close($proceso);
        }
    }
    if ($created) {
        try {
            $db->query("DROP DATABASE `$database`");
        } catch (mysqli_sql_exception) {
            fwrite(STDERR, "No se pudo eliminar la base temporal: $database\n");
            $result = 1;
        }
    }
    if ($hasRuntime) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($runtime, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($runtime);
    }
}

exit($result);

function prepararPersonaConFoto(mysqli $db, mysqli_stmt $insert, string $password, string $runtime, string $cuenta): void
{
    $insert->execute([$cuenta . '@login.example.invalid', password_hash($password, PASSWORD_ARGON2ID), 'Prueba ' . $cuenta, 'USER']);
    $id = $db->insert_id;
    $fotos = $runtime . '/uploads/fotos';
    $imagen = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
    if ((!is_dir($fotos) && !mkdir($fotos, 0700, true)) || file_put_contents($fotos . '/' . $id . '.png', $imagen) !== strlen($imagen)) {
        throw new RuntimeException('No se pudo preparar la foto sintética de referencia.');
    }
}

function coleccionCoincide(mysqli $db, string $archivo): bool
{
    $rostros = json_decode(file_get_contents($archivo), true, flags: JSON_THROW_ON_ERROR);
    $registrados = array_column(
        $db->query('SELECT face_id, user_id FROM users WHERE face_id IS NOT NULL')->fetch_all(MYSQLI_ASSOC),
        'user_id',
        'face_id',
    );
    $sobrantes = array_filter(
        array_diff_key($rostros, $registrados),
        static fn (string $id): bool => !str_starts_with($id, '77777777-'),
        ARRAY_FILTER_USE_KEY,
    );
    $ausentes = array_diff_key($registrados, $rostros);
    fwrite(STDOUT, 'Rostros en la colección: ' . count($rostros) . '. Registrados: ' . count($registrados) . PHP_EOL);
    if ($sobrantes === [] && $ausentes === []) {
        return true;
    }

    fwrite(STDERR, 'La colección no coincide con users.face_id. Sobrantes: ' . count($sobrantes) . '. Ausentes: ' . count($ausentes) . PHP_EOL);
    return false;
}

function prepararDatosCsp(mysqli $db): void
{
    $usuario = (int) $db->query("SELECT user_id FROM users WHERE email = 'user@login.example.invalid'")->fetch_column();
    $admin = (int) $db->query("SELECT user_id FROM users WHERE email = 'admin@login.example.invalid'")->fetch_column();
    $revision = (int) $db->query("SELECT user_id FROM users WHERE email = 'csp-revision@login.example.invalid'")->fetch_column();

    $db->query("INSERT INTO asistencias_history (usuario_id, periodo_numero, exito, contador_fallos)
        VALUES ($usuario, '2019-12', 'F', 1), ($usuario, '2020-01', 'F', 1)");
    $db->query("INSERT INTO tokens_registro (token, id_usuario, id_admin, periodo_numero, fecha_expiracion, estado)
        VALUES (SHA2('csp-revision', 256), $revision, $admin, '2020-01', '2020-01-31 23:59:59', 'aprobado')");
    $token = $db->insert_id;
    $db->query("INSERT INTO aprobaciones_fotos (id_token, id_usuario, id_admin_generador, foto_nombre, estado)
        VALUES ($token, $revision, $admin, '$revision.png', 'aprobada')");
}

function prepararHistorial(mysqli $db): void
{
    $usuario = (int) $db->query("SELECT user_id FROM users WHERE email = 'user@login.example.invalid'")->fetch_column();
    $otraPersona = (int) $db->query("SELECT user_id FROM users WHERE email = 'operador@login.example.invalid'")->fetch_column();
    $intento = $db->prepare('INSERT INTO asistencias_history (usuario_id, periodo_numero, exito, contador_fallos, created_at) VALUES (?, ?, ?, ?, ?)');
    $motivo = $db->prepare('INSERT INTO asistencias_motivos_history (acreditacion_id, motivo) VALUES (?, ?)');
    foreach ([
        [$usuario, '2019-12', 'A', null, '2019-12-31 08:00:00', null],
        [$usuario, '2020-01', 'P', null, '2020-01-02 08:00:00', null],
        [$usuario, '2020-01', 'R', null, '2020-01-03 08:00:00', null],
        [$usuario, '2020-01', 'C', null, '2020-01-04 08:00:00', null],
        [$usuario, '2020-01', 'E', null, '2020-01-05 08:00:00', null],
        [$usuario, '2020-01', 'F', 37, '2020-01-06 08:00:00', 'Luz insuficiente'],
        [$usuario, '2020-01', 'I', 1, '2020-01-07 08:00:00', 'Rostro ausente'],
        [$usuario, '2019-12', 'X', 1, '2019-12-30 08:00:00', 'Captura borrosa'],
        [$otraPersona, '2020-01', 'R', null, '2020-01-03 08:00:00', null],
    ] as [$persona, $periodo, $exito, $contador, $fecha, $texto]) {
        $intento->execute([$persona, $periodo, $exito, $contador, $fecha]);
        if ($texto !== null) {
            $motivo->execute([$db->insert_id, $texto]);
        }
    }
}

function direccionLibre(string $host): string
{
    $socket = stream_socket_server("tcp://$host:0");
    if ($socket === false) {
        throw new RuntimeException('No se pudo reservar un puerto local.');
    }
    $direccion = stream_socket_get_name($socket, false);
    fclose($socket);
    if ($direccion === false) {
        throw new RuntimeException('No se pudo leer el puerto local reservado.');
    }
    return $direccion;
}

function servidorListo($proceso, string $url, string $respuesta): bool
{
    $contexto = stream_context_create(['http' => ['timeout' => 1, 'follow_location' => 0]]);
    for ($intento = 0; $intento < 40 && proc_get_status($proceso)['running']; $intento++) {
        $cuerpo = @file_get_contents($url, false, $contexto);
        if ($cuerpo !== false && str_contains($cuerpo, $respuesta)) {
            return true;
        }
        usleep(100000);
    }
    return false;
}
