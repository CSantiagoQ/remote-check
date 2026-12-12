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
    public function testAceptaPngCanonicoYJpegSinModificarLosBytes(): void
    {
        $png = self::imagen(80, 320);
        $jpeg = self::imagen(320, 80, true);
        self::assertSame($png, CargaImagen::desdeBase64('data:image/png;base64,' . base64_encode($png), true)['imagen_bytes']);
        self::assertSame($jpeg, CargaImagen::desdeBase64(base64_encode($jpeg))['imagen_bytes']);
        self::assertFalse(CargaImagen::desdeBase64('data:image/png;base64,' . base64_encode($jpeg), true)['success']);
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
        $imagen = imagecreatetruecolor($ancho, $alto);
        ob_start();
        $jpeg ? imagejpeg($imagen) : imagepng($imagen);
        return ob_get_clean();
    }

    private static function solicitud(string $cuerpo): IncomingRequest
    {
        return new IncomingRequest(new App(), new URI('http://example.test/'), $cuerpo, new UserAgent());
    }
}
