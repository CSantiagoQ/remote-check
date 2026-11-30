<?php

namespace App\Libraries;

use Aws\Exception\AwsException;

/**
 * Valida atributos de calidad de un rostro detectado por AWS Rekognition.
 */
class ValidacionRostro
{
    /**
     * Detecta el rostro con Rekognition y valida sus atributos de calidad.
     *
     * @return array{success: bool, message: string, reason?: string, faceDetail?: array, quality?: array}
     */
    //
    // TODOS los registros faciales se manejan con un Brillo Minimo de 80%, mientras que las verificaciones se permiten con 60% de brillo minimo.
    //
    public static function detectarYValidar(
        $rekognition,
        #[\SensitiveParameter] string $imagenBytes,
        int $brilloMinimoRequerido = 80,
        string $contextoLog = 'captura'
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

        $faceDetail = $detectResult['FaceDetails'][0];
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

    /**
     * Evalúa brillo, lentes, oclusión, confianza y pose.
     *
     * @param array $faceDetail     FaceDetail devuelto por Rekognition
     * @param int   $brilloMinimoRequerido  Brillo mínimo aceptable de 80% para procesos de Registro Remoto y Presencial. 60% Para Verificaciones Locales y Remotas
     * @return array ['valido' => bool, 'mensaje' => string]
     */
    public static function validarAtributosRostro(array $faceDetail, int $brilloMinimoRequerido = 80): array
    {
        // --- Atributos faciales ---
        $quality = $faceDetail['Quality'] ?? [];
        //
        // --- Brillo proveniente del servicio de AWS Rekognition ---
        //
        $brillo = $quality['Brightness'] ?? null;
        if ($brillo === null) {
            return ['valido' => false, 'mensaje' => 'No se pudo evaluar la iluminación de la imagen.'];
        }
        if ($brillo < $brilloMinimoRequerido) {
            return ['valido' => false, 'mensaje' => "FOTO NO APTA: Falta iluminación " . round($brillo) . '/' . ($brilloMinimoRequerido) . ' %'];
        }

        // --- Lentes ---
        if (isset($faceDetail['Eyeglasses']['Value']) && $faceDetail['Eyeglasses']['Value'] === true) {
            return ['valido' => false, 'mensaje' => 'Por favor, retírese los lentes de graduación.'];
        }
        if (isset($faceDetail['Sunglasses']['Value']) && $faceDetail['Sunglasses']['Value'] === true) {
            return ['valido' => false, 'mensaje' => 'Por favor, retírese las gafas de sol.'];
        }

        // --- Ojos abiertos ---
        if (isset($faceDetail['EyesOpen']['Value']) && $faceDetail['EyesOpen']['Value'] === false) {
            return ['valido' => false, 'mensaje' => 'Mantenga los ojos abiertos durante la captura.'];
        }

        // --- Oclusión de partes del rostro ---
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

        // --- Confianza ---
        if (($faceDetail['Confidence'] ?? 0) < 80) {
            return ['valido' => false, 'mensaje' => 'Baja confianza en la detección del rostro. Intente con mejor Iluminación en su Rostro.'];
        }

        // --- Pose ---
        $pose = $faceDetail['Pose'] ?? [];
        if (abs($pose['Yaw'] ?? 0) > 15 || abs($pose['Pitch'] ?? 0) > 15 || abs($pose['Roll'] ?? 0) > 15) {
            return ['valido' => false, 'mensaje' => 'Mire directamente a la cámara, sin inclinar la cabeza.'];
        }

        return ['valido' => true, 'mensaje' => 'OK'];
    }
}
