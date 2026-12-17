<?php

namespace App\Ai;

use App\Models\AnalyseIa;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Orchestre : IA d'abord ; en cas d'erreur, de timeout ou de JSON invalide => repli par mots-clés
 * (lu_par = 'MOTS_CLES'). Chaque appel est tracé dans `analyses_ia` (jamais la clé API).
 */
class ClassificationService
{
    public function __construct(private AiProvider $ia, private KeywordClassifier $motsCles)
    {
    }

    /** @param bool $tracer false pour ai:evaluate (aucune écriture en base) */
    public function classifier(string $texte, ?int $idMessage = null, bool $tracer = true): ResultatClassification
    {
        $ids = [];
        $debut = hrtime(true);

        try {
            $resultat = $this->ia->classifier($texte, []);
            $resultat->dureeMs = $this->ms($debut);
            if ($tracer) {
                $ids[] = $this->tracer($texte, $idMessage, $resultat->modele, $resultat->versionPrompt, $resultat, null, $resultat->dureeMs);
            }
            $resultat->analyseIds = $ids;

            return $resultat;
        } catch (Throwable $e) {
            $erreur = $this->nettoyer($e->getMessage() !== '' ? $e->getMessage() : $e::class);
            $ms = $this->ms($debut);
            Log::warning('Classification IA en échec, repli par mots-clés : '.$erreur);
            if ($tracer) {
                $ids[] = $this->tracer($texte, $idMessage, $this->ia->modele(), $this->ia->versionPrompt(), null, $erreur, $ms);
            }
        }

        $debut = hrtime(true);
        $resultat = $this->motsCles->classifier($texte);
        $resultat->iaEnErreur = true;
        $resultat->dureeMs = $this->ms($debut);
        if ($tracer) {
            $ids[] = $this->tracer($texte, $idMessage, $resultat->modele, $resultat->versionPrompt, $resultat, null, $resultat->dureeMs);
        }
        $resultat->analyseIds = $ids;

        return $resultat;
    }

    private function tracer(string $texte, ?int $idMessage, string $modele, string $version, ?ResultatClassification $r, ?string $erreur, int $ms): int
    {
        return AnalyseIa::create([
            'id_message' => $idMessage,
            'modele' => $modele,
            'version_prompt' => $version,
            'entree' => $texte,
            'sortie_json' => $r?->brut,
            'intention' => $r?->intention,
            'equipement' => $r?->equipement,
            'confiance' => $r?->confiance,
            'erreur' => $erreur,
            'duree_ms' => $ms,
        ])->id;
    }

    private function ms(int|float $debut): int
    {
        return (int) round((hrtime(true) - $debut) / 1_000_000);
    }

    /** Ne laisse jamais passer la clé API dans un message d'erreur stocké ou journalisé. */
    private function nettoyer(string $message): string
    {
        $cle = (string) config('jokkoo.ai.api_key');
        if ($cle !== '') {
            $message = str_replace($cle, '***', $message);
        }

        return mb_substr($message, 0, 500);
    }
}
