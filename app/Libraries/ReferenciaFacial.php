<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\CtrlAcreditacionesModel;
use App\Models\UsuarioModel;
use Aws\Exception\AwsException;
use Aws\Rekognition\RekognitionClient;
use RuntimeException;
use Throwable;

final class ReferenciaFacial
{
    private const MAX_ROSTROS_POR_BORRADO = 1000;

    public function __construct(
        private readonly RekognitionClient $rekognition,
        private readonly ?string $collectionId,
    ) {
    }

    public function guardar(
        object $persona,
        #[\SensitiveParameter] string $imagenBytes,
        string $periodo,
        string $resultado,
        ?int $operarioId = null,
        ?callable $alGuardar = null,
    ): array {
        $userId = (int) $persona->user_id;

        try {
            $rostroNuevo = $this->indexar($imagenBytes, $userId);
        } catch (AwsException $e) {
            log_message('error', 'Error AWS indexFaces: ' . $e->getAwsErrorMessage());
            return self::fallo('aws', RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE);
        }
        if ($rostroNuevo === null) {
            return self::fallo('sin_rostro', 'No se pudo indexar el rostro en el servicio de verificación. Intente de nuevo.');
        }

        $guardado = $this->guardarConRostro($persona, $rostroNuevo, $imagenBytes, $periodo, $resultado, $operarioId, $alGuardar);

        $rostroSobrante = $guardado['success'] ? (string) ($persona->face_id ?? '') : $rostroNuevo;
        if ($rostroSobrante !== '') {
            $this->descartar($rostroSobrante, $userId);
        }

        return $guardado;
    }

    public function listar(): array
    {
        $rostros = [];
        foreach ($this->rekognition->getPaginator('ListFaces', ['CollectionId' => $this->collectionId]) as $pagina) {
            foreach ($pagina['Faces'] ?? [] as $rostro) {
                $rostros[$rostro['FaceId']] = (string) ($rostro['ExternalImageId'] ?? '');
            }
        }

        return $rostros;
    }

    public function eliminar(array $faceIds): array
    {
        $pendientes = [];
        foreach (array_chunk($faceIds, self::MAX_ROSTROS_POR_BORRADO) as $grupo) {
            try {
                $resultado = $this->rekognition->deleteFaces([
                    'CollectionId' => $this->collectionId,
                    'FaceIds'      => $grupo,
                ]);
            } catch (AwsException $e) {
                log_message('error', 'Error AWS deleteFaces: ' . $e->getAwsErrorMessage());
                array_push($pendientes, ...$grupo);
                continue;
            }
            foreach ($resultado['UnsuccessfulFaceDeletions'] ?? [] as $fallo) {
                if (($fallo['Reasons'] ?? []) !== ['FACE_NOT_FOUND']) {
                    $pendientes[] = $fallo['FaceId'];
                }
            }
        }

        return $pendientes;
    }

    private function indexar(#[\SensitiveParameter] string $imagenBytes, int $userId): ?string
    {
        $resultado = $this->rekognition->indexFaces([
            'CollectionId'        => $this->collectionId,
            'DetectionAttributes' => ['ALL'],
            'ExternalImageId'     => (string) $userId,
            'Image'               => ['Bytes' => $imagenBytes],
            'MaxFaces'            => 1,
        ]);

        return $resultado['FaceRecords'][0]['Face']['FaceId'] ?? null;
    }

    private function guardarConRostro(
        object $persona,
        string $faceId,
        #[\SensitiveParameter] string $imagenBytes,
        string $periodo,
        string $resultado,
        ?int $operarioId,
        ?callable $alGuardar,
    ): array {
        $fotoNombre = GeneradorPDF::generarNombreFotoAntecedente();
        $rutaAntecedente = RutasArchivos::rutaAntecedente($periodo, $fotoNombre);
        if ($rutaAntecedente === null || !RutasArchivos::guardarNuevo($rutaAntecedente, $imagenBytes)) {
            log_message('error', 'No se pudo guardar la imagen privada de antecedentes.');
            return self::fallo('archivo', 'Error al archivar la imagen de verificación.');
        }

        $pdfNombre = GeneradorPDF::generarNombreComprobante();
        $rutaPdf = RutasArchivos::rutaComprobante($periodo, $pdfNombre);
        try {
            $pdfGenerado = $this->generarPdf($persona, $faceId, $periodo, $rutaAntecedente, $rutaPdf);
            $intentoId = $this->confirmar($persona, $faceId, $imagenBytes, $periodo, [
                'usuario_id'      => (int) $persona->user_id,
                'operario_id'     => $operarioId,
                'periodo_numero'  => $periodo,
                'exito'           => $resultado,
                'contador_fallos' => null,
                'foto_nombre'     => $fotoNombre,
                'face_id'         => $faceId,
                'pdf_nombre'      => $pdfGenerado ? $pdfNombre : null,
            ], $alGuardar);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo guardar la referencia facial de ' . $persona->user_id . ': ' . $e->getMessage());
            foreach ([$rutaAntecedente, $rutaPdf] as $ruta) {
                if (is_file($ruta) && !@unlink($ruta)) {
                    log_message('error', 'No se pudo retirar un archivo privado de un guardado fallido: ' . basename($ruta));
                }
            }
            return self::fallo('guardado', 'No se pudieron guardar los cambios. Intente de nuevo.');
        }

        return [
            'success'      => true,
            'face_id'      => $faceId,
            'intento_id'   => $intentoId,
            'pdf_generado' => $pdfGenerado,
        ];
    }

    private function generarPdf(object $persona, string $faceId, string $periodo, string $rutaFoto, string $rutaPdf): bool
    {
        $generado = GeneradorPDF::generarComprobantePDF([
            'ruta_foto'       => $rutaFoto,
            'nombre_completo' => trim($persona->user_names . ' ' . $persona->first_last_name . ' ' . $persona->second_last_name),
            'curp'            => $persona->curp ?? 'N/A',
            'rfc'             => $persona->rfc ?? 'N/A',
            'face_id'         => $faceId,
            'periodo'         => $periodo,
            'fecha_hora'      => date('d/m/Y H:i:s'),
            'ruta_pdf'        => $rutaPdf,
        ]);
        if (!$generado) {
            log_message('error', 'No se pudo generar el PDF de la referencia facial de ' . $persona->user_id);
        }

        return $generado;
    }

    private function confirmar(
        object $persona,
        string $faceId,
        #[\SensitiveParameter] string $imagenBytes,
        string $periodo,
        array $intento,
        ?callable $alGuardar,
    ): int {
        $rutaPerfil = RutasArchivos::rutaFotoPerfil((int) $persona->user_id);
        $fotoAnterior = is_file($rutaPerfil) ? @file_get_contents($rutaPerfil) : null;
        if ($fotoAnterior === false) {
            throw new RuntimeException('no se pudo leer la foto de perfil actual.');
        }

        $db = \Config\Database::connect();
        if (!$db->transBegin()) {
            throw new RuntimeException('no se pudo iniciar la transacción.');
        }
        $fotoReemplazada = false;
        try {
            $intentoId = (int) (new CtrlAcreditacionesModel())->insert($intento, true);
            if ($intentoId < 1) {
                throw new RuntimeException('no se registró el historial.');
            }
            if (!(new UsuarioModel())->registrarReferencia($persona, $faceId, $periodo, $intentoId)) {
                throw new RuntimeException('la persona cambió durante el proceso.');
            }
            if ($alGuardar !== null && !$alGuardar()) {
                throw new RuntimeException('la solicitud cambió durante el proceso.');
            }
            if (!$db->transStatus()) {
                throw new RuntimeException('falló una consulta de la transacción.');
            }
            $fotoReemplazada = RutasArchivos::reemplazar($rutaPerfil, $imagenBytes);
            if (!$fotoReemplazada) {
                throw new RuntimeException('no se pudo actualizar la foto de perfil.');
            }
            if (!$db->transCommit()) {
                throw new RuntimeException('no se pudo confirmar la transacción.');
            }

            return $intentoId;
        } catch (Throwable $e) {
            $db->transRollback();
            $db->resetTransStatus();
            if ($fotoReemplazada) {
                $restaurada = $fotoAnterior === null ? @unlink($rutaPerfil) : RutasArchivos::reemplazar($rutaPerfil, $fotoAnterior);
                if (!$restaurada) {
                    log_message('error', 'No se pudo restaurar la foto de perfil de ' . $persona->user_id);
                }
            }
            throw $e;
        }
    }

    private function descartar(string $faceId, int $userId): void
    {
        try {
            if ((new UsuarioModel())->rostroEnUso($faceId)) {
                return;
            }
            $pendientes = $this->eliminar([$faceId]);
        } catch (Throwable $e) {
            log_message('error', 'Error al descartar un rostro: ' . $e->getMessage());
            $pendientes = [$faceId];
        }
        if ($pendientes !== []) {
            log_message('error', "Rostro pendiente de borrado en Rekognition (face_id: {$faceId}, usuario: {$userId}). Ejecute php spark rekognition:limpiar-rostros.");
        }
    }

    private static function fallo(string $razon, string $mensaje): array
    {
        return ['success' => false, 'razon' => $razon, 'message' => $mensaje];
    }
}
