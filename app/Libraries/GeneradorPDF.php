<?php

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

class GeneradorPDF
{
    public static function generarNombreFotoAntecedente(): string
    {
        // Conservar la longitud mínima del nombre legado sin codificar el ID ni la fecha.
        $alfabeto = '0123456789abcdefghijklmnopqrstuvwxyz';
        $nombre = '';
        for ($i = 0; $i < 11; ++$i) {
            $nombre .= $alfabeto[random_int(0, 35)];
        }

        return $nombre . '.png';
    }

    public static function generarNombreComprobante(): string
    {
        return bin2hex(random_bytes(10)) . '.pdf';
    }

    /**
     * Genera un PDF de comprobante de verificación.
     *
     * @param array $datos con:
     *   'ruta_foto', 'nombre_completo', 'curp', 'rfc',
     *   'face_id', 'periodo', 'fecha_hora',
     *   'ruta_pdf'; las rutas corresponden al almacenamiento privado.
     * @return bool true si se generó correctamente
     */
    public static function generarComprobantePDF(array $datos): bool
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $dompdf = new Dompdf($options);

        $fotoPath = RutasArchivos::archivoLegible($datos['ruta_foto']);
        $fotoData = $fotoPath !== null ? @file_get_contents($fotoPath) : false;
        $imagen = $fotoData !== false && $fotoData !== '' ? @getimagesizefromstring($fotoData) : false;
        $mime = match ($imagen[2] ?? null) {
            IMAGETYPE_PNG  => 'image/png',
            IMAGETYPE_JPEG => 'image/jpeg',
            default        => null,
        };
        if ($mime === null) {
            return false;
        }
        $fotoBase64 = 'data:' . $mime . ';base64,' . base64_encode($fotoData);

        $html = '
    <html>
    <head>
        <style>
            body { font-family: Helvetica, Arial, sans-serif; text-align: center; padding: 20px; }
            .foto { margin-bottom: 20px; }
            .foto img { max-width: 180px; max-height: 220px; border: 1px solid #ccc; border-radius: 8px; }
            .datos { text-align: center; margin-top: 20px; }
            .datos p { font-size: 14px; margin: 8px 0; color: #333; }
            .titulo { font-size: 20px; font-weight: bold; margin-bottom: 25px; color: #1e3b4f; }
        </style>
    </head>
    <body>
        <div class="titulo">Comprobante de Verificación Facial</div>
        <div class="foto">
            <img src="' . $fotoBase64 . '" alt="Foto de verificación" />
        </div>
        <div class="datos">
            <p><strong>Nombre completo:</strong> ' . esc($datos['nombre_completo']) . '</p>
            <p><strong>CURP:</strong> ' . esc($datos['curp']) . '</p>
            <p><strong>RFC:</strong> ' . esc($datos['rfc']) . '</p>
            <p><strong>Face ID:</strong> ' . esc($datos['face_id']) . '</p>
            <p><strong>Periodo de verificación:</strong> ' . esc($datos['periodo']) . '</p>
            <p><strong>Fecha y hora:</strong> ' . esc($datos['fecha_hora']) . '</p>
        </div>
    </body>
    </html>';

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $datos['ruta_pdf'] !== null && RutasArchivos::guardarNuevo($datos['ruta_pdf'], $dompdf->output());
    }
}
