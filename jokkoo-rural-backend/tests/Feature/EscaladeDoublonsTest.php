<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Relais;
use App\Models\Responsable;
use App\Models\Signalement;
use App\Models\SignalementLien;
use App\Services\DoublonService;
use App\Services\SignalementService;
use App\Support\Temps;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Phase 5 : rappel à 2 jours, escalade à 5 jours, temps accéléré, doublons automatiques. */
class EscaladeDoublonsTest extends TestCase
{
    use DatabaseTransactions;

    private function creer(string $type = 'PAN', ?string $equipement = 'forage', string $village = 'NDG-01'): Signalement
    {
        $r = Relais::where('code_village', $village)->orderBy('id_relais')->firstOrFail();

        return app(SignalementService::class)->creer([
            'type' => $type, 'equipement' => $equipement, 'code_village' => $village, 'id_relais' => $r->id_relais,
            'telephone' => $r->telephone, 'canal' => 'SMS', 'lu_par' => 'IA',
        ]);
    }

    private function lancer(array $options = []): string
    {
        Artisan::call('signalements:escalade', $options);

        return Artisan::output();
    }

    private function statut(Signalement $s): string
    {
        return Signalement::find($s->code)->statut;
    }

    private function sms(string $telephone, string $code, string $debut): int
    {
        return Message::where('sens', 'sortant')->where('telephone', $telephone)->where('code_signalement', $code)->where('texte', 'like', "$debut%")->count();
    }

    // ---------- rappel et escalade ----------

    public function test_rappel_a_2_jours_puis_escalade_a_5_jours_et_idempotence(): void
    {
        config(['jokkoo.demo_time_scale' => null]);
        $s = $this->creer();
        $resp = Responsable::find('RESP-01')->telephone;
        $secretaire = Responsable::where('recoit', 'escalade')->firstOrFail()->telephone;

        $this->travel(1)->days();
        $this->lancer();
        $this->assertSame('RECU', $this->statut($s));

        $this->travel(1)->days();                       // 2 jours
        $this->assertStringContainsString('1 rappel', $this->lancer());
        $a = Signalement::find($s->code);
        $this->assertSame('RAPPELE', $a->statut);
        $this->assertNotNull($a->date_rappel);
        $h = $a->historique->last();
        $this->assertSame(['systeme', 'rappel', 'RECU', 'RAPPELE'], [$h->acteur, $h->action, $h->ancien_statut, $h->nouveau_statut]);
        $this->assertSame(1, $this->sms($resp, $s->code, 'Rappel'));

        $this->lancer();                                // idempotent
        $this->assertSame(1, $this->sms($resp, $s->code, 'Rappel'));
        $this->assertSame('RAPPELE', $this->statut($s));

        $this->travel(3)->days();                       // 5 jours
        $this->assertStringContainsString('1 escalade', $this->lancer());
        $a = Signalement::find($s->code);
        $this->assertSame('REMONTE', $a->statut);
        $this->assertNotNull($a->date_remontee);
        $this->assertSame(1, $this->sms($secretaire, $s->code, 'Escalade'));

        $this->lancer();
        $this->assertSame(1, $this->sms($secretaire, $s->code, 'Escalade'));
        $this->assertSame(1, $this->sms($resp, $s->code, 'Rappel'));   // pas de nouveau rappel
    }

    public function test_dossier_tres_ancien_est_escalade_directement(): void
    {
        config(['jokkoo.demo_time_scale' => null]);
        $s = $this->creer();
        $this->travel(6)->days();
        $this->lancer();

        $a = Signalement::find($s->code);
        $this->assertSame('REMONTE', $a->statut);
        $this->assertNull($a->date_rappel);
        $this->assertSame(0, $this->sms(Responsable::find('RESP-01')->telephone, $s->code, 'Rappel'));
    }

    public function test_regles_et_doublons_rattaches_sont_ignores_et_le_message_ne_contient_pas_de_detail(): void
    {
        config(['jokkoo.demo_time_scale' => null, 'jokkoo.doublon_auto' => false]);
        $regle = $this->creer('PAN', 'ecole');
        app(SignalementService::class)->changerStatut($regle, 'REGLE', 'test');
        $parent = $this->creer('PAN', 'forage');
        $enfant = $this->creer('PAN', 'forage');
        app(DoublonService::class)->lier($enfant, $parent, null);
        $nai = $this->creer('NAI', null);

        $this->travel(3)->days();
        $this->lancer();

        $this->assertSame('REGLE', $this->statut($regle));
        $this->assertSame('RAPPELE', $this->statut($parent));
        $this->assertSame('RECU', $this->statut($enfant));     // doublon rattaché : jamais relancé seul
        $this->assertSame('RAPPELE', $this->statut($nai));
        $texte = Message::where('code_signalement', $nai->code)->where('texte', 'like', 'Rappel%')->value('texte');
        $this->assertStringContainsString($nai->code, $texte);
        $this->assertStringContainsString('Naissance', $texte);
    }

    public function test_execution_controlee_par_la_configuration_et_dry_run(): void
    {
        config(['jokkoo.demo_time_scale' => null]);
        $s = $this->creer();
        $this->travel(3)->days();

        config(['jokkoo.escalade_active' => false]);
        $this->assertStringContainsString('désactivée', $this->lancer());
        $this->assertSame('RECU', $this->statut($s));

        config(['jokkoo.escalade_active' => true]);
        $sortie = $this->lancer(['--dry-run' => true]);
        $this->assertStringContainsString($s->code, $sortie);
        $this->assertSame('RECU', $this->statut($s));            // simulation : rien n'a changé

        config(['jokkoo.escalade_active' => false]);
        $this->lancer(['--force' => true]);
        $this->assertSame('RAPPELE', $this->statut($s));
    }

    // ---------- temps accéléré ----------

    public function test_demo_time_scale_1_jour_egale_3_minutes(): void
    {
        config(['jokkoo.demo_time_scale' => 3.0]);
        Temps::reinitialiserDebutDemo();
        $s = $this->creer();

        $this->travel(5)->minutes();
        $this->lancer();
        $this->assertSame('RECU', $this->statut($s));            // 2 jours = 6 min

        $this->travel(1)->minutes();
        $this->lancer();
        $this->assertSame('RAPPELE', $this->statut($s));

        $this->travel(9)->minutes();                             // 15 min = 5 jours
        $this->lancer();
        $this->assertSame('REMONTE', $this->statut($s));
    }

    public function test_temps_accelere_les_anciens_dossiers_ne_sescaladent_pas_dun_coup(): void
    {
        config(['jokkoo.demo_time_scale' => 3.0]);
        $s = $this->creer();
        Signalement::whereKey($s->code)->update(['date_reception' => now()->subDays(10)]);   // vieux dossier de démo
        Temps::reinitialiserDebutDemo();                                                     // = demo:reset

        $this->lancer();
        $this->assertSame('RECU', $this->statut($s));
        $this->travel(6)->minutes();
        $this->lancer();
        $this->assertSame('RAPPELE', $this->statut($s));
    }

    // ---------- doublons automatiques ----------

    public function test_panne_en_double_est_rattachee_automatiquement(): void
    {
        config(['jokkoo.demo_time_scale' => null]);
        $p = $this->creer();
        $e1 = $this->creer();
        $e2 = $this->creer();

        $lien = SignalementLien::where('code_enfant', $e1->code)->firstOrFail();
        $this->assertSame([$p->code, 'regle', null], [$lien->code_parent, $lien->methode, $lien->confirme_par]);
        $this->assertSame($p->code, SignalementLien::where('code_enfant', $e2->code)->value('code_parent'));   // toujours le plus ancien
        $this->assertSame(3, Signalement::find($p->code)->nb_signalements);

        $this->assertSame('systeme', Signalement::find($e1->code)->historique->last()->acteur);
        $this->assertSame(1, $this->sms($e1->telephone, $e1->code, 'Reçu'));                      // le relais a son propre numéro
        $texte = Message::where('code_signalement', $e1->code)->where('texte', 'like', 'Doublon%')->value('texte');
        $this->assertStringContainsString($p->code, $texte);

        // annulable par un agent
        app(DoublonService::class)->delier(Signalement::find($e1->code), null);
        $this->assertSame(2, Signalement::find($p->code)->nb_signalements);
        $this->assertSame(0, SignalementLien::where('code_enfant', $e1->code)->count());
    }

    public function test_pas_de_rattachement_automatique_dans_les_autres_cas(): void
    {
        config(['jokkoo.demo_time_scale' => null]);
        $p = $this->creer('PAN', 'forage', 'NDG-01');

        $autres = [
            $this->creer('PAN', 'lampadaire', 'NDG-01'),   // autre équipement
            $this->creer('PAN', 'forage', 'NDG-02'),       // autre village
            $this->creer('NAI', null, 'NDG-01'),           // état civil : jamais
            $this->creer('NAI', null, 'NDG-01'),
        ];
        foreach ($autres as $s) {
            $this->assertSame(0, SignalementLien::where('code_enfant', $s->code)->count(), $s->code);
        }

        app(SignalementService::class)->changerStatut($p, 'REGLE', 'test');
        $apres = $this->creer('PAN', 'forage', 'NDG-01');     // le parent est réglé : nouveau dossier autonome
        $this->assertSame(0, SignalementLien::where('code_enfant', $apres->code)->count());

        $this->travel(49)->hours();                           // hors fenêtre de 48 h
        $vieux = $this->creer('PAN', 'forage', 'NDG-03');
        $this->travel(49)->hours();
        $this->assertSame(0, SignalementLien::where('code_enfant', $this->creer('PAN', 'forage', 'NDG-03')->code)->count());
        $this->assertNotNull($vieux->code);

        config(['jokkoo.doublon_auto' => false]);
        $a = $this->creer('PAN', 'ecole', 'NDG-04');
        $b = $this->creer('PAN', 'ecole', 'NDG-04');
        $this->assertSame(0, SignalementLien::where('code_enfant', $b->code)->count());
        $this->assertNotSame($a->code, $b->code);
    }
}
