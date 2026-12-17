<?php

namespace App\Services;

use App\Models\HistoriqueStatut;
use App\Models\Responsable;
use App\Models\Signalement;
use App\Models\TypePanne;
use App\Models\TypeSignalement;
use App\Models\Village;
use App\Support\Telephone;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Création d'un signalement, quel que soit le canal (menu USSD/APPEL, puis SMS en phase 3).
 *
 * RAPPEL : une naissance/un décès transmis ici est une PRÉ-DÉCLARATION, PAS un acte d'état civil.
 * Les détails sont complétés par l'agent d'état civil ; l'acte est établi à la mairie.
 */
class SignalementService
{
    /** Préfixe du code par type. */
    public const PREFIXES = ['PAN' => 'P', 'NAI' => 'N', 'DEC' => 'D'];

    public function __construct(private Textes $textes, private SmsOutbox $sms)
    {
    }

    /**
     * @param array{type:string, equipement?:?string, code_village:string, id_relais?:?string,
     *              telephone:string, canal:string, texte?:?string, lu_par?:string,
     *              relais_verifie?:bool, message_vocal_ref?:?string} $d
     */
    public function creer(array $d): Signalement
    {
        $type = $d['type'];
        if (! isset(self::PREFIXES[$type])) {
            throw new InvalidArgumentException("Type de signalement inconnu : $type");
        }
        $equipement = $type === 'PAN' ? ($d['equipement'] ?? 'autre') : null;
        $verifie = $d['relais_verifie'] ?? true;
        $telephone = Telephone::normaliser($d['telephone']);

        return DB::transaction(function () use ($d, $type, $equipement, $verifie, $telephone) {
            $code = $this->prochainCode(self::PREFIXES[$type]);
            $idResponsable = $this->responsableCible($type, $equipement);

            $signalement = Signalement::create([
                'code' => $code,
                'type' => $type,
                'equipement' => $equipement,
                'code_village' => $d['code_village'],
                'id_relais' => $d['id_relais'] ?? null,
                'telephone' => $telephone,
                'canal' => $d['canal'],
                'texte' => $d['texte'] ?? null,
                'lu_par' => $d['lu_par'] ?? 'menu',
                'statut' => 'RECU',
                'nb_signalements' => 1,
                'date_reception' => now(),
                'id_responsable' => $idResponsable,
                'relais_verifie' => $verifie,
                'message_vocal_ref' => $d['message_vocal_ref'] ?? null,
            ]);

            HistoriqueStatut::create([
                'code_signalement' => $code,
                'acteur' => 'relais',
                'action' => 'creation',
                'ancien_statut' => null,
                'nouveau_statut' => 'RECU',
                'commentaire' => 'Canal '.$d['canal'].($verifie ? '' : ' ; relais non vérifié (village déclaré par l\'expéditeur)'),
            ]);

            $this->notifier($signalement, $type, $equipement, $verifie);

            return $signalement;
        });
    }

    /**
     * Code séquentiel par préfixe (P-0001, N-0001, D-0001). Un verrou consultatif PostgreSQL
     * (libéré en fin de transaction) évite que deux créations simultanées obtiennent le même code.
     */
    private function prochainCode(string $prefixe): string
    {
        DB::statement('select pg_advisory_xact_lock(hashtext(?))', ['signalement_code_'.$prefixe]);
        $n = DB::selectOne(
            'select coalesce(max(cast(substr(code, 3) as integer)), 0) + 1 as n from signalements where code like ?',
            [$prefixe.'-%']
        )->n;

        return sprintf('%s-%04d', $prefixe, $n);
    }

    /** Affectation lue en base : types_panne.id_responsable (pannes), responsables.recoit = 'etat_civil' (NAI/DEC). */
    private function responsableCible(string $type, ?string $equipement): string
    {
        $id = $type === 'PAN'
            ? TypePanne::where('type_equipement', $equipement)->value('id_responsable')
            : Responsable::where('recoit', 'etat_civil')->value('id_responsable');

        return $id ?? throw new InvalidArgumentException("Aucun responsable pour $type / ".($equipement ?? '-'));
    }

    /** SMS au responsable concerné + accusé de réception au relais (écrits dans `messages`). */
    private function notifier(Signalement $s, string $type, ?string $equipement, bool $verifie): void
    {
        $libelle = $type === 'PAN'
            ? TypePanne::where('type_equipement', $equipement)->value('libelle')
            : TypeSignalement::where('code', $type)->value('libelle');

        $responsable = Responsable::find($s->id_responsable);
        if ($responsable?->telephone) {
            $this->sms->envoyer($responsable->telephone, $this->textes->t('sms_responsable', [
                'code' => $s->code,
                'libelle' => $libelle,
                'village' => Village::where('code', $s->code_village)->value('nom_village'),
                'canal' => $s->canal,
                'verif' => $verifie ? '' : $this->textes->t('relais_non_verifie'),
            ]), $s->code);
        }

        $this->sms->envoyer($s->telephone, $this->texteAccuse($type, $s->code), $s->code);
    }

    /** Texte de l'accusé de réception envoyé au relais (aussi renvoyé en réponse du webhook SMS). */
    public function texteAccuse(string $type, string $code): string
    {
        return $this->textes->t($type === 'PAN' ? 'sms_accuse_panne' : 'sms_accuse_etat_civil', ['code' => $code]);
    }
}
