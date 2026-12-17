<?php

namespace App\Support;

final class Texte
{
    /**
     * Normalise un message pour comparer des mots : minuscules, sans accents, ponctuation => espaces.
     * Les relais écrivent sans accents et avec une orthographe libre : "Forage bi yàqu" == "forage bi yaqu".
     */
    public static function normaliser(string $texte): string
    {
        $t = mb_strtolower($texte, 'UTF-8');
        $t = strtr($t, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'ŋ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
        ]);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
    }
}
