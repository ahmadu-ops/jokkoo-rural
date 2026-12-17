<?php

namespace App\Services;

use App\Models\Message;
use App\Support\Telephone;

/**
 * SMS sortants. En démo AUCUN vrai SMS n'est envoyé : le message est écrit dans `messages`
 * (sens = 'sortant') et le simulateur le lit via /api/simulator/outbox.
 * Un vrai opérateur se brancherait ICI (un seul point de sortie).
 */
class SmsOutbox
{
    public function envoyer(string $telephone, string $texte, ?string $codeSignalement = null): Message
    {
        return Message::create([
            'date' => now(),
            'telephone' => Telephone::normaliser($telephone),
            'sens' => 'sortant',
            'texte' => $texte,
            'code_signalement' => $codeSignalement,
        ]);
    }
}
