<?php

namespace App\Ai;

use RuntimeException;

/** Échec d'un fournisseur d'IA (clé absente, timeout, HTTP, JSON ou valeurs invalides) : déclenche le repli par mots-clés. */
class AiException extends RuntimeException
{
}
