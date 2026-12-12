<?php

declare(strict_types=1);

use App\Libraries\CargaImagen;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use Config\App;
use Config\CargasImagen;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CargaImagenTest extends TestCase
{
    public function testRecodificaPngSinExifNiPerderTransparencia(): void
    {
        $imagen = imagecreatetruecolor(80, 320);
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);
        imagefill($imagen, 0, 0, imagecolorallocatealpha($imagen, 25, 50, 75, 65));
        $png = self::codificar($imagen);
        $tiff = self::tiff(1);
        $exif = 'eXIf' . $tiff;
        $conExif = substr($png, 0, 33) . pack('N', strlen($tiff)) . $exif . hash('crc32b', $exif, true) . substr($png, 33);

        $resultado = CargaImagen::desdeBase64('data:image/png;base64,' . base64_encode($conExif), true);
        self::assertTrue($resultado['success']);
        self::assertSame(hash('sha256', $conExif), $resultado['imagen_hash_original']);
        self::assertStringNotContainsString('eXIf', $resultado['imagen_bytes']);
        self::assertSame([80, 320, IMAGETYPE_PNG], array_slice(getimagesizefromstring($resultado['imagen_bytes']), 0, 3));
        $recodificada = imagecreatefromstring($resultado['imagen_bytes']);
        self::assertInstanceOf(GdImage::class, $recodificada);
        self::assertSame(imagecolorat($imagen, 40, 160), imagecolorat($recodificada, 40, 160));
    }

    #[DataProvider('orientacionesJpeg')]
    public function testEliminaExifJpegYConservaLaOrientacionVisual(int $orientacion, array $coloresEsperados): void
    {
        $imagen = imagecreatetruecolor(160, 80);
        imagefilledrectangle($imagen, 0, 0, 79, 39, 0xFF0000);
        imagefilledrectangle($imagen, 80, 0, 159, 39, 0x00FF00);
        imagefilledrectangle($imagen, 0, 40, 79, 79, 0x0000FF);
        $jpeg = self::codificar($imagen, true);
        $conExif = self::agregarExifJpeg($jpeg, self::tiff($orientacion, $orientacion % 2 === 0));

        $resultado = CargaImagen::desdeBase64(base64_encode($conExif));
        self::assertTrue($resultado['success']);
        self::assertSame(hash('sha256', $conExif), $resultado['imagen_hash_original']);
        self::assertStringNotContainsString("Exif\0\0", $resultado['imagen_bytes']);
        $dimensiones = $orientacion >= 5 ? [80, 160] : [160, 80];
        self::assertSame([...$dimensiones, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($resultado['imagen_bytes']), 0, 3));
        $recodificada = imagecreatefromstring($resultado['imagen_bytes']);
        self::assertInstanceOf(GdImage::class, $recodificada);
        [$x, $y] = array_map(static fn (int $lado): int => intdiv($lado, 4), $dimensiones);
        $colores = [];
        foreach ([[$x, $y], [3 * $x, $y], [$x, 3 * $y], [3 * $x, 3 * $y]] as [$posX, $posY]) {
            // Ignorar pequeñas variaciones de color de JPEG al comprobar cada cuadrante.
            $colores[] = imagecolorat($recodificada, $posX, $posY) & 0x808080;
        }
        self::assertSame($coloresEsperados, $colores);
        self::assertFalse(CargaImagen::desdeBase64('data:image/png;base64,' . base64_encode($conExif), true)['success']);
    }

    public static function orientacionesJpeg(): array
    {
        [$r, $v, $a, $n] = [0x800000, 0x008000, 0x000080, 0];
        return [
            [1, [$r, $v, $a, $n]], [2, [$v, $r, $n, $a]], [3, [$n, $a, $v, $r]], [4, [$a, $n, $r, $v]],
            [5, [$r, $a, $v, $n]], [6, [$a, $r, $n, $v]], [7, [$n, $v, $a, $r]], [8, [$v, $n, $r, $a]],
        ];
    }

    public function testConservaElOriginalSiElExifNoSePuedeInterpretar(): void
    {
        $jpeg = self::imagen(80, 80, true);
        // El directorio de orientación apunta fuera del segmento, pero los píxeles son válidos.
        $original = self::agregarExifJpeg($jpeg, "II\x2A\x00\xFF\xFF\xFF\x7F");
        $resultado = CargaImagen::desdeBase64(base64_encode($original));
        self::assertTrue($resultado['success']);
        self::assertSame($original, $resultado['imagen_bytes']);
        self::assertSame(hash('sha256', $original), $resultado['imagen_hash_original']);
    }

    public function testRechazaBase64NoCanonicoYContenidoInvalido(): void
    {
        $bytes = self::imagen(80, 80);
        $base64 = base64_encode($bytes);
        foreach ([$base64 . "\n", '!' . $base64, 'Zm9v====', ['imagen' => $base64], '', base64_encode('no es una imagen')] as $entrada) {
            self::assertFalse(CargaImagen::desdeBase64($entrada)['success']);
        }
        // Una cabecera PNG con dimensiones válidas no basta.
        self::assertFalse(CargaImagen::desdeBase64(base64_encode(substr($bytes, 0, 33)))['success']);
    }

    public function testLimitaBase64AntesDeDecodificarYLimitaLosBytesResultantes(): void
    {
        $maxBase64 = 4 * intdiv(CargasImagen::MAX_BYTES_IMAGEN + 2, 3);
        $sobreMaximo = str_repeat('!', $maxBase64 + 4);
        self::assertSame('La imagen excede 5 MiB.', CargaImagen::desdeBase64($sobreMaximo)['message']);

        // El redondeo Base64 permite codificar un byte más sin aumentar la cadena.
        $sobreMaximoDecodificado = str_repeat('x', CargasImagen::MAX_BYTES_IMAGEN + 1);
        self::assertSame('La imagen excede 5 MiB.', CargaImagen::desdeBase64(base64_encode($sobreMaximoDecodificado))['message']);
    }

    public function testNoLeeUnArchivoQueExcedeElMaximo(): void
    {
        $archivo = $this->createMock(UploadedFile::class);
        $archivo->method('isValid')->willReturn(true);
        $archivo->method('getSize')->willReturn(CargasImagen::MAX_BYTES_IMAGEN + 1);
        $archivo->expects(self::never())->method('getTempName');
        self::assertSame('La imagen excede 5 MiB.', CargaImagen::desdeArchivo($archivo)['message']);
    }

    #[DataProvider('dimensionesNoPermitidas')]
    public function testRechazaDimensionesFueraDeLimite(int $ancho, int $alto): void
    {
        $resultado = CargaImagen::desdeBase64(base64_encode(self::imagen($ancho, $alto)));
        self::assertFalse($resultado['success']);
        self::assertStringContainsString('dimensiones', $resultado['message']);
    }

    public static function dimensionesNoPermitidas(): array
    {
        return [
            'lado demasiado corto' => [79, 80],
            'lado demasiado largo' => [4097, 1200],
            'más de 8 millones de píxeles' => [4000, 2001],
            'demasiado ancha' => [321, 80],
            'demasiado alta' => [80, 321],
        ];
    }

    public function testValidaLaLongitudDeclaradaYLaRealDelCuerpo(): void
    {
        $json = self::solicitud(str_repeat(' ', CargasImagen::MAX_BYTES_SOLICITUD + 1));
        $json->setHeader('Content-Type', 'application/json')->setHeader('Content-Length', '1');
        self::assertFalse(CargaImagen::solicitudTieneTamanoAdmitido($json));

        $form = self::solicitud('');
        $form->setHeader('Content-Type', 'multipart/form-data; boundary=fixture');
        self::assertFalse(CargaImagen::solicitudTieneTamanoAdmitido($form));
        $form->setHeader('Content-Length', (string) CargasImagen::MAX_BYTES_SOLICITUD);
        self::assertTrue(CargaImagen::solicitudTieneTamanoAdmitido($form));
        $form->setHeader('Content-Length', (string) (CargasImagen::MAX_BYTES_SOLICITUD + 1));
        self::assertFalse(CargaImagen::solicitudTieneTamanoAdmitido($form));
    }

    private static function imagen(int $ancho, int $alto, bool $jpeg = false): string
    {
        return self::codificar(imagecreatetruecolor($ancho, $alto), $jpeg);
    }

    private static function codificar(GdImage $imagen, bool $jpeg = false): string
    {
        ob_start();
        $jpeg ? imagejpeg($imagen) : imagepng($imagen);
        return ob_get_clean();
    }

    private static function tiff(int $orientacion, bool $bigEndian = false): string
    {
        return $bigEndian
            ? 'MM' . pack('nNnnnNnnN', 42, 8, 1, 0x0112, 3, 1, $orientacion, 0, 0)
            : 'II' . pack('vVvvvVvvV', 42, 8, 1, 0x0112, 3, 1, $orientacion, 0, 0);
    }

    private static function agregarExifJpeg(string $jpeg, string $tiff): string
    {
        $exif = "Exif\0\0" . $tiff;
        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }

    private static function solicitud(string $cuerpo): IncomingRequest
    {
        return new IncomingRequest(new App(), new URI('http://example.test/'), $cuerpo, new UserAgent());
    }
}
