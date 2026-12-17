<?php

namespace App\Menu;

use App\Models\Relais;
use App\Models\SessionMenu;
use App\Models\TypePanne;
use App\Models\TypeSignalement;
use App\Models\Village;
use App\Services\SignalementService;
use App\Services\SuiviService;
use App\Services\Textes;

/**
 * LA définition du menu : une seule structure de données (états => comportement).
 * USSD et APPEL utilisent exactement la même.
 *
 * Chaque état :
 *  - entree  : 'choix' (une touche parmi `options`), 'nombre' (chiffres), 'enregistrement' (APPEL) ou 'action'
 *  - texte   : fn(SessionMenu) => question / titre (les options sont ajoutées automatiquement)
 *  - audio   : clé de l'enregistrement audio (APPEL)
 *  - options : fn(SessionMenu) => [touche => [libelle, suivant, donnees?]]   (lues EN BASE quand c'est un référentiel)
 *  - traiter : fn(string, SessionMenu) => [suivant, donnees?] | null (null = saisie invalide)   (entree 'nombre')
 *  - executer: fn(SessionMenu) => Reponse   (entree 'action' : état technique qui termine la session)
 *
 * RAPPEL : naissance/décès = PRÉ-DÉCLARATION minimale, PAS un acte d'état civil.
 */
class MenuDefinition
{
    public const TOUCHE_SUIVI = 4;
    public const TOUCHE_VOCAL = 5;   // APPEL uniquement

    public function __construct(
        private Textes $t,
        private SignalementService $signalements,
        private SuiviService $suivi,
    ) {
    }

    public function etats(): array
    {
        $t = $this->t;

        return [
            // --- Numéro inconnu : on demande le numéro du village (1 à 58) ---
            'identification' => [
                'entree' => 'nombre', 'audio' => 'saisie_village', 'max_digits' => 2,
                'texte' => fn (SessionMenu $s) => $t->t('identification'),
                'traiter' => function (string $e, SessionMenu $s) {
                    if (! ctype_digit($e)) {
                        return null;
                    }
                    $v = Village::where('numero_ussd', (int) $e)->first();

                    return $v ? ['suivant' => 'identification_confirmation', 'donnees' => ['village_candidat' => $v->code]] : null;
                },
            ],
            // Beaucoup de villages ont des noms proches : on fait confirmer le nom.
            'identification_confirmation' => [
                'entree' => 'choix', 'audio' => 'confirmation_village',
                'texte' => fn (SessionMenu $s) => $t->t('identification_confirmation', ['village' => $this->nomVillage($s->donnees['village_candidat'])]),
                'options' => fn (SessionMenu $s) => [
                    1 => ['libelle' => $t->t('oui'), 'suivant' => 'principal', 'donnees' => ['village' => $s->donnees['village_candidat']]],
                    2 => ['libelle' => $t->t('non'), 'suivant' => 'identification'],
                ],
            ],

            // --- Menu principal : types lus en base (1 Naissance, 2 Décès, 3 Panne) + 4 Suivi (+ 5 message vocal en APPEL) ---
            'principal' => [
                'entree' => 'choix', 'audio' => 'menu_principal',
                'texte' => fn (SessionMenu $s) => $t->t('principal'),
                'options' => function (SessionMenu $s) use ($t) {
                    $o = [];
                    foreach (TypeSignalement::orderBy('touche_ussd')->get() as $type) {
                        $o[$type->touche_ussd] = [
                            'libelle' => $type->libelle,
                            'suivant' => $type->famille === 'panne' ? 'panne_equipement' : 'confirmation',
                            'donnees' => ['type' => $type->code, 'equipement' => null],
                        ];
                    }
                    // Le suivi est réservé aux relais identifiés (il ne montre que les dossiers de leur village)
                    if ($s->donnees['relais_verifie'] ?? false) {
                        $o[self::TOUCHE_SUIVI] = ['libelle' => $t->t('suivi'), 'suivant' => 'suivi_type'];
                    }
                    if ($s->canal === 'APPEL') {
                        $o[self::TOUCHE_VOCAL] = ['libelle' => $t->t('message_vocal'), 'suivant' => 'message_vocal'];
                    }

                    return $o;
                },
            ],

            // --- Panne : sous-menu lu dans types_panne ---
            'panne_equipement' => [
                'entree' => 'choix', 'audio' => 'menu_panne',
                'texte' => fn (SessionMenu $s) => $t->t('panne_titre'),
                'options' => function (SessionMenu $s) {
                    $o = [];
                    foreach (TypePanne::orderBy('touche_ussd')->get() as $p) {
                        $o[$p->touche_ussd] = ['libelle' => $p->libelle, 'suivant' => 'confirmation', 'donnees' => ['equipement' => $p->type_equipement]];
                    }

                    return $o;
                },
            ],

            // --- Confirmation puis création ---
            'confirmation' => [
                'entree' => 'choix', 'audio' => 'confirmation',
                'texte' => function (SessionMenu $s) use ($t) {
                    $d = $s->donnees;
                    $village = $this->nomVillage($d['village']);

                    return match ($d['type']) {
                        'PAN' => $t->t('confirmation_panne', ['equipement' => $this->libelleEquipement($d['equipement'] ?? 'autre'), 'village' => $village]),
                        'NAI' => $t->t('confirmation_naissance', ['village' => $village]),
                        default => $t->t('confirmation_deces', ['village' => $village]),
                    };
                },
                'options' => fn (SessionMenu $s) => [
                    1 => ['libelle' => $t->t('confirmer'), 'suivant' => 'creation'],
                    2 => ['libelle' => $t->t('annuler'), 'suivant' => 'principal', 'donnees' => ['type' => null, 'equipement' => null]],
                ],
            ],
            'creation' => [
                'entree' => 'action',
                'executer' => function (SessionMenu $s) use ($t) {
                    $d = $s->donnees;
                    $sig = $this->signalements->creer([
                        'type' => $d['type'],
                        'equipement' => $d['equipement'] ?? null,
                        'code_village' => $d['village'],
                        'id_relais' => $d['id_relais'] ?? null,
                        'telephone' => $s->telephone,
                        'canal' => $s->canal,
                        'lu_par' => 'menu',
                        'relais_verifie' => $d['relais_verifie'] ?? false,
                    ]);
                    $cle = $d['type'] === 'PAN' ? 'fin_panne' : 'fin_etat_civil';

                    return new Reponse($t->t($cle, ['code' => $sig->code]), $cle, true, dire: $sig->code);
                },
            ],

            // --- Suivi d'un dossier (extension) ---
            'suivi_type' => [
                'entree' => 'choix', 'audio' => 'suivi_type',
                'texte' => fn (SessionMenu $s) => $t->t('suivi_type'),
                'options' => function (SessionMenu $s) {
                    $o = [];
                    foreach (TypeSignalement::orderBy('touche_ussd')->get() as $type) {
                        $o[$type->touche_ussd] = ['libelle' => $type->libelle, 'suivant' => 'suivi_numero',
                            'donnees' => ['suivi_prefixe' => SignalementService::PREFIXES[$type->code]]];
                    }

                    return $o;
                },
            ],
            'suivi_numero' => [
                'entree' => 'nombre', 'audio' => 'suivi_numero', 'max_digits' => 4,
                'texte' => fn (SessionMenu $s) => $t->t('suivi_numero'),
                'traiter' => fn (string $e, SessionMenu $s) => (ctype_digit($e) && strlen($e) <= 4 && (int) $e > 0)
                    ? ['suivant' => 'suivi_resultat', 'donnees' => ['suivi_numero' => (int) $e]] : null,
            ],
            'suivi_resultat' => [
                'entree' => 'action',
                'executer' => function (SessionMenu $s) {
                    $d = $s->donnees;
                    $code = sprintf('%s-%04d', $d['suivi_prefixe'], $d['suivi_numero']);
                    $relais = isset($d['id_relais']) ? Relais::find($d['id_relais']) : null;

                    return new Reponse($this->suivi->reponse($relais, $code), null, true);
                },
            ],

            // --- APPEL : message vocal (pas de transcription : la référence du fichier est stockée) ---
            'message_vocal' => [
                'entree' => 'enregistrement', 'audio' => 'invite_message_vocal', 'enregistrer' => true,
                'texte' => fn (SessionMenu $s) => $t->t('voix_invite'),
            ],
            'creation_vocale' => [
                'entree' => 'action',
                'executer' => function (SessionMenu $s) use ($t) {
                    $d = $s->donnees;
                    // Sans transcription le type est inconnu : "Autre panne" (RESP-05) ; l'agent écoute et reclasse.
                    $sig = $this->signalements->creer([
                        'type' => 'PAN',
                        'equipement' => 'autre',
                        'code_village' => $d['village'],
                        'id_relais' => $d['id_relais'] ?? null,
                        'telephone' => $s->telephone,
                        'canal' => 'APPEL',
                        'lu_par' => 'menu',
                        'relais_verifie' => $d['relais_verifie'] ?? false,
                        'message_vocal_ref' => $d['recording'],
                    ]);

                    return new Reponse($t->t('voix_fin', ['code' => $sig->code]), 'voix_fin', true, dire: $sig->code);
                },
            ],
        ];
    }

    private function nomVillage(string $code): string
    {
        return Village::where('code', $code)->value('nom_village') ?? $code;
    }

    private function libelleEquipement(string $equipement): string
    {
        return TypePanne::where('type_equipement', $equipement)->value('libelle') ?? $equipement;
    }
}
