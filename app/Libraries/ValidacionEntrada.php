<?php

namespace App\Libraries;

final class ValidacionEntrada
{
    public const MAX_ID_PERSONA = 2_147_483_647;
    public const MAX_ID_REGISTRO = '4294967295';
    private const MAX_BYTES_PASSWORD = 1024;

    public static function entero(mixed $valor, int $min, int|string $max): ?int
    {
        if (!is_int($valor) && !is_string($valor)) {
            return null;
        }

        $digitos = (string) $valor;
        $limite = (string) $max;
        if ($digitos === '' || strlen($digitos) > strlen($limite) || !ctype_digit($digitos)) {
            return null;
        }

        $digitos = ltrim($digitos, '0') ?: '0';
        $limitePhp = (string) PHP_INT_MAX;
        if (self::excede($digitos, $limite) || self::excede($digitos, $limitePhp)) {
            return null;
        }

        $numero = (int) $digitos;
        return $numero >= $min ? $numero : null;
    }

    private static function excede(string $digitos, string $limite): bool
    {
        return strlen($digitos) > strlen($limite)
            || (strlen($digitos) === strlen($limite) && strcmp($digitos, $limite) > 0);
    }

    public static function idPersona(mixed $valor): ?int
    {
        return self::entero($valor, 1, self::MAX_ID_PERSONA);
    }

    public static function idRegistro(mixed $valor): ?int
    {
        return self::entero($valor, 1, self::MAX_ID_REGISTRO);
    }

    public static function texto(mixed $valor, int $maxCaracteres): bool
    {
        return is_string($valor)
            && strlen($valor) <= $maxCaracteres * 4
            && !str_contains($valor, "\0")
            && mb_check_encoding($valor, 'UTF-8')
            && mb_strlen($valor, 'UTF-8') <= $maxCaracteres;
    }

    public static function correo(mixed $valor): bool
    {
        return is_string($valor)
            && strlen($valor) <= 254
            && filter_var($valor, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false;
    }

    public static function password(#[\SensitiveParameter] mixed $valor): bool
    {
        return is_string($valor) && $valor !== '' && strlen($valor) <= self::MAX_BYTES_PASSWORD;
    }

    public static function fecha(mixed $valor): bool
    {
        if (!is_string($valor) || strlen($valor) !== 10
            || !preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $valor, $partes)) {
            return false;
        }

        // DATETIME de MariaDB admite años del 1000 al 9999.
        return (int) $partes[1] >= 1000 && checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
    }

    public static function token(mixed $valor): bool
    {
        return is_string($valor) && strlen($valor) === 64 && preg_match('/\A[0-9a-f]{64}\z/', $valor) === 1;
    }

    public static function idVivacidad(mixed $valor): bool
    {
        return is_string($valor)
            && strlen($valor) === 36
            && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $valor) === 1;
    }
}
