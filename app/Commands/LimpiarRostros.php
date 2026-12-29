<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\ReferenciaFacial;
use App\Libraries\RekognitionFactory;
use App\Models\UsuarioModel;
use Aws\Exception\AwsException;
use Aws\Rekognition\RekognitionClient;
use Closure;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\CLI\Commands;
use Psr\Log\LoggerInterface;

final class LimpiarRostros extends BaseCommand
{
    private const ESPERA_SEGUNDOS = 120;

    protected $group = 'Rekognition';
    protected $name = 'rekognition:limpiar-rostros';
    protected $description = 'Busca en la colección los rostros que ningún users.face_id registra.';
    protected $usage = 'rekognition:limpiar-rostros [--ejecutar]';
    protected $options = ['--ejecutar' => 'Elimina los rostros sobrantes tras confirmar. Sin esta opción sólo informa.'];

    public function __construct(
        LoggerInterface $logger,
        Commands $commands,
        private readonly ?RekognitionClient $cliente = null,
        private readonly ?Closure $esperar = null,
    ) {
        parent::__construct($logger, $commands);
    }

    public function run(array $params): int
    {
        $usuarioModel = new UsuarioModel();
        $coleccion = RekognitionFactory::obtenerCollectionId();
        $referencia = new ReferenciaFacial($this->cliente ?? RekognitionFactory::crearCliente(), $coleccion);

        try {
            $rostros = $referencia->listar();
        } catch (AwsException $e) {
            CLI::error('No se pudo consultar la colección: ' . $e->getAwsErrorMessage());
            return EXIT_ERROR;
        }

        $registrados = $usuarioModel->obtenerRostros();
        $sobrantes = array_diff(array_keys($rostros), $registrados);
        $ausentes = array_diff($registrados, array_keys($rostros));
        CLI::write('Base de datos: ' . $usuarioModel->db->getDatabase());
        CLI::write("Colección: {$coleccion}");
        CLI::write('Rostros en la colección: ' . count($rostros));
        CLI::write('Rostros registrados en users: ' . count($registrados));
        CLI::write('Registrados que no están en la colección: ' . count($ausentes));
        CLI::write('Sobrantes: ' . count($sobrantes));
        foreach ($sobrantes as $faceId) {
            CLI::write("  {$faceId} (ExternalImageId: {$rostros[$faceId]})");
        }

        if ($sobrantes === []) {
            return EXIT_SUCCESS;
        }
        if (count($ausentes) === count($registrados)) {
            CLI::error('Ningún rostro de users está en la colección. Compruebe que la base de datos y la colección sean del mismo entorno.');
            return EXIT_ERROR;
        }
        if (!array_key_exists('ejecutar', $params)) {
            CLI::write('No se eliminó ningún rostro. Agregue --ejecutar para eliminar los sobrantes.');
            return EXIT_SUCCESS;
        }
        if (CLI::prompt('¿Eliminar ' . count($sobrantes) . " rostros de {$coleccion}? No se puede deshacer.", ['n', 's']) !== 's') {
            CLI::write('Operación cancelada.');
            return EXIT_SUCCESS;
        }

        CLI::write('Esperando ' . self::ESPERA_SEGUNDOS . ' segundos a que terminen los registros en curso.');
        ($this->esperar ?? sleep(...))(self::ESPERA_SEGUNDOS);
        $sobrantes = array_values(array_diff($sobrantes, $usuarioModel->obtenerRostros()));
        $pendientes = $referencia->eliminar($sobrantes);

        CLI::write('Rostros eliminados: ' . (count($sobrantes) - count($pendientes)));
        foreach ($pendientes as $faceId) {
            CLI::error("No se pudo eliminar {$faceId}");
        }

        return $pendientes === [] ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
