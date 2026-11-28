<?php

namespace App\Controllers;

class HomeController extends BaseController
{
    public function indexOperador()
    {
        return view('VW_welcome_operador');
    }

    public function indexUser()
    {
        return view('VW_welcome_user');
    }
}
