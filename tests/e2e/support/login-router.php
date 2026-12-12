<?php

declare(strict_types=1);

// Adaptador exclusivo del servidor desechable: no carga el .env del proyecto.
$runtime = getenv('LOGIN_E2E_WRITABLE');
if (PHP_SAPI !== 'cli-server' || $runtime === false || !is_dir($runtime)
    || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !preg_match('/^remote_check_e2e_[a-f0-9]{16}$/D', (string) getenv('database.default.database'))
) {
    http_response_code(404);
    return;
}

$public = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'public';
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
$file = realpath($public . $path);
$asset = preg_match('/\.(?:css|js|svg|png|webp|ico|woff2?)$/iD', $path)
    || $path === '/assets/datatables/es-MX.json';
if ($asset && $file !== false && str_starts_with($file, $public . DIRECTORY_SEPARATOR) && is_file($file)) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
define('FCPATH', $public . DIRECTORY_SEPARATOR);
chdir(FCPATH);

require FCPATH . '../app/Config/Paths.php';
$paths = new class ($runtime) extends Config\Paths {
    public string $envDirectory;

    public function __construct(string $runtime)
    {
        $this->envDirectory = $runtime;
        $this->writableDirectory = $runtime;
    }
};

require $paths->systemDirectory . '/Boot.php';

if (getenv('CI_ENVIRONMENT') === 'production' && in_array($path, ['/__e2e/error-400', '/__e2e/error-500'], true)) {
    // Provocar excepciones reales sólo en el servidor desechable, sin rutas de app ni datos reales.
    $app = CodeIgniter\Boot::bootWorker($paths);
    $routes = service('routes')->loadRoutes();
    $routes->get('__e2e/error-400', static function (): never {
        throw new CodeIgniter\HTTP\Exceptions\BadRequestException('detalle interno de prueba');
    });
    $routes->get('__e2e/error-500', static function (): never {
        throw new RuntimeException('detalle interno de prueba');
    });
    $app->run($routes);
    exit(EXIT_SUCCESS);
}

exit(CodeIgniter\Boot::bootWeb($paths));
