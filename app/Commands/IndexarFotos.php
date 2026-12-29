<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\CargaImagen;
use App\Libraries\ReferenciaFacial;
use App\Libraries\RekognitionFactory;
use App\Libraries\RutasArchivos;
use App\Libraries\ValidacionEntrada;
use App\Libraries\ValidacionRostro;
use App\Models\AprobacionesFotoModel;
use App\Models\ConfAcreditacionesModel;
use App\Models\UsuarioModel;
use Aws\Rekognition\RekognitionClient;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\CLI\Commands;
use Psr\Log\LoggerInterface;

final class IndexarFotos extends BaseCommand
{
    protected $group = 'Rekognition';
    protected $name = 'rekognition:indexar-fotos';
    protected $description = 'Registra como referencia las fotos de uploads/fotos/noCargadas/{user_id}.png o .jpg y marca a las personas como verificadas.';
    protected $usage = 'rekognition:indexar-fotos [--ejecutar]';
    protected $options = ['--ejecutar' => 'Guarda los cambios. Sin esta opción sólo informa.'];

    public function __construct(LoggerInterface $logger, Commands $commands, private readonly ?RekognitionClient $cliente = null)
    {
        parent::__construct($logger, $commands);
    }

    public function run(array $params): int
    {
        $periodo = (new ConfAcreditacionesModel())->obtenerPeriodoActivo();
        if (RutasArchivos::partesPeriodo($periodo) === null) {
            CLI::error('No hay un periodo de verificación activo con un formato válido.');
            return EXIT_ERROR;
        }

        $fotos = $this->fotosPorPersona();
        if ($fotos === []) {
            CLI::write('No hay fotos para indexar en ' . RutasArchivos::directorioFotosNoCargadas());
            return EXIT_SUCCESS;
        }

        $ejecutar = array_key_exists('ejecutar', $params);
        CLI::write('Periodo activo: ' . $periodo);
        $rekognition = $ejecutar ? ($this->cliente ?? RekognitionFactory::crearCliente()) : null;
        $totales = ['aptas' => 0, 'omitidas' => 0, 'fallidas' => 0];

        foreach ($fotos as $nombres) {
            $etiqueta = implode(', ', $nombres);
            $foto = $this->preparar($nombres, $periodo);
            if (is_string($foto)) {
                $totales['omitidas']++;
                CLI::write("Omitida: {$etiqueta} -> {$foto}", 'yellow');
                continue;
            }

            $accion = $foto['resultado'] === 'R' ? 'registro' : 'cambio de foto';
            $error = $rekognition !== null ? $this->registrar($rekognition, $foto, $periodo) : null;
            if ($error !== null) {
                $totales['fallidas']++;
                CLI::write("Fallida: {$etiqueta} -> {$error}", 'red');
                continue;
            }
            $totales['aptas']++;
            CLI::write(($ejecutar ? 'Guardada' : 'Por procesar') . ": {$etiqueta} -> {$accion} del usuario {$foto['persona']->user_id}", 'green');
        }

        CLI::write(($ejecutar ? 'Guardadas' : 'Por procesar') . ": {$totales['aptas']}. Omitidas: {$totales['omitidas']}. Fallidas: {$totales['fallidas']}.");
        if (!$ejecutar) {
            CLI::write('No se guardó ningún cambio. Agregue --ejecutar para indexar y marcar como verificadas a estas personas.');
        }

        return $totales['fallidas'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }

    private function fotosPorPersona(): array
    {
        $directorio = RutasArchivos::directorioFotosNoCargadas();
        $fotos = [];
        foreach (is_dir($directorio) ? scandir($directorio) : [] as $nombre) {
            if (preg_match('/\A(.+)\.(?:png|jpe?g)\z/i', $nombre, $partes) && is_file($directorio . $nombre)) {
                $fotos[ValidacionEntrada::idPersona($partes[1]) ?? $nombre][] = $nombre;
            }
        }

        return $fotos;
    }

    private function preparar(array $nombres, string $periodo): array|string
    {
        if (count($nombres) > 1) {
            return 'Hay más de una foto para la misma persona.';
        }
        $userId = ValidacionEntrada::idPersona(pathinfo($nombres[0], PATHINFO_FILENAME));
        if ($userId === null) {
            return 'El nombre del archivo no es un user_id.';
        }

        $usuarioModel = new UsuarioModel();
        $persona = $usuarioModel->find($userId);
        if (!$persona || $persona->user_state !== 'A') {
            return 'La persona no existe o está inactiva.';
        }
        if ($usuarioModel->estaVerificadoEnPeriodo($persona, $periodo)) {
            return 'La persona ya está verificada en el periodo activo.';
        }
        if ((new AprobacionesFotoModel())->tienePendiente($userId)) {
            return 'La persona tiene una foto pendiente de aprobación.';
        }

        $ruta = RutasArchivos::directorioFotosNoCargadas() . $nombres[0];
        $carga = CargaImagen::desdeRuta($ruta);
        if (!$carga['success']) {
            return $carga['message'];
        }

        return [
            'persona'   => $persona,
            'ruta'      => $ruta,
            'bytes'     => $carga['imagen_bytes'],
            'resultado' => empty($persona->face_id) ? 'R' : 'C',
        ];
    }

    private function registrar(RekognitionClient $rekognition, array $foto, string $periodo): ?string
    {
        $validacion = ValidacionRostro::detectarYValidar($rekognition, $foto['bytes'], 80, 'indexación de fotos');
        if (!$validacion['success']) {
            return $validacion['message'];
        }

        $guardado = (new ReferenciaFacial($rekognition, RekognitionFactory::obtenerCollectionId()))
            ->guardar($foto['persona'], $foto['bytes'], $periodo, $foto['resultado']);
        if (!$guardado['success']) {
            return $guardado['message'];
        }
        if (!@unlink($foto['ruta'])) {
            CLI::write('La referencia se guardó, pero no se pudo borrar ' . $foto['ruta'] . '. Bórrela manualmente.', 'yellow');
        }

        return null;
    }
}
