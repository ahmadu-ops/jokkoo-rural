<?php

namespace App\Menu;

/** Ce que le moteur de menu renvoie ; chaque canal (USSD, APPEL) le met en forme à sa manière. */
final class Reponse
{
    public function __construct(
        public string $texte,               // texte à afficher / lire (français ou wolof)
        public ?string $audio = null,       // clé de l'enregistrement audio (APPEL) ; null = lire le texte
        public bool $fin = false,           // true = la session se termine
        public int $maxDigits = 1,          // nombre de touches attendues
        public bool $enregistrer = false,   // APPEL : demander un message vocal
        public ?string $dire = null,        // APPEL : texte à lire après l'audio (ex. le code du dossier)
        public ?string $erreur = null,      // texte d'erreur à placer AVANT (choix invalide)
    ) {
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $a): self
    {
        return new self(...$a);
    }
}
