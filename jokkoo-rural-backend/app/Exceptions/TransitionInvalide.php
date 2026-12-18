<?php

namespace App\Exceptions;

use RuntimeException;

/** Changement de statut interdit (renvoyé en 422, code TRANSITION_INVALIDE). */
class TransitionInvalide extends RuntimeException
{
}
