<?php

namespace App\Libraries;

class RutasArchivos
{
    public static function directorioPendientes(int $tokenId): string
    {
        return FCPATH . 'uploads/fotos/pendientesAprobacion/' . $tokenId . '/';
    }

    public static function rutaFotoPendiente(int $tokenId, string $fotoNombre): string
    {
        return self::directorioPendientes($tokenId) . $fotoNombre;
    }

    public static function rutaFotoPerfil(int $userId): string
    {
        return FCPATH . 'uploads/fotos/' . $userId . '.png';
    }

    public static function directorioAntecedentesRelativo(string $anioPeriodo, string $numPeriodo): string
    {
        return 'uploads/fotos/antecedentes/' . $anioPeriodo . '/' . $numPeriodo . '/';
    }

    public static function directorioAntecedentes(string $anioPeriodo, string $numPeriodo): string
    {
        return FCPATH . self::directorioAntecedentesRelativo($anioPeriodo, $numPeriodo);
    }

    public static function rutaAntecedenteRelativa(string $anioPeriodo, string $numPeriodo, string $fotoNombre): string
    {
        return self::directorioAntecedentesRelativo($anioPeriodo, $numPeriodo) . $fotoNombre;
    }

    public static function rutaAntecedente(string $anioPeriodo, string $numPeriodo, string $fotoNombre): string
    {
        return FCPATH . self::rutaAntecedenteRelativa($anioPeriodo, $numPeriodo, $fotoNombre);
    }
}
