<?php

namespace App\Libraries;

use Aws\Exception\AwsException;

class ValidacionRostro
{
    /**
     * Detecta el rostro con Rekognition y valida sus atributos de calidad.
     *
     * @return array{success: bool, message: string, reason?: string, faceDetail?: array, quality?: array}
     */
    public static function detectarYValidar(
        $rekognition,
        #[\SensitiveParameter] string $imagenBytes,
        int $brilloMinimoRequerido = 80,
        string $contextoLog = 'captura',
        bool $requiereUnaPersona = true
    ): array {
        try {
            $detectResult = $rekognition->detectFaces([
                'Image'      => ['Bytes' => $imagenBytes],
                'Attributes' => ['ALL']
            ]);
        } catch (AwsException $e) {
            log_message('error', 'Error AWS detectFaces (' . $contextoLog . '): ' . $e->getAwsErrorMessage());
            return [
                'success' => false,
                'reason'  => 'aws',
                'message' => RekognitionFactory::MENSAJE_SERVICIO_NO_DISPONIBLE,
            ];
        }

        if (empty($detectResult['FaceDetails'])) {
            return [
                'success' => false,
                'reason'  => 'no_face',
                'message' => 'No se detectó ningún rostro en la imagen.',
            ];
        }

        if ($requiereUnaPersona && count($detectResult['FaceDetails']) > 1) {
            return [
                'success' => false,
                'reason'  => 'validation',
                'message' => 'Se detectó más de un rostro en la imagen. Tome la foto con una sola persona y sin rostros en el fondo.',
            ];
        }

        $faceDetail = self::rostroPrincipal($detectResult['FaceDetails']);
        $validacion = self::validarAtributosRostro($faceDetail, $brilloMinimoRequerido);
        if (!$validacion['valido']) {
            return [
                'success' => false,
                'reason'  => 'validation',
                'message' => $validacion['mensaje'],
                'faceDetail' => $faceDetail,
                'quality' => $faceDetail['Quality'] ?? [],
            ];
        }

        return [
            'success' => true,
            'message' => 'OK',
            'faceDetail' => $faceDetail,
            'quality' => $faceDetail['Quality'] ?? [],
        ];
    }

    public static function similitudRostroPrincipal(array|\ArrayAccess $comparacion): float
    {
        $rostros = array_map(
            static fn (array $match): array => ($match['Face'] ?? []) + ['Similarity' => $match['Similarity'] ?? 0],
            $comparacion['FaceMatches'] ?? [],
        );

        return (float) (self::rostroPrincipal([...$rostros, ...$comparacion['UnmatchedFaces'] ?? []])['Similarity'] ?? 0);
    }

    private static function rostroPrincipal(array $rostros): ?array
    {
        $area = static fn (array $rostro): float => ($rostro['BoundingBox']['Width'] ?? 0) * ($rostro['BoundingBox']['Height'] ?? 0);
        usort($rostros, static fn (array $a, array $b): int => $area($b) <=> $area($a));

        return $rostros[0] ?? null;
    }

    public static function validarAtributosRostro(array $faceDetail, int $brilloMinimoRequerido = 80): array
    {
        $quality = $faceDetail['Quality'] ?? [];
        $brillo = $quality['Brightness'] ?? null;
        if ($brillo === null) {
            return ['valido' => false, 'mensaje' => 'No se pudo evaluar la iluminación de la imagen.'];
        }
        if ($brillo < $brilloMinimoRequerido) {
            return ['valido' => false, 'mensaje' => "FOTO NO APTA: Falta iluminación " . round($brillo) . '/' . ($brilloMinimoRequerido) . ' %'];
        }

        if (isset($faceDetail['Eyeglasses']['Value']) && $faceDetail['Eyeglasses']['Value'] === true) {
            return ['valido' => false, 'mensaje' => 'Por favor, retírese los lentes de graduación.'];
        }
        if (isset($faceDetail['Sunglasses']['Value']) && $faceDetail['Sunglasses']['Value'] === true) {
            return ['valido' => false, 'mensaje' => 'Por favor, retírese las gafas de sol.'];
        }

        if (isset($faceDetail['EyesOpen']['Value']) && $faceDetail['EyesOpen']['Value'] === false) {
            return ['valido' => false, 'mensaje' => 'Mantenga los ojos abiertos durante la captura.'];
        }

        $landmarks = $faceDetail['Landmarks'] ?? [];
        $tieneOjos = $tieneNariz = $tieneBoca = false;
        foreach ($landmarks as $lm) {
            if (strpos($lm['Type'], 'eye') !== false) $tieneOjos = true;
            elseif (strpos($lm['Type'], 'nose') !== false) $tieneNariz = true;
            elseif (strpos($lm['Type'], 'mouth') !== false) $tieneBoca = true;
        }
        $partesFaltantes = [];
        if (!$tieneOjos) $partesFaltantes[] = 'ojos';
        if (!$tieneNariz) $partesFaltantes[] = 'nariz';
        if (!$tieneBoca) $partesFaltantes[] = 'boca';
        if (!empty($partesFaltantes)) {
            return ['valido' => false, 'mensaje' => 'El rostro está parcialmente cubierto. No se detecta: ' . implode(', ', $partesFaltantes) . '.'];
        }

        if (($faceDetail['Confidence'] ?? 0) < 80) {
            return ['valido' => false, 'mensaje' => 'Baja confianza en la detección del rostro. Intente con mejor Iluminación en su Rostro.'];
        }

        $pose = $faceDetail['Pose'] ?? [];
        if (abs($pose['Yaw'] ?? 0) > 15 || abs($pose['Pitch'] ?? 0) > 15 || abs($pose['Roll'] ?? 0) > 15) {
            return ['valido' => false, 'mensaje' => 'Mire directamente a la cámara, sin inclinar la cabeza.'];
        }

        return ['valido' => true, 'mensaje' => 'OK'];
    }
}
