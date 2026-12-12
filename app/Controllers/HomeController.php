<?php

namespace App\Controllers;

use App\Models\ConfAcreditacionesModel;

class HomeController extends BaseController
{
    public function indexOperador()
    {
        $limite = null;
        try {
            $config = (new ConfAcreditacionesModel())->obtenerConfiguracion();
            $limite = $config->max_intentos_locales ?? null;
        } catch (\Throwable $e) {
            log_message('warning', 'No se pudo consultar el límite de intentos presenciales para el panel.');
        }

        $maxIntentosLocales = is_int($limite) || is_string($limite)
            ? filter_var($limite, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : false;

        return view('VW_welcome_operador', [
            'maxIntentosLocales' => $maxIntentosLocales === false ? null : $maxIntentosLocales,
            'otrasSesiones'      => service('authenticatedSession')->otrasSesionesAdmin(),
        ]);
    }

    public function indexUser()
    {
        return view('VW_welcome_user');
    }
}
