<?php

declare(strict_types=1);

// Simulación HTTP de Rekognition (JSON) y STS (Query/XML). No identifica rostros ni persiste imágenes.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(404);
    return;
}

const SESIONES_LIVENESS = [
    'normal' => '22222222-2222-4222-8222-222222222222',
    'confianza-baja' => '44444444-4444-4444-8444-444444444444',
    'sin-coincidencia' => '55555555-5555-4555-8555-555555555555',
];

$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];
if ($method === 'GET' && $path === '/health') {
    header('Content-Type: application/json');
    echo '{"ready":true}';
    return;
}

// Configura una sola creación de sesión sin interceptar ninguna ruta de CodeIgniter.
$fixture = sys_get_temp_dir() . '/liveness-mode';
if ($method === 'PUT' && preg_match('#^/fixture/liveness/(confianza-baja|sin-coincidencia)$#D', $path, $match)) {
    http_response_code(file_put_contents($fixture, $match[1], LOCK_EX) !== false ? 204 : 500);
    return;
}

$operation = $_SERVER['HTTP_X_AMZ_TARGET'] ?? '';
$body = file_get_contents('php://input');
if ($method === 'POST' && $path === '/' && $operation === '') {
    parse_str($body, $query);
    if (($query['Action'] ?? null) === 'AssumeRole' && ($query['Version'] ?? null) === '2011-06-15'
        && ($query['RoleArn'] ?? null) === 'arn:aws:iam::000000000000:role/e2e-liveness'
    ) {
        header('Content-Type: text/xml');
        if (!registrarOperacion('AssumeRole')) {
            http_response_code(500);
            return;
        }
        $expiracion = gmdate('Y-m-d\TH:i:s\Z', time() + 900);
        echo <<<XML
<AssumeRoleResponse xmlns="https://sts.amazonaws.com/doc/2011-06-15/">
  <AssumeRoleResult><Credentials>
    <AccessKeyId>FIXTUREACCESSKEY0000</AccessKeyId>
    <SecretAccessKey>fixture-secret-not-an-aws-credential</SecretAccessKey>
    <SessionToken>fixture-session-token</SessionToken>
    <Expiration>$expiracion</Expiration>
  </Credentials></AssumeRoleResult>
</AssumeRoleResponse>
XML;
        return;
    }
}

header('Content-Type: application/x-amz-json-1.1');
$input = json_decode($body, true);
$imagenes = match ($operation) {
    'RekognitionService.DetectFaces', 'RekognitionService.IndexFaces' => ['Image'],
    'RekognitionService.CompareFaces' => ['SourceImage', 'TargetImage'],
    default => [],
};
if ($method !== 'POST' || $_SERVER['REQUEST_URI'] !== '/' || !is_array($input)) {
    http_response_code(400);
    echo '{"__type":"InvalidParameterException","message":"Se esperaba una solicitud JSON POST"}';
    return;
}
foreach ($imagenes as $imagen) {
    if (imagenValida($input[$imagen]['Bytes'] ?? null)) {
        continue;
    }
    http_response_code(400);
    echo '{"__type":"InvalidParameterException","message":"Se esperaba una imagen en la solicitud JSON"}';
    return;
}

// Un error HTTP 500 repetible permite comprobar también que el SDK no lo reintenta.
$ladoError = match ($operation) {
    'RekognitionService.DetectFaces' => 82,
    'RekognitionService.CompareFaces' => 83,
    'RekognitionService.IndexFaces' => 84,
    default => null,
};
$captura = $operation === 'RekognitionService.CompareFaces' ? 'TargetImage' : 'Image';
if ($ladoError !== null && ladoCuadrado($input[$captura]['Bytes']) === $ladoError) {
    registrarOperacion($operation . '.error');
    http_response_code(500);
    echo '{"__type":"InternalServerError","message":"Error de servicio simulado"}';
    return;
}

$response = match ($operation) {
    'RekognitionService.DetectFaces' => ['FaceDetails' => [[
        'Quality' => ['Brightness' => 95.0, 'Sharpness' => 95.0],
        'Confidence' => 99.0,
        'AgeRange' => ['Low' => 25, 'High' => 45],
        'Gender' => ['Value' => 'Female'],
        'Smile' => ['Value' => false],
        'Eyeglasses' => ['Value' => false],
        'Sunglasses' => ['Value' => false],
        'EyesOpen' => ['Value' => true],
        'Pose' => ['Roll' => 0.0, 'Yaw' => 0.0, 'Pitch' => 0.0],
        'Landmarks' => [
            ['Type' => 'eyeLeft', 'X' => 0.3, 'Y' => 0.4],
            ['Type' => 'eyeRight', 'X' => 0.7, 'Y' => 0.4],
            ['Type' => 'nose', 'X' => 0.5, 'Y' => 0.5],
            ['Type' => 'mouthLeft', 'X' => 0.4, 'Y' => 0.7],
            ['Type' => 'mouthRight', 'X' => 0.6, 'Y' => 0.7],
        ],
    ]]],
    'RekognitionService.IndexFaces' => ($input['CollectionId'] ?? '') === 'e2e-registro-remoto'
        ? ['FaceRecords' => [['Face' => ['FaceId' => '11111111-1111-4111-8111-111111111111']]]]
        : null,
    'RekognitionService.DeleteFaces' => ($input['CollectionId'] ?? '') === 'e2e-registro-remoto'
        && ($input['FaceIds'] ?? []) === ['33333333-3333-4333-8333-333333333333']
        ? ['DeletedFaces' => $input['FaceIds']]
        : null,
    'RekognitionService.CompareFaces' => compararFotos($input['TargetImage']['Bytes']),
    'RekognitionService.CreateFaceLivenessSession' => ['SessionId' => siguienteSesion($fixture)],
    'RekognitionService.GetFaceLivenessSessionResults' => resultadosLiveness($input['SessionId'] ?? ''),
    default => null,
};
if ($response === null) {
    http_response_code(501);
    echo '{"__type":"NotImplementedException","message":"Operación no contemplada en el escenario"}';
    return;
}

if (!registrarOperacion($operation)) {
    http_response_code(500);
    echo '{"__type":"InternalServerError","message":"No se pudo registrar la operación del simulador"}';
    return;
}
echo json_encode($response, JSON_THROW_ON_ERROR);

function registrarOperacion(string $operacion): bool
{
    $trafico = getenv('REKOGNITION_E2E_TRAFFIC');
    return $trafico !== false && file_put_contents($trafico, $operacion . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
}

function siguienteSesion(string $fixture): string
{
    if (!is_file($fixture)) {
        return SESIONES_LIVENESS['normal'];
    }
    $modo = file_get_contents($fixture);
    if (!unlink($fixture)) {
        throw new RuntimeException('No se pudo consumir el modo sintético de prueba de vida.');
    }
    return SESIONES_LIVENESS[$modo];
}

function resultadosLiveness(string $sesion): ?array
{
    if (!in_array($sesion, SESIONES_LIVENESS, true)) {
        return null;
    }
    return [
        'SessionId' => $sesion,
        'Status' => 'SUCCEEDED',
        'Confidence' => $sesion === SESIONES_LIVENESS['confianza-baja'] ? 79.0 : 99.0,
        'ReferenceImage' => ['Bytes' => imagenLiveness($sesion === SESIONES_LIVENESS['sin-coincidencia'] ? 91 : 92)],
    ];
}

function compararFotos(string $captura): array
{
    // El lado de 91 px identifica la captura sintética sin coincidencia tras convertirla a PNG.
    return ['FaceMatches' => ladoCuadrado($captura) === 91 ? [] : [['Similarity' => 98.0]]];
}

function ladoCuadrado(string $captura): ?int
{
    $dimensiones = @getimagesizefromstring(base64_decode($captura, true));
    return $dimensiones !== false && $dimensiones[0] === $dimensiones[1] ? $dimensiones[0] : null;
}

function imagenLiveness(int $lado): string
{
    $imagen = imagecreatetruecolor($lado, $lado);
    if ($imagen === false) {
        throw new RuntimeException('No se pudo crear la imagen sintética de la prueba de vida.');
    }
    ob_start();
    if (!imagejpeg($imagen)) {
        ob_end_clean();
        throw new RuntimeException('No se pudo codificar la imagen sintética de la prueba de vida.');
    }
    return base64_encode(ob_get_clean());
}

function imagenValida(mixed $bytes): bool
{
    $imagen = is_string($bytes) && $bytes !== '' ? base64_decode($bytes, true) : false;
    // Los PNG de prueba con eXIf deben llegar recodificados al transporte (también al indexar).
    return $imagen !== false
        && !str_contains($imagen, "\x00\x00\x00\x1AeXIfII\x2A\x00");
}
