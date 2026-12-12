<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Security;
use Config\Services;

final class CsrfProtectionTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const HASH = '1234567890abcdef1234567890abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        Services::resetSingle('security');
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function testLoginRejectsMissingToken(): void
    {
        $response = $this->post('login');

        $response->assertStatus(403);
        $response->assertJSONFragment(['code' => 'csrf_invalid']);
    }

    public function testLoginRejectsInvalidToken(): void
    {
        $response = $this->withSession([config(Security::class)->tokenName => self::HASH])
            ->post('login', [config(Security::class)->tokenName => 'invalid']);

        $response->assertStatus(403);
        $response->assertJSONFragment(['code' => 'csrf_invalid']);
    }

    public function testLoginRejectsTokenFromAnotherSession(): void
    {
        $response = $this->withSession([config(Security::class)->tokenName => str_repeat('a', 32)])
            ->post('login', [config(Security::class)->tokenName => self::HASH]);

        $response->assertStatus(403);
        $response->assertJSONFragment(['code' => 'csrf_invalid']);
    }

    public function testValidFormTokenReachesHandlerWithoutRotation(): void
    {
        $key = config(Security::class)->tokenName;
        $response = $this->withFixtureRoute()
            ->withSession([$key => self::HASH])
            ->post('csrf-test', [$key => self::HASH]);

        $response->assertStatus(200);
        $response->assertJSONExact(['reached' => true]);
        $this->assertSame(self::HASH, session()->get($key));
    }

    public function testValidHeaderTokenAlsoReachesHandler(): void
    {
        $config = config(Security::class);
        $response = $this->withFixtureRoute()
            ->withSession([$config->tokenName => self::HASH])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', $config->headerName => self::HASH])
            ->post('csrf-test');

        $response->assertStatus(200);
        $response->assertJSONExact(['reached' => true]);
    }

    public function testPublicPhotoSubmissionAlsoRequiresCsrfToken(): void
    {
        $response = $this->post('registro-remoto/procesar-foto');

        $response->assertStatus(403);
        $response->assertJSONFragment(['code' => 'csrf_invalid']);
    }

    public function testGlobalLogoutAlsoRequiresCsrfToken(): void
    {
        $response = $this->withSession(['logged_in' => true])->post('logout-all');

        $response->assertStatus(403);
        $response->assertJSONFragment(['code' => 'csrf_invalid']);
    }

    public function testLogoutAndMaintenanceRoutesArePostOnly(): void
    {
        $routes = service('routes')->loadRoutes();
        $get = $routes->getRoutes('GET');
        $post = $routes->getRoutes('POST');

        foreach (['logout', 'logout-all', 'rekognition/setup', 'rekognition/indexar'] as $path) {
            $this->assertArrayNotHasKey($path, $get);
            $this->assertArrayHasKey($path, $post);
        }

        $this->assertFalse($routes->shouldAutoRoute());
    }

    private function withFixtureRoute(): self
    {
        // Exercise the global filter without instantiating a controller that needs DB or AWS.
        return $this->withRoutes([
            ['POST', 'csrf-test', static fn () => service('response')->setJSON(['reached' => true])],
        ]);
    }
}
