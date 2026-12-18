<?php

namespace App\Policies;

use App\Models\Signalement;
use App\Models\User;

/**
 * Le cloisonnement (qui VOIT quel dossier) est fait par Signalement::visiblePar() : un dossier hors périmètre
 * répond 404. Ici : qui peut AGIR sur un dossier qu'il voit.
 */
class SignalementPolicy
{
    /** Marquer réglé : tout utilisateur qui voit le dossier. */
    public function changerStatut(User $user, Signalement $s): bool
    {
        return true;
    }

    /** Réaffecter : admin, secrétaire, agent technique. */
    public function affecter(User $user, Signalement $s): bool
    {
        return $user->peutAffecter();
    }

    /** Rattacher / détacher un doublon : tout utilisateur qui voit le dossier. */
    public function gererDoublons(User $user, Signalement $s): bool
    {
        return true;
    }
}
