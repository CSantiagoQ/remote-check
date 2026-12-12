<?php

namespace App\Controllers;

use App\Models\UsuarioModel;
use App\Libraries\ValidacionEntrada;
use CodeIgniter\Controller;

class AuthController extends Controller
{
    protected $usuarioModel;
    protected $session;

    public function __construct()
    {
        $this->usuarioModel = new UsuarioModel();
        $this->session = session();
    }

    public function index()
    {
        return view('auth/login');
    }

    /*
    |--------------------------------------------------------------------------
    | Procesar login
    |--------------------------------------------------------------------------
    */
    public function login()
    {
        $correo   = $this->request->getPost('email');
        $password = $this->request->getPost('password');

        if (!ValidacionEntrada::correo($correo) || !ValidacionEntrada::password($password)) {
            return $this->loginError('Datos incompletos', 'incomplete_data');
        }

        $usuario = $this->usuarioModel->validarCredenciales($correo, $password);

        if (!$usuario) {
            return $this->loginError('Credenciales inválidas', 'invalid_credentials');
        }

        service('authenticatedSession')->iniciar((int) $usuario->user_id, $usuario->role);

        $nombre = $usuario->user_names ?? null;

        // Crear sesión con tipos normalizados
        $this->session->set([
            'id_usuario'   => $usuario->user_id,
            'correo'       => $usuario->email,
            'nombre'       => $nombre,
            'rol'          => $usuario->role,
            'logged_in'    => true
        ]);

        service('security')->generateHash();

        $destino = $usuario->role === 'USER' ? '/' : '/Panel';

        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'success'  => true,
                'redirect' => site_url($destino),
            ]);
        }

        return redirect()->to($destino);
    }

    private function loginError(string $mensaje, string $codigo)
    {
        if ($this->request->isAJAX()) {
            return $this->response->setJSON([
                'success' => false,
                'code'    => $codigo,
                'message' => $mensaje,
            ]);
        }

        return redirect()->back()->with('error', $mensaje);
    }

    /*
    |--------------------------------------------------------------------------
    | Logout
    |--------------------------------------------------------------------------
    */
    public function logout()
    {
        service('authenticatedSession')->cerrar();
        return redirect()->to('/login');
    }

    public function logoutAll()
    {
        service('authenticatedSession')->cerrar(true);
        return redirect()->to('/login');
    }
}
