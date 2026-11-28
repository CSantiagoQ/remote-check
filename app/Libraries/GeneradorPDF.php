<?php

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

class GeneradorPDF
{
    /**
     * Genera un nombre base de archivo con el formato: 00001aammdd
     */
    public static function generarNombreBaseArchivo(int $userId): string
    {
        $idFormateado = str_pad($userId, 5, '0', STR_PAD_LEFT);
        $anioCorto    = date('y');
        $mesActual    = date('m');
        $diaActual    = date('d');
        return $idFormateado . $anioCorto . $mesActual . $diaActual;
    }

    public static function generarNombreFotoAntecedente(int $userId): string
    {
        return self::generarNombreBaseArchivo($userId) . '.png';
    }

    public static function generarNombreComprobante(int $userId): string
    {
        return 'comprobante_' . self::generarNombreBaseArchivo($userId) . '.pdf';
    }

    /**
     * Genera un PDF de comprobante de verificación.
     *
     * @param array $datos con:
     *   'ruta_foto', 'nombre_completo', 'curp', 'rfc',
     *   'face_id', 'periodo', 'fecha_hora',
     *   'directorio' (relativo a FCPATH), 'nombre_archivo'
     * @return bool true si se generó correctamente
     */
    public static function generarComprobantePDF(array $datos): bool
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $dompdf = new Dompdf($options);

        $fotoPath = FCPATH . $datos['ruta_foto'];
        $fotoBase64 = '';
        if (file_exists($fotoPath)) {
            $fotoData = file_get_contents($fotoPath);
            $fotoBase64 = 'data:image/png;base64,' . base64_encode($fotoData);
        }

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

        $pdfDir = FCPATH . $datos['directorio'];
        if (!is_dir($pdfDir)) {
            mkdir($pdfDir, 0755, true);
        }

        $pdfPath = $pdfDir . $datos['nombre_archivo'];

        if (file_put_contents($pdfPath, $dompdf->output()) === false) {
            log_message('error', 'Error al escribir el PDF en ' . $pdfPath);
            return false;
        }
        return true;
    }
}
