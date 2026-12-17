<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Http\Requests\UssdRequest;
use App\Menu\MoteurMenu;
use App\Menu\Reponse;
use Illuminate\Http\Response;

/**
 * Adaptateur de canal USSD (format Africa's Talking). Seul code propre à l'USSD ;
 * toute la logique est dans MoteurMenu.
 *
 * `text` accumule les choix : "" puis "3" puis "3*1"... On compare le nombre de choix reçus à celui
 * déjà traité dans la session :
 *   +1 => on traite le dernier choix ; =0 => requête répétée, on réaffiche ; sinon (session perdue/expirée)
 *   => on rejoue tous les choix depuis le début.
 */
class UssdController extends Controller
{
    public function recevoir(UssdRequest $request, MoteurMenu $moteur): Response
    {
        $id = $request->input('sessionId');
        $segments = ($t = (string) $request->input('text', '')) === '' ? [] : explode('*', $t);

        $session = $moteur->charger('USSD', $id);

        if ($session && $session->etat === 'termine') {
            // Session déjà finie (requête rejouée) : même réponse, aucun nouveau dossier
            $rep = $moteur->finale($session) ?? new Reponse('Terminé.', fin: true);

            return $this->texte($rep);
        }

        $deja = $session ? ($session->donnees['nb_segments'] ?? 0) : null;

        if ($session && count($segments) === $deja + 1) {
            $rep = $moteur->saisir($session, end($segments));
        } elseif ($session && count($segments) === $deja) {
            $rep = $moteur->afficher($session);
        } else {
            [$session, $rep] = $moteur->demarrer('USSD', $id, (string) $request->input('phoneNumber'));
            foreach ($segments as $segment) {
                if ($rep->fin) {
                    break;
                }
                $rep = $moteur->saisir($session, $segment);
            }
        }

        $moteur->noter($session, count($segments));

        return $this->texte($rep);
    }

    private function texte(Reponse $rep): Response
    {
        $texte = ($rep->erreur ? $rep->erreur."\n" : '').$rep->texte;

        return response(($rep->fin ? 'END ' : 'CON ').$texte, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
