<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Http\Requests\VoiceRequest;
use App\Menu\MoteurMenu;
use App\Menu\Reponse;
use Illuminate\Http\JsonResponse;

/**
 * Adaptateur de canal APPEL (IVR à touches). Réponse : liste d'actions
 *   {play: "cle_audio", texte: "..."}  (texte = repli lisible tant que l'enregistrement wolof n'existe pas)
 *   {say: "texte"} | {collect:{max_digits,timeout}} | {record:{max_seconds}} | {hangup:true}
 * `digits` = touches saisies depuis la dernière action ; `recording` = référence du message vocal enregistré.
 */
class VoiceController extends Controller
{
    private const DELAI_SAISIE = 8;
    private const DUREE_MAX_MESSAGE = 60;

    public function recevoir(VoiceRequest $request, MoteurMenu $moteur): JsonResponse
    {
        $id = $request->input('callId');
        $digits = (string) $request->input('digits', '');
        $recording = (string) $request->input('recording', '');

        $session = $moteur->charger('APPEL', $id);

        if (! $session) {
            [, $rep] = $moteur->demarrer('APPEL', $id, (string) $request->input('phoneNumber'));
        } elseif ($session->etat === 'termine') {
            $rep = $moteur->finale($session) ?? new Reponse('Terminé.', fin: true);
        } elseif ($recording !== '') {
            $rep = $moteur->saisirEnregistrement($session, $recording);
        } elseif ($digits !== '') {
            $rep = $moteur->saisir($session, $digits);
        } else {
            $rep = $moteur->silence($session);
        }

        return response()->json(['actions' => $this->actions($rep)]);
    }

    private function actions(Reponse $rep): array
    {
        $actions = [];
        if ($rep->erreur) {
            $actions[] = ['play' => 'choix_invalide', 'texte' => $rep->erreur];
        }

        $texte = str_replace("\n", '. ', $rep->texte);
        $actions[] = $rep->audio ? ['play' => $rep->audio, 'texte' => $texte] : ['say' => $texte];

        if ($rep->dire) {
            $actions[] = ['say' => $rep->dire];   // ex. le code du dossier, lu par synthèse vocale
        }

        if ($rep->fin) {
            $actions[] = ['hangup' => true];
        } elseif ($rep->enregistrer) {
            $actions[] = ['record' => ['max_seconds' => self::DUREE_MAX_MESSAGE]];
        } else {
            $actions[] = ['collect' => ['max_digits' => $rep->maxDigits, 'timeout' => self::DELAI_SAISIE]];
        }

        return $actions;
    }
}
