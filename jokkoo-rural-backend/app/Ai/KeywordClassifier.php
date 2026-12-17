<?php

namespace App\Ai;

use App\Support\Texte;

/**
 * Repli SANS réseau : dictionnaire wolof/français de config/mots_cles.php (modifiable).
 * Volontairement prudent : au moindre doute il baisse la confiance, et le message part chez un agent.
 */
class KeywordClassifier implements AiProvider
{
    public const VERSION = 'mots_cles-v1';

    public function modele(): string
    {
        return 'mots_cles';
    }

    public function versionPrompt(): string
    {
        return self::VERSION;
    }

    public function classifier(string $texte, array $contexte = []): ResultatClassification
    {
        $cfg = config('mots_cles');
        $norm = Texte::normaliser($texte);

        $nai = $this->contientUn($norm, $cfg['naissance']);
        $dec = $this->contientUn($norm, $cfg['deces']);
        $panne = $this->contientUn($norm, $cfg['panne']);
        [$equipements, $faible] = $this->equipements($norm, $cfg['equipements']);
        $langue = $this->langue($norm, $cfg);

        if ($nai && $dec) {
            [$intention, $eq, $conf, $resume] = ['AUTRE', null, 0.3, 'Naissance et décès cités ensemble : message ambigu.'];
        } elseif ($nai || $dec) {
            if ($panne) {
                [$intention, $eq, $conf, $resume] = ['AUTRE', null, 0.3, 'Naissance/décès mêlés à une panne : message ambigu.'];
            } else {
                $intention = $nai ? 'NAISSANCE' : 'DECES';
                // un équipement cité (ex. "au poste de santé") fait baisser un peu la confiance
                [$eq, $conf, $resume] = [null, $equipements ? 0.65 : 0.7, $nai ? 'Naissance signalée (mots-clés).' : 'Décès signalé (mots-clés).'];
            }
        } elseif (count($equipements) === 1) {
            $intention = 'PANNE';
            $eq = $equipements[0];
            $conf = $faible ? ($panne ? 0.65 : 0.45) : ($panne ? 0.75 : 0.55);
            $resume = "Panne probable : $eq (mots-clés).";
        } elseif (count($equipements) > 1) {
            [$intention, $eq, $conf, $resume] = ['PANNE', null, 0.4, 'Plusieurs équipements cités : ambigu.'];
        } elseif ($panne) {
            [$intention, $eq, $conf, $resume] = ['PANNE', 'autre', 0.5, 'Panne citée sans équipement précis.'];
        } else {
            [$intention, $eq, $conf, $resume] = ['AUTRE', null, 0.1, 'Aucun mot-clé reconnu.'];
        }

        $r = new ResultatClassification($intention, $eq, null, $langue, $conf, $resume, 'MOTS_CLES', $this->modele(), self::VERSION);
        $r->brut = ['intention' => $intention, 'equipement' => $eq, 'village_cite' => null, 'langue' => $langue, 'confiance' => $conf, 'resume_fr' => $resume];

        return $r;
    }

    /** @return array{0: string[], 1: bool} équipements trouvés, et true s'ils ne viennent que de mots "faibles" */
    private function equipements(string $norm, array $table): array
    {
        $forts = $faibles = [];
        foreach ($table as $equipement => $listes) {
            if ($this->contientUn($norm, $listes['forts'] ?? [])) {
                $forts[] = $equipement;
            } elseif ($this->contientUn($norm, $listes['faibles'] ?? [])) {
                $faibles[] = $equipement;
            }
        }

        return $forts ? [$forts, false] : [$faibles, true];
    }

    /** Mot ou expression ; un "*" final = n'importe quelle fin de mot (panne*, pannes, panné...). */
    private function contientUn(string $norm, array $motsCles): bool
    {
        foreach ($motsCles as $mot) {
            $prefixe = str_ends_with($mot, '*');
            $k = Texte::normaliser(rtrim($mot, '*'));
            if ($k === '') {
                continue;
            }
            $trouve = $prefixe
                ? (bool) preg_match('/(^| )'.preg_quote($k, '/').'/', $norm)
                : str_contains(" $norm ", " $k ");
            if ($trouve) {
                return true;
            }
        }

        return false;
    }

    private function langue(string $norm, array $cfg): string
    {
        $mots = explode(' ', $norm);
        $wo = array_intersect($mots, array_map([Texte::class, 'normaliser'], $cfg['marqueurs_wolof'] ?? []));
        $fr = array_intersect($mots, array_map([Texte::class, 'normaliser'], $cfg['marqueurs_francais'] ?? []));

        return $wo && $fr ? 'mixte' : ($wo ? 'wo' : 'fr');
    }
}
