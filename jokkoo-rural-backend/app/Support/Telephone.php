<?php

namespace App\Support;

final class Telephone
{
    /** "+221 00 000 101" ou "0022100000101" => "22100000101" (chiffres uniquement). */
    public static function normaliser(?string $numero): string
    {
        $chiffres = preg_replace('/\D+/', '', (string) $numero);

        return str_starts_with($chiffres, '00') ? substr($chiffres, 2) : $chiffres;
    }
}
