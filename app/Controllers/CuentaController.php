<?php

declare(strict_types=1);

namespace App\Controllers;

class CuentaController extends BaseController
{
    public function index(): string
    {
        return view('cuenta/VW_mi_cuenta');
    }
}
