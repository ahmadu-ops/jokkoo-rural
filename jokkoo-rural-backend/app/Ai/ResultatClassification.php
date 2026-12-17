<?php

namespace App\Ai;

/** Résultat validé d'une classification. Ne contient JAMAIS d'identifiant ni de statut venant d'une IA. */
final class ResultatClassification
{
    public const INTENTIONS = ['PANNE', 'NAISSANCE', 'DECES', 'AUTRE'];
    public const EQUIPEMENTS = ['forage', 'lampadaire', 'ecole', 'poste_sante', 'autre'];
    public const LANGUES = ['wo', 'fr', 'mixte'];

    /** ids des lignes `analyses_ia` écrites pour ce message (rattachées au dossier une fois créé) */
    public array $analyseIds = [];
    public bool $iaEnErreur = false;     // true = l'IA a échoué, ce résultat vient du repli par mots-clés
    public ?int $dureeMs = null;

    public function __construct(
        public string $intention,
        public ?string $equipement,
        public ?string $villageCite,
        public string $langue,
        public float $confiance,
        public string $resumeFr,
        public string $source,            // 'IA' ou 'MOTS_CLES' (valeur de signalements.lu_par)
        public string $modele,
        public string $versionPrompt,
        public ?array $brut = null,
    ) {
    }

    /**
     * Valide la sortie JSON d'une IA contre les énumérations. Toute autre clé (code, statut, id...) est ignorée.
     *
     * @throws AiException
     */
    public static function depuisSortie(array $s, string $source, string $modele, string $version): self
    {
        $intention = $s['intention'] ?? null;
        if (! is_string($intention) || ! in_array($intention, self::INTENTIONS, true)) {
            throw new AiException('Sortie invalide : intention hors énumération.');
        }

        $equipement = $s['equipement'] ?? null;
        if ($equipement === '' || $equipement === 'null') {
            $equipement = null;
        }
        if ($equipement !== null && (! is_string($equipement) || ! in_array($equipement, self::EQUIPEMENTS, true))) {
            throw new AiException('Sortie invalide : équipement hors énumération.');
        }
        if ($intention !== 'PANNE') {
            $equipement = null;   // l'équipement n'a de sens que pour une panne
        }

        $cite = $s['village_cite'] ?? null;
        $cite = (is_string($cite) && trim($cite) !== '') ? mb_substr(trim($cite), 0, 100) : null;

        $langue = $s['langue'] ?? null;
        if (! is_string($langue) || ! in_array($langue, self::LANGUES, true)) {
            throw new AiException('Sortie invalide : langue hors énumération.');
        }

        $confiance = $s['confiance'] ?? null;
        if (! (is_int($confiance) || is_float($confiance) || (is_string($confiance) && is_numeric($confiance)))
            || (float) $confiance < 0 || (float) $confiance > 1) {
            throw new AiException('Sortie invalide : confiance hors de [0, 1].');
        }

        $resume = is_string($s['resume_fr'] ?? null) ? mb_substr(trim($s['resume_fr']), 0, 300) : '';

        $r = new self($intention, $equipement, $cite, $langue, (float) $confiance, $resume, $source, $modele, $version);
        $r->brut = [
            'intention' => $intention,
            'equipement' => $equipement,
            'village_cite' => $cite,
            'langue' => $langue,
            'confiance' => (float) $confiance,
            'resume_fr' => $resume,
        ];

        return $r;
    }
}
