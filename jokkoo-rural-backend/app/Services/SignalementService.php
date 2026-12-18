<?php

namespace App\Services;

use App\Exceptions\TransitionInvalide;
use App\Models\HistoriqueStatut;
use App\Models\Responsable;
use App\Models\Signalement;
use App\Models\TypePanne;
use App\Models\TypeSignalement;
use App\Models\Village;
use App\Support\Temps;
use Illuminate\Validation\ValidationException;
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

    public function __construct(private Textes $textes, private SmsOutbox $sms, private DoublonService $doublons)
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

            // Panne déjà signalée (même village et équipement, dossier ouvert récent) : rattachement automatique,
            // visible et annulable par un agent. Jamais pour naissance/décès : deux naissances = deux personnes.
            $parent = $this->parentDoublon($signalement);
            if ($parent !== null) {
                try {
                    $this->doublons->lier($signalement, $parent, null, 'regle');
                } catch (ValidationException) {
                    $parent = null;   // conflit de dernière minute : dossier autonome
                }
            }

            $this->notifier($signalement, $type, $equipement, $verifie, $parent);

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
    private function notifier(Signalement $s, string $type, ?string $equipement, bool $verifie, ?Signalement $parent = null): void
    {
        $libelle = $type === 'PAN'
            ? TypePanne::where('type_equipement', $equipement)->value('libelle')
            : TypeSignalement::where('code', $type)->value('libelle');

        if ($parent !== null) {
            $responsable = Responsable::find($s->id_responsable);
            if ($responsable?->telephone) {
                $this->sms->envoyer($responsable->telephone, $this->textes->t('sms_doublon', [
                    'code' => $s->code, 'parent' => $parent->code, 'libelle' => $libelle,
                    'village' => Village::where('code', $s->code_village)->value('nom_village'),
                    'total' => $parent->fresh()->nb_signalements,
                ]), $s->code);
            }
        } else {
            $this->notifierResponsable($s, $libelle, $verifie);
        }

        $this->sms->envoyer($s->telephone, $this->texteAccuse($type, $s->code), $s->code);
    }

    /** Plus ancien dossier de panne ouvert, de même village et équipement, reçu dans la fenêtre (et pas lui-même un doublon). */
    private function parentDoublon(Signalement $s): ?Signalement
    {
        if (! config('jokkoo.doublon_auto') || $s->type !== 'PAN') {
            return null;
        }
        $depuis = now()->subSeconds((int) round(Temps::minutes(config('jokkoo.doublon_heures') / 24) * 60));

        return Signalement::where('type', 'PAN')->where('code_village', $s->code_village)->where('equipement', $s->equipement)
            ->where('statut', '!=', 'REGLE')->where('code', '!=', $s->code)->where('date_reception', '>=', $depuis)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('signalement_liens')->whereColumn('signalement_liens.code_enfant', 'signalements.code'))
            ->orderBy('date_reception')->orderBy('code')->first();
    }

    /** SMS au responsable du dossier (création, ou réaffectation). */
    public function notifierResponsable(Signalement $s, ?string $libelle = null, ?bool $verifie = null): void
    {
        $libelle ??= $s->type === 'PAN'
            ? TypePanne::where('type_equipement', $s->equipement)->value('libelle')
            : TypeSignalement::where('code', $s->type)->value('libelle');
        $verifie ??= (bool) $s->relais_verifie;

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
    }

    /**
     * Transitions autorisées. Un agent ne peut que RÉGLER ; RAPPELÉ et REMONTÉ sont posés par le système
     * (planificateur, phase 5). Un dossier réglé ne se rouvre pas (v1).
     */
    private const TRANSITIONS_AGENT = ['RECU' => ['REGLE'], 'RAPPELE' => ['REGLE'], 'REMONTE' => ['REGLE'], 'REGLE' => []];
    private const TRANSITIONS_SYSTEME = ['RECU' => ['RAPPELE', 'REMONTE'], 'RAPPELE' => ['REMONTE'], 'REMONTE' => [], 'REGLE' => []];

    /** @throws TransitionInvalide */
    public function changerStatut(Signalement $s, string $nouveau, string $acteur, ?string $commentaire = null, bool $parSysteme = false): Signalement
    {
        return DB::transaction(function () use ($s, $nouveau, $acteur, $commentaire, $parSysteme) {
            $s = Signalement::whereKey($s->code)->lockForUpdate()->firstOrFail();   // évite deux changements simultanés
            $ancien = $s->statut;
            $permises = ($parSysteme ? self::TRANSITIONS_SYSTEME : self::TRANSITIONS_AGENT)[$ancien] ?? [];
            if (! in_array($nouveau, $permises, true)) {
                throw new TransitionInvalide("Transition interdite : $ancien → $nouveau");
            }

            $maintenant = now();
            $s->statut = $nouveau;
            match ($nouveau) {
                'RAPPELE' => $s->date_rappel = $maintenant,
                'REMONTE' => $s->date_remontee = $maintenant,
                'REGLE' => $s->date_reglement = $maintenant,
                default => null,
            };
            $s->save();

            HistoriqueStatut::create([
                'code_signalement' => $s->code,
                'acteur' => $acteur,
                'action' => ['RAPPELE' => 'rappel', 'REMONTE' => 'escalade', 'REGLE' => 'reglement'][$nouveau] ?? 'changement_statut',
                'ancien_statut' => $ancien,
                'nouveau_statut' => $nouveau,
                'commentaire' => $commentaire,
            ]);

            if ($nouveau === 'REGLE' && $s->telephone) {   // confirmation au relais
                $this->sms->envoyer($s->telephone, $this->textes->t('sms_reglement', ['code' => $s->code]), $s->code);
            }

            return $s;
        });
    }

    /** Réaffectation exceptionnelle (l'affectation normale est automatique). */
    public function affecter(Signalement $s, string $idResponsable, string $acteur): Signalement
    {
        return DB::transaction(function () use ($s, $idResponsable, $acteur) {
            $ancien = $s->id_responsable;
            $s->id_responsable = $idResponsable;
            $s->save();

            HistoriqueStatut::create([
                'code_signalement' => $s->code,
                'acteur' => $acteur,
                'action' => 'affectation',
                'ancien_statut' => $s->statut,
                'nouveau_statut' => $s->statut,
                'commentaire' => "Réaffecté de $ancien à $idResponsable",
            ]);
            $this->notifierResponsable($s);

            return $s;
        });
    }

    /** Texte de l'accusé de réception envoyé au relais (aussi renvoyé en réponse du webhook SMS). */
    public function texteAccuse(string $type, string $code): string
    {
        return $this->textes->t($type === 'PAN' ? 'sms_accuse_panne' : 'sms_accuse_etat_civil', ['code' => $code]);
    }
}
