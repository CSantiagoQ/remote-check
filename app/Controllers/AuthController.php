<?php

namespace App\Controllers;

use App\Models\UsuarioModel;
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
        $correo   = $this->request->getPost('correo');
        $password = $this->request->getPost('password');

        // Validación básica
        if (!$correo || !$password) {
            return redirect()->back()->with('error', 'Datos incompletos');
        }

        // DEMO: comparación directa
        $usuario = $this->usuarioModel->validarCredenciales($correo, $password);

        if (!$usuario) {
            return redirect()->back()->with('error', 'Credenciales inválidas');
        }

        // Regenerar sesión (importante)
        $this->session->regenerate();

        $nombre = $usuario->cbennombre ?? null;

        // Crear sesión con tipos normalizados
        $this->session->set([
            'id_usuario'   => $usuario->id_usuario,
            'correo'       => $usuario->benecorreo,
            'nombre'       => $nombre,
            'rol'          => $usuario->rol,
            'logged_in'    => true
        ]);

        if ($usuario->rol === 'USER') {
            return redirect()->to('/');
        } else {
            return redirect()->to('/Panel');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Logout
    |--------------------------------------------------------------------------
    */
    public function logout()
    {
        $this->session->destroy();
        return redirect()->to('/login');
    }
}
