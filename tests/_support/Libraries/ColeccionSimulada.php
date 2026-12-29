<?php

declare(strict_types=1);

namespace Tests\Support\Libraries;

use Aws\CommandInterface;
use Aws\Exception\AwsException;
use Aws\Rekognition\RekognitionClient;
use Aws\Result;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;

final class ColeccionSimulada
{
    public array $rostros = [];
    public array $fallos = [];
    public array $rechazos = [];
    public array $comandos = [];
    public array $detectados = [];
    private int $indexados = 0;

    public function cliente(): RekognitionClient
    {
        return new RekognitionClient([
            'version'     => 'latest',
            'region'      => 'us-east-1',
            'retries'     => 0,
            'credentials' => ['key' => 'fixture-key', 'secret' => 'fixture-secret'],
            'handler'     => $this->responder(...),
        ]);
    }

    public static function rostro(float $lado = 0.5, bool $lentes = false): array
    {
        return [
            'BoundingBox' => ['Width' => $lado, 'Height' => $lado, 'Left' => 0.1, 'Top' => 0.1],
            'Quality'     => ['Brightness' => 95.0],
            'Confidence'  => 99.0,
            'Eyeglasses'  => ['Value' => $lentes],
            'Landmarks'   => [['Type' => 'eyeLeft'], ['Type' => 'nose'], ['Type' => 'mouthLeft']],
        ];
    }

    private function responder(CommandInterface $comando): PromiseInterface
    {
        $operacion = $comando->getName();
        $this->comandos[] = $comando;
        if (in_array($operacion, $this->fallos, true)) {
            return Create::rejectionFor(new AwsException('Fallo simulado', $comando, ['message' => 'Fallo simulado']));
        }

        return Create::promiseFor(new Result(match ($operacion) {
            'DetectFaces' => ['FaceDetails' => $this->detectados ?: [self::rostro()]],
            'IndexFaces'  => $this->indexar($comando['ExternalImageId']),
            'DeleteFaces' => $this->borrar($comando['FaceIds']),
            'ListFaces'   => $this->listar($comando['NextToken'] ?? null),
        }));
    }

    private function indexar(string $persona): array
    {
        $id = 'nuevo-' . ++$this->indexados;
        $this->rostros[$id] = $persona;

        return ['FaceRecords' => [['Face' => ['FaceId' => $id]]]];
    }

    private function borrar(array $ids): array
    {
        $fallidos = [];
        foreach ($ids as $id) {
            $razon = $this->rechazos[$id] ?? (isset($this->rostros[$id]) ? null : 'FACE_NOT_FOUND');
            if ($razon !== null) {
                $fallidos[] = ['FaceId' => $id, 'Reasons' => [$razon]];
                continue;
            }
            unset($this->rostros[$id]);
        }

        return ['UnsuccessfulFaceDeletions' => $fallidos];
    }

    private function listar(?string $pagina): array
    {
        $inicio = (int) $pagina;
        $faces = [];
        foreach (array_slice($this->rostros, $inicio, 2, true) as $id => $persona) {
            $faces[] = ['FaceId' => $id, 'ExternalImageId' => $persona];
        }

        return ['Faces' => $faces] + ($inicio + 2 < count($this->rostros) ? ['NextToken' => (string) ($inicio + 2)] : []);
    }
}
