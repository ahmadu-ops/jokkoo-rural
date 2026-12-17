<?php

namespace App\Ai;

/** Fournisseur de classification de SMS. Permet de changer de fournisseur sans toucher au métier. */
interface AiProvider
{
    /**
     * @param array $contexte Contexte éventuel. GeminiProvider l'ignore : il n'envoie QUE le texte du SMS
     *                        (ni numéro, ni nom du relais).
     * @throws AiException si l'appel échoue ou si la sortie est invalide
     */
    public function classifier(string $texte, array $contexte = []): ResultatClassification;

    public function modele(): string;

    public function versionPrompt(): string;
}
