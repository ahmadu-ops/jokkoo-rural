<?php

namespace App\Menu;

use App\Models\Relais;
use App\Models\SessionMenu;
use App\Services\Textes;
use App\Support\Telephone;
use Throwable;

/**
 * Moteur de la machine à états. Aucune logique propre à un canal ici :
 * les adaptateurs (UssdController, VoiceController) traduisent requête <-> Reponse.
 * L'état est persisté dans `sessions_menu` (expiration 5 min, prolongée à chaque échange).
 */
class MoteurMenu
{
    public const EXPIRATION_MINUTES = 5;
    public const MAX_TENTATIVES = 3;

    public function __construct(private MenuDefinition $def, private Textes $t)
    {
    }

    /** Session existante et non expirée, sinon null. */
    public function charger(string $canal, string $id): ?SessionMenu
    {
        $s = SessionMenu::find("$canal:$id");
        if ($s && $s->expire_at->isPast()) {
            $s->delete();

            return null;
        }

        return $s;
    }

    /** Identifie le relais par son numéro et ouvre (ou remplace) la session. @return array{0:SessionMenu,1:Reponse} */
    public function demarrer(string $canal, string $id, string $telephone): array
    {
        $tel = Telephone::normaliser($telephone);
        $relais = Relais::where('telephone', $tel)->where('actif', 'oui')->first();

        $donnees = ['tentatives' => 0, 'nb_segments' => 0];
        if ($relais) {
            $donnees += ['id_relais' => $relais->id_relais, 'village' => $relais->code_village, 'relais_verifie' => true];
            $etat = 'principal';
        } else {
            // Numéro inconnu : le village sera déclaré par l'expéditeur et le dossier marqué "relais non vérifié"
            $donnees += ['relais_verifie' => false];
            $etat = 'identification';
        }

        $s = SessionMenu::updateOrCreate(['id' => "$canal:$id"], [
            'canal' => $canal,
            'telephone' => $tel,
            'etat' => $etat,
            'donnees' => $donnees,
            'expire_at' => now()->addMinutes(self::EXPIRATION_MINUTES),
        ]);

        return [$s, $this->afficher($s)];
    }

    /** Traite la saisie de l'utilisateur dans l'état courant. */
    public function saisir(SessionMenu $s, string $entree): Reponse
    {
        $etat = $this->def->etats()[$s->etat] ?? null;
        if ($etat === null || $s->etat === 'termine') {
            return $this->terminer($s, new Reponse($this->t->t('erreur_generale'), 'erreur_generale', true));
        }

        $entree = trim($entree);
        $d = $s->donnees;

        if ($etat['entree'] === 'choix') {
            $choix = ($etat['options'])($s)[$entree] ?? null;
            if ($choix === null) {
                return $this->refuser($s, $d);
            }
            $suivant = $choix['suivant'];
            $d = array_merge($d, $choix['donnees'] ?? []);
        } elseif ($etat['entree'] === 'nombre') {
            $res = ($etat['traiter'])($entree, $s);
            if ($res === null) {
                return $this->refuser($s, $d);
            }
            $suivant = $res['suivant'];
            $d = array_merge($d, $res['donnees'] ?? []);
        } else {
            return $this->refuser($s, $d);   // des touches alors qu'on attend un enregistrement
        }

        $d['tentatives'] = 0;

        return $this->aller($s, $suivant, $d);
    }

    /** APPEL : le message vocal a été enregistré (référence du fichier audio). */
    public function saisirEnregistrement(SessionMenu $s, string $reference): Reponse
    {
        if ($s->etat !== 'message_vocal') {
            return $this->afficher($s);
        }

        return $this->aller($s, 'creation_vocale', array_merge($s->donnees, ['recording' => $reference, 'tentatives' => 0]));
    }

    /** Aucune saisie (silence / délai dépassé) : on répète, puis on raccroche après MAX_TENTATIVES. */
    public function silence(SessionMenu $s): Reponse
    {
        $d = $s->donnees;
        $d['tentatives'] = ($d['tentatives'] ?? 0) + 1;
        $s->donnees = $d;
        $s->expire_at = now()->addMinutes(self::EXPIRATION_MINUTES);

        if ($d['tentatives'] >= self::MAX_TENTATIVES) {
            return $this->terminer($s, new Reponse($this->t->t('trop_erreurs'), 'trop_erreurs', true));
        }
        $s->save();

        return $this->afficher($s);
    }

    /** Mémorise combien de choix USSD ont déjà été traités (détection des requêtes répétées). */
    public function noter(SessionMenu $s, int $nbSegments): void
    {
        $d = $s->donnees;
        $d['nb_segments'] = $nbSegments;
        $s->donnees = $d;
        $s->save();
    }

    /** Réponse finale mémorisée d'une session terminée (relance d'une requête déjà traitée : pas de doublon). */
    public function finale(SessionMenu $s): ?Reponse
    {
        return isset($s->donnees['finale']) ? Reponse::fromArray($s->donnees['finale']) : null;
    }

    public function afficher(SessionMenu $s, bool $erreur = false): Reponse
    {
        $etat = $this->def->etats()[$s->etat];
        $texte = ($etat['texte'])($s);

        if ($etat['entree'] === 'choix') {
            $lignes = [];
            foreach (($etat['options'])($s) as $touche => $o) {
                $lignes[] = "$touche {$o['libelle']}";
            }
            $texte .= "\n".implode("\n", $lignes);
        }

        return new Reponse(
            texte: $texte,
            audio: $etat['audio'] ?? null,
            maxDigits: $etat['max_digits'] ?? 1,
            enregistrer: $etat['enregistrer'] ?? false,
            erreur: $erreur ? $this->t->t('choix_invalide') : null,
        );
    }

    private function aller(SessionMenu $s, string $suivant, array $d): Reponse
    {
        $etats = $this->def->etats();
        $s->etat = $suivant;
        $s->donnees = $d;
        $s->expire_at = now()->addMinutes(self::EXPIRATION_MINUTES);

        if (($etats[$suivant]['entree'] ?? null) === 'action') {
            try {
                $rep = ($etats[$suivant]['executer'])($s);
            } catch (Throwable $e) {
                report($e);
                $rep = new Reponse($this->t->t('erreur_generale'), 'erreur_generale', true);
            }

            return $this->terminer($s, $rep);
        }

        $s->save();

        return $this->afficher($s);
    }

    private function refuser(SessionMenu $s, array $d): Reponse
    {
        $d['tentatives'] = ($d['tentatives'] ?? 0) + 1;
        $s->donnees = $d;
        $s->expire_at = now()->addMinutes(self::EXPIRATION_MINUTES);

        if ($d['tentatives'] >= self::MAX_TENTATIVES) {
            return $this->terminer($s, new Reponse($this->t->t('trop_erreurs'), 'trop_erreurs', true));
        }
        $s->save();

        return $this->afficher($s, true);
    }

    private function terminer(SessionMenu $s, Reponse $rep): Reponse
    {
        $d = $s->donnees;
        $d['finale'] = $rep->toArray();
        $s->etat = 'termine';
        $s->donnees = $d;
        $s->save();

        return $rep;
    }
}
