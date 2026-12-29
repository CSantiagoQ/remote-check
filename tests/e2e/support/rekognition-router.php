<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(404);
    return;
}

const SESIONES_LIVENESS = [
    'normal' => '22222222-2222-4222-8222-222222222222',
    'confianza-baja' => '44444444-4444-4444-8444-444444444444',
    'sin-coincidencia' => '55555555-5555-4555-8555-555555555555',
];
const LADO_COINCIDE_EL_FONDO = 85;
const LADO_COINCIDE_EL_CERCANO = 86;
const COLECCION = 'e2e-registro-remoto';

$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];
if ($method === 'GET' && $path === '/health') {
    header('Content-Type: application/json');
    echo '{"ready":true}';
    return;
}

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
    'RekognitionService.DetectFaces' => ['FaceDetails' => array_map(static fn (float $lado): array => [
        'BoundingBox' => cuadro($lado),
        'Quality' => ['Brightness' => 95.0, 'Sharpness' => 95.0],
        'Confidence' => 99.0,
        'AgeRange' => ['Low' => 25, 'High' => 45],
        'Gender' => ['Value' => 'Female'],
        'Smile' => ['Value' => false],
        'Eyeglasses' => ['Value' => $lado < 0.2],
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
    ], tamanosRostros($input['Image']['Bytes']))],
    'RekognitionService.IndexFaces' => ($input['CollectionId'] ?? '') === COLECCION ? indexarRostros($input) : null,
    'RekognitionService.DeleteFaces' => ($input['CollectionId'] ?? '') === COLECCION ? borrarRostros($input['FaceIds']) : null,
    'RekognitionService.CompareFaces' => compararFotos($input['TargetImage']['Bytes'], (float) ($input['SimilarityThreshold'] ?? 80)),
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

function compararFotos(string $captura, float $umbral): array
{
    $lado = ladoCuadrado($captura);
    $resultado = ['FaceMatches' => [], 'UnmatchedFaces' => []];
    foreach (tamanosRostros($captura) as $tamano) {
        $coincide = match ($lado) {
            91 => false,
            LADO_COINCIDE_EL_FONDO => $tamano < 0.2,
            LADO_COINCIDE_EL_CERCANO => $tamano > 0.2,
            default => true,
        };
        $similitud = $coincide ? 98.0 : 5.0;
        $rostro = ['BoundingBox' => cuadro($tamano)];
        if ($similitud >= $umbral) {
            $resultado['FaceMatches'][] = ['Similarity' => $similitud, 'Face' => $rostro];
        } else {
            $resultado['UnmatchedFaces'][] = $rostro;
        }
    }
    usort($resultado['FaceMatches'], static fn (array $a, array $b): int => $b['Similarity'] <=> $a['Similarity']);
    return $resultado;
}

function tamanosRostros(string $captura): array
{
    return in_array(ladoCuadrado($captura), [LADO_COINCIDE_EL_FONDO, LADO_COINCIDE_EL_CERCANO], true) ? [0.1, 0.5] : [0.5];
}

function cuadro(float $lado): array
{
    return ['Width' => $lado, 'Height' => $lado, 'Left' => 0.1, 'Top' => 0.1];
}

function indexarRostros(array $input): array
{
    $rostros = leerColeccion();
    $registros = [];
    foreach (array_slice(tamanosRostros($input['Image']['Bytes']), 0, $input['MaxFaces'] ?? null) as $tamano) {
        $id = sprintf('11111111-1111-4111-8111-%s', bin2hex(random_bytes(6)));
        $rostros[$id] = $input['ExternalImageId'];
        $registros[] = ['Face' => ['FaceId' => $id, 'BoundingBox' => cuadro($tamano)]];
    }
    guardarColeccion($rostros);
    return ['FaceRecords' => $registros];
}

function borrarRostros(array $ids): array
{
    $rostros = leerColeccion();
    $resultado = ['DeletedFaces' => [], 'UnsuccessfulFaceDeletions' => []];
    foreach ($ids as $id) {
        $razon = match (true) {
            !isset($rostros[$id]) => 'FACE_NOT_FOUND',
            str_starts_with($id, '77777777-') => 'ASSOCIATED_TO_AN_EXISTING_USER',
            default => null,
        };
        if ($razon !== null) {
            $resultado['UnsuccessfulFaceDeletions'][] = ['FaceId' => $id, 'Reasons' => [$razon]];
            continue;
        }
        unset($rostros[$id]);
        $resultado['DeletedFaces'][] = $id;
    }
    guardarColeccion($rostros);
    return $resultado;
}

function leerColeccion(): array
{
    return json_decode(file_get_contents(sys_get_temp_dir() . '/coleccion.json'), true, flags: JSON_THROW_ON_ERROR);
}

function guardarColeccion(array $rostros): void
{
    if (file_put_contents(sys_get_temp_dir() . '/coleccion.json', json_encode($rostros, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT), LOCK_EX) === false) {
        throw new RuntimeException('No se pudo guardar la colección sintética.');
    }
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
    return $imagen !== false
        && !str_contains($imagen, "\x00\x00\x00\x1AeXIfII\x2A\x00");
}
