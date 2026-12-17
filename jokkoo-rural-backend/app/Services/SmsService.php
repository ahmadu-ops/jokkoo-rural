<?php

namespace App\Services;

use App\Ai\ClassificationService;
use App\Ai\ResultatClassification;
use App\Models\AnalyseIa;
use App\Models\Message;
use App\Models\MessageAVerifier;
use App\Models\Relais;
use App\Support\Telephone;

/**
 * Logique du canal SMS (le contrôleur ne fait que la traduction HTTP).
 *
 * 1. Relais identifié par son numéro (le village vient de là). Inconnu => alerte "à vérifier".
 * 2. Commande « SUIVI P-0001 » : SANS IA, statut lu en base.
 * 3. Sinon classification (IA, repli mots-clés). Clair ET confiant => signalement créé ;
 *    sinon => message "à vérifier" pour un agent, AUCUN signalement, et on demande une précision au relais.
 * 4. Tout message entrant et sortant est enregistré dans `messages`.
 *
 * RAPPEL : une naissance/un décès signalé ici est une PRÉ-DÉCLARATION, PAS un acte d'état civil.
 */
class SmsService
{
    private const REGEX_SUIVI = '/^\s*SUIVI\s+([PND]-\d{4})\s*$/i';
    private const TYPES = ['PANNE' => 'PAN', 'NAISSANCE' => 'NAI', 'DECES' => 'DEC'];

    public function __construct(
        private Textes $textes,
        private SmsOutbox $sms,
        private SignalementService $signalements,
        private SuiviService $suivi,
        private ClassificationService $classification,
        private VillageMatcher $villages,
    ) {
    }

    /** @return string la réponse envoyée au relais (aussi enregistrée comme SMS sortant) */
    public function traiter(string $from, string $texte): string
    {
        $tel = Telephone::normaliser($from);
        $texte = trim($texte);

        $entrant = Message::create(['date' => now(), 'telephone' => $tel, 'sens' => 'entrant', 'texte' => $texte]);
        $relais = Relais::where('telephone', $tel)->where('actif', 'oui')->first();

        // 1. Numéro inconnu : pas d'IA (on ne sait pas de quel village il s'agit), un agent vérifie
        if (! $relais) {
            $this->aVerifier($entrant, 'NUMERO_INCONNU', null);

            return $this->repondre($tel, $this->textes->t('sms_numero_inconnu'));
        }

        // 2. Suivi : commande exacte, sans IA, jamais de statut inventé
        if (preg_match(self::REGEX_SUIVI, $texte, $m)) {
            return $this->repondre($tel, $this->suivi->reponse($relais, strtoupper($m[1])));
        }

        // 3. Classification
        $res = $this->classification->classifier($texte, $entrant->id);
        $raison = $this->raisonDoute($res, $relais);

        if ($raison !== null) {
            $this->aVerifier($entrant, $raison, $relais->code_village);

            return $this->repondre($tel, $this->textes->t('sms_precision'));
        }

        $type = self::TYPES[$res->intention];
        $signalement = $this->signalements->creer([
            'type' => $type,
            'equipement' => $type === 'PAN' ? ($res->equipement ?? 'autre') : null,
            'code_village' => $relais->code_village,        // village du RELAIS, jamais celui de l'IA
            'id_relais' => $relais->id_relais,
            'telephone' => $tel,
            'canal' => 'SMS',
            'texte' => $texte,
            'lu_par' => $res->source,                       // 'IA' ou 'MOTS_CLES'
            'relais_verifie' => true,
        ]);

        $entrant->update(['code_signalement' => $signalement->code]);
        AnalyseIa::whereIn('id', $res->analyseIds)->update(['code_signalement' => $signalement->code]);

        // L'accusé a déjà été écrit dans `messages` par SignalementService : on renvoie le même texte
        return $this->signalements->texteAccuse($type, $signalement->code);
    }

    /** null = on peut créer le signalement ; sinon la raison pour laquelle un agent doit trancher. */
    private function raisonDoute(ResultatClassification $res, Relais $relais): ?string
    {
        $min = (float) config('jokkoo.ai.confidence_min');

        if ($res->intention === 'AUTRE' || $res->confiance < $min) {
            if ($res->iaEnErreur) {
                return 'ERREUR_IA';     // l'IA a échoué et les mots-clés ne tranchent pas non plus
            }

            return $res->confiance < $min ? 'CONFIANCE_FAIBLE' : 'INTENTION_AMBIGUE';
        }

        if ($this->villages->verifier($res->villageCite, $relais->code_village) === VillageMatcher::DOUTEUX) {
            return 'VILLAGE_DOUBTEUX';
        }

        return null;
    }

    private function aVerifier(Message $entrant, string $raison, ?string $codeVillage): void
    {
        MessageAVerifier::updateOrCreate(['id_message' => $entrant->id], [
            'raison' => $raison,
            'code_village' => $codeVillage,
            'statut' => 'a_traiter',
        ]);
    }

    private function repondre(string $telephone, string $texte): string
    {
        $this->sms->envoyer($telephone, $texte);

        return $texte;
    }
}
