<?php

namespace App\Services;

/**
 * Textes traduits. Langue = SMS_LANG (wo par défaut). Tant qu'un texte wolof est un
 * placeholder TODO_WO (ou absent), on retombe sur le français.
 */
class Textes
{
    public function t(string $cle, array $params = [], ?string $lang = null): string
    {
        $lang ??= config('jokkoo.sms_lang', 'fr');
        $texte = (string) trans("menu.$cle", $params, $lang);

        if ($lang !== 'fr' && ($texte === "menu.$cle" || str_contains($texte, 'TODO_WO'))) {
            $texte = (string) trans("menu.$cle", $params, 'fr');
        }

        return $texte;
    }
}
