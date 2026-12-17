<?php

namespace App\Console\Commands;

use App\Ai\ClassificationService;
use App\Ai\KeywordClassifier;
use App\Ai\ResultatClassification;
use Illuminate\Console\Command;

/**
 * Évalue la classification sur des messages annotés (rapport pour la démo).
 * CSV (séparateur ;) : message;intention_attendue;equipement_attendu
 * Aucune écriture en base (analyses_ia n'est pas alimentée par l'évaluation).
 */
class EvaluerIa extends Command
{
    protected $signature = 'ai:evaluate
        {fichier : Chemin du CSV (message;intention_attendue;equipement_attendu)}
        {--mots-cles : Évaluer uniquement le repli par mots-clés (hors ligne, sans clé API)}
        {--pause=0 : Pause en millisecondes entre deux appels (quota du palier gratuit)}';

    protected $description = 'Évalue la classification IA sur des messages annotés (précision, matrice de confusion, erreurs)';

    public function handle(ClassificationService $service, KeywordClassifier $motsCles): int
    {
        $fichier = $this->argument('fichier');
        if (! is_readable($fichier) && is_readable(base_path($fichier))) {
            $fichier = base_path($fichier);
        }
        if (! is_readable($fichier)) {
            $this->error("Fichier introuvable : $fichier");

            return self::FAILURE;
        }

        $lignes = $this->lireCsv($fichier);
        if ($lignes === []) {
            $this->error('Aucune ligne exploitable dans le CSV.');

            return self::FAILURE;
        }

        $seulementMotsCles = (bool) $this->option('mots-cles');
        $pause = max(0, (int) $this->option('pause'));
        $min = (float) config('jokkoo.ai.confidence_min');
        $intentions = ResultatClassification::INTENTIONS;

        $this->info(($seulementMotsCles ? 'Mode mots-clés seuls' : 'Modèle : '.config('jokkoo.ai.model'))
            .' · '.count($lignes).' messages · seuil de confiance '.$min);

        $matrice = array_fill_keys($intentions, array_fill_keys($intentions, 0));
        $erreurs = [];
        $nbIntentionOk = $nbCompletOk = $nbRepli = $nbIncertain = $nbAuto = $nbAutoOk = 0;

        foreach ($lignes as $i => $l) {
            $res = $seulementMotsCles
                ? $motsCles->classifier($l['message'])
                : $service->classifier($l['message'], null, false);
            if ($pause > 0 && $i < count($lignes) - 1) {
                usleep($pause * 1000);
            }

            $matrice[$l['intention']][$res->intention]++;
            $intentionOk = $res->intention === $l['intention'];
            // L'équipement ne compte que pour les pannes
            $completOk = $intentionOk && ($l['intention'] !== 'PANNE' || $l['equipement'] === null || $res->equipement === $l['equipement']);

            $nbIntentionOk += $intentionOk;
            $nbCompletOk += $completOk;
            $nbRepli += $res->iaEnErreur;
            $incertain = $res->confiance < $min || $res->intention === 'AUTRE';
            $nbIncertain += $incertain;
            if (! $incertain) {          // ce que le système créerait tout seul
                $nbAuto++;
                $nbAutoOk += $completOk;
            }
            if (! $completOk) {
                $erreurs[] = [$l['message'], $l['intention'].($l['equipement'] ? "/{$l['equipement']}" : ''),
                    $res->intention.($res->equipement ? "/{$res->equipement}" : ''), number_format($res->confiance, 2), $res->source];
            }
        }

        $n = count($lignes);
        $pct = fn (int $a, int $b) => $b > 0 ? number_format(100 * $a / $b, 1).' %' : 'n/a';

        $this->newLine();
        $this->line("Précision de l'intention            : {$pct($nbIntentionOk, $n)} ($nbIntentionOk/$n)");
        $this->line("Précision intention + équipement    : {$pct($nbCompletOk, $n)} ($nbCompletOk/$n)");
        $this->line("Cas traités automatiquement         : {$pct($nbAuto, $n)} ($nbAuto/$n), dont corrects : {$pct($nbAutoOk, $nbAuto)}");
        $this->line("Cas incertains (vers un agent)      : {$pct($nbIncertain, $n)} ($nbIncertain/$n)");
        $this->line('Repli par mots-clés (IA en échec)   : '.($seulementMotsCles ? 'n/a (mode mots-clés)' : "{$pct($nbRepli, $n)} ($nbRepli/$n)"));

        $this->newLine();
        $this->line('Matrice de confusion (lignes = attendu, colonnes = prédit)');
        $this->table(
            array_merge(['attendu \\ prédit'], $intentions),
            array_map(fn ($att) => array_merge([$att], array_values($matrice[$att])), $intentions)
        );

        if ($erreurs !== []) {
            $this->line('Erreurs ('.count($erreurs).')');
            $this->table(['Message', 'Attendu', 'Prédit', 'Confiance', 'Source'], $erreurs);
        } else {
            $this->info('Aucune erreur.');
        }

        return self::SUCCESS;
    }

    private function lireCsv(string $fichier): array
    {
        $h = fopen($fichier, 'r');
        fgetcsv($h, 0, ';');                       // en-tête
        $lignes = [];
        $numero = 1;
        while (($v = fgetcsv($h, 0, ';')) !== false) {
            $numero++;
            if ($v === [null] || trim((string) ($v[0] ?? '')) === '') {
                continue;
            }
            $message = trim(ltrim($v[0], "\xEF\xBB\xBF"));
            $intention = strtoupper(trim($v[1] ?? ''));
            $equipement = trim($v[2] ?? '');
            if (! in_array($intention, ResultatClassification::INTENTIONS, true)) {
                $this->warn("Ligne $numero ignorée : intention attendue invalide « $intention ».");
                continue;
            }
            $lignes[] = ['message' => $message, 'intention' => $intention, 'equipement' => $equipement === '' ? null : $equipement];
        }
        fclose($h);

        return $lignes;
    }
}
