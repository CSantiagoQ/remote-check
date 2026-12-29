<?php

declare(strict_types=1);

namespace Tests\Support\Libraries;

use App\Libraries\RutasArchivos;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

trait EscenarioReferencia
{
    private const PERIODO = '2098-98';

    private BaseConnection $base;
    private ColeccionSimulada $coleccion;
    private array $rutasPrevias = [];
    private array $personas = [];
    private ?string $coleccionPrevia = null;

    protected function setUp(): void
    {
        parent::setUp();
        $config = config(Database::class);
        if ($config->defaultGroup !== 'tests' || $config->tests['DBDriver'] !== 'SQLite3' || $config->tests['database'] !== ':memory:') {
            self::markTestSkipped('Esta prueba requiere el grupo tests con SQLite en memoria.');
        }

        $this->coleccionPrevia = $_ENV['AWS_REKOGNITION_COLLECTION'] ?? null;
        $_ENV['AWS_REKOGNITION_COLLECTION'] = 'coleccion-de-prueba';
        $this->rutasPrevias = $this->rutasPrivadas();
        $this->coleccion = new ColeccionSimulada();
        $this->base = Database::connect('tests');
        $this->base->query('CREATE TABLE db_users (user_id INTEGER PRIMARY KEY, user_names TEXT, first_last_name TEXT,
            second_last_name TEXT, curp TEXT, rfc TEXT, user_state TEXT, face_id TEXT, verified TEXT, verified_period TEXT, last_attendance_id INTEGER)');
        $this->base->query('CREATE TABLE db_personas_confirmadas (user_id INTEGER PRIMARY KEY)');
        $this->base->query('CREATE TABLE db_asistencias_history (id INTEGER PRIMARY KEY, usuario_id INTEGER, operario_id INTEGER,
            periodo_numero TEXT, exito TEXT, contador_fallos INTEGER, foto_nombre TEXT, face_id TEXT, pdf_nombre TEXT)');
        $this->base->query('CREATE TABLE db_aprobaciones_fotos (id INTEGER PRIMARY KEY, id_usuario INTEGER, estado TEXT)');
        $this->base->query('CREATE TABLE db_cfg_asistencias (id INTEGER PRIMARY KEY, periodo_activo TEXT)');
        $this->base->table('cfg_asistencias')->insert(['id' => 1, 'periodo_activo' => self::PERIODO]);
    }

    protected function tearDown(): void
    {
        if (isset($this->base)) {
            $this->base->close();
            if ($this->coleccionPrevia === null) {
                unset($_ENV['AWS_REKOGNITION_COLLECTION']);
            } else {
                $_ENV['AWS_REKOGNITION_COLLECTION'] = $this->coleccionPrevia;
            }
        }
        foreach (array_reverse(array_diff($this->rutasPrivadas(), $this->rutasPrevias)) as $ruta) {
            if (is_dir($ruta)) {
                @rmdir($ruta);
            } elseif ($this->esDeLaPrueba($ruta)) {
                unlink($ruta);
            }
        }
        parent::tearDown();
    }

    private function crearPersona(?string $faceId = null, array $datos = []): object
    {
        $id = random_int(1_000_000_000, 1_900_000_000);
        $this->personas[] = $id;
        $this->base->table('users')->insert($datos + [
            'user_id' => $id, 'user_names' => 'Persona', 'first_last_name' => 'De', 'second_last_name' => 'Prueba',
            'user_state' => 'A', 'face_id' => $faceId,
        ]);
        if ($faceId !== null) {
            $this->coleccion->rostros[$faceId] = (string) $id;
        }

        return $this->persona($id);
    }

    private function persona(int $id): object
    {
        return $this->base->table('users')->where('user_id', $id)->get()->getRow();
    }

    private function historial(int $id): array
    {
        return $this->base->table('asistencias_history')->where('usuario_id', $id)->get()->getResult();
    }

    private static function foto(int $color = 0, string $formato = 'png'): string
    {
        $imagen = imagecreatetruecolor(100, 100);
        imagefill($imagen, 0, 0, $color);
        ob_start();
        $formato === 'png' ? imagepng($imagen) : imagejpeg($imagen);

        return ob_get_clean();
    }

    private function esDeLaPrueba(string $ruta): bool
    {
        return in_array((int) basename($ruta), $this->personas, true)
            || in_array(strtok(self::PERIODO, '-'), preg_split('~[\\\\/]~', $ruta), true);
    }

    private function rutasPrivadas(): array
    {
        $raiz = dirname(RutasArchivos::directorioFotosNoCargadas(), 2);
        if (!is_dir($raiz)) {
            return [];
        }

        return array_keys(iterator_to_array(new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        )));
    }
}
