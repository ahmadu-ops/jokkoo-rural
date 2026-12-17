<?php

namespace Tests\Feature;

use App\Models\HistoriqueStatut;
use App\Models\Message;
use App\Models\Relais;
use App\Models\SessionMenu;
use App\Models\Signalement;
use App\Services\SignalementService;
use App\Support\Telephone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Phase 2 : moteur de menu, webhooks USSD et APPEL, création/affectation/notification, outbox simulateur.
 * Textes attendus en français : SMS_LANG=wo mais les textes wolof sont des TODO_WO => repli français.
 */
class MenuCanauxTest extends TestCase
{
    use DatabaseTransactions;

    private const ARWAL_R001 = '22100000101';    // R-001, chef de village de Arwal (NDG-01)
    private const INCONNU = '22100999999';

    private function entetes(): array
    {
        return ['X-Webhook-Secret' => config('jokkoo.webhook_secret')];
    }

    private function ussd(string $session, string $tel, string $text): TestResponse
    {
        // Formulaire (comme Africa's Talking), pas JSON
        return $this->withHeaders($this->entetes())->post('/api/webhooks/ussd', [
            'sessionId' => $session, 'phoneNumber' => $tel, 'text' => $text,
        ]);
    }

    private function appel(string $callId, string $tel, ?string $digits = null, ?string $recording = null): TestResponse
    {
        return $this->withHeaders($this->entetes())->postJson('/api/webhooks/voice', array_filter([
            'callId' => $callId, 'phoneNumber' => $tel, 'digits' => $digits, 'recording' => $recording,
        ], fn ($v) => $v !== null));
    }

    private function codeDans(TestResponse $r, string $prefixe = 'P'): string
    {
        $this->assertSame(1, preg_match('/'.$prefixe.'-\d{4}/', $r->getContent(), $m), 'Code absent : '.$r->getContent());

        return $m[0];
    }

    // ---------- sécurité ----------

    public function test_webhooks_refuses_sans_bon_secret(): void
    {
        $this->post('/api/webhooks/ussd', ['sessionId' => 's', 'phoneNumber' => self::ARWAL_R001, 'text' => ''])->assertStatus(401);
        $this->withHeaders(['X-Webhook-Secret' => 'mauvais'])->postJson('/api/webhooks/voice', ['callId' => 'c', 'phoneNumber' => self::ARWAL_R001])->assertStatus(401);
        $this->getJson('/api/simulator/relais')->assertStatus(401);
    }

    // ---------- identification ----------

    public function test_numero_normalise(): void
    {
        $this->assertSame('22100000101', Telephone::normaliser('+221 00 000 101'));
        $this->assertSame('22100000101', Telephone::normaliser('0022100000101'));
    }

    public function test_relais_connu_arrive_directement_au_menu_principal(): void
    {
        $r = $this->ussd('s1', self::ARWAL_R001, '');
        $r->assertOk();
        $this->assertStringStartsWith('CON ', $r->getContent());
        foreach (['Naissance', 'Décès', 'Panne', 'Suivi'] as $mot) {
            $this->assertStringContainsString($mot, $r->getContent());
        }
        $this->assertStringNotContainsString('numéro de votre village', $r->getContent());
    }

    // ---------- flux USSD complet : Panne -> Forage -> confirmation ----------

    public function test_flux_ussd_panne_forage(): void
    {
        $r1 = $this->ussd('s3', self::ARWAL_R001, '');
        $this->assertStringStartsWith('CON ', $r1->getContent());
        $r2 = $this->ussd('s3', self::ARWAL_R001, '3');
        $this->assertStringContainsString('Forage', $r2->getContent());
        $this->assertStringContainsString('Lampadaire', $r2->getContent());
        $r3 = $this->ussd('s3', self::ARWAL_R001, '3*1');
        $this->assertStringStartsWith('CON ', $r3->getContent());
        $this->assertStringContainsString('Forage en panne à Arwal', $r3->getContent());
        $r4 = $this->ussd('s3', self::ARWAL_R001, '3*1*1');
        $this->assertStringStartsWith('END ', $r4->getContent());
        $code = $this->codeDans($r4);

        $s = Signalement::find($code);
        $this->assertSame('PAN', $s->type);
        $this->assertSame('forage', $s->equipement);
        $this->assertSame('NDG-01', $s->code_village);
        $this->assertSame('R-001', $s->id_relais);
        $this->assertSame('USSD', $s->canal);
        $this->assertSame('RECU', $s->statut);
        $this->assertSame('RESP-01', $s->id_responsable);
        $this->assertSame('menu', $s->lu_par);
        $this->assertTrue($s->relais_verifie);
        $this->assertNotNull($s->date_reception);

        $h = HistoriqueStatut::where('code_signalement', $code)->get();
        $this->assertCount(1, $h);
        $this->assertSame('RECU', $h[0]->nouveau_statut);

        // SMS au responsable (RESP-01 = 221000099001) et accusé au relais
        $this->assertSame(1, Message::where('code_signalement', $code)->where('sens', 'sortant')->where('telephone', '221000099001')->count());
        $this->assertSame(1, Message::where('code_signalement', $code)->where('sens', 'sortant')->where('telephone', self::ARWAL_R001)->count());
    }

    public function test_requete_rejouee_ne_cree_pas_de_doublon(): void
    {
        $this->ussd('s4', self::ARWAL_R001, '');
        $this->ussd('s4', self::ARWAL_R001, '3');
        $this->ussd('s4', self::ARWAL_R001, '3*1');
        $a = $this->ussd('s4', self::ARWAL_R001, '3*1*1');
        $avant = Signalement::count();
        $b = $this->ussd('s4', self::ARWAL_R001, '3*1*1');

        $this->assertSame($a->getContent(), $b->getContent());
        $this->assertSame($avant, Signalement::count());
    }

    public function test_choix_invalide_puis_trop_derreurs(): void
    {
        $this->ussd('s5', self::ARWAL_R001, '');
        $r = $this->ussd('s5', self::ARWAL_R001, '9');
        $this->assertStringStartsWith('CON Choix invalide.', $r->getContent());
        $this->ussd('s5', self::ARWAL_R001, '9*9');
        $fin = $this->ussd('s5', self::ARWAL_R001, '9*9*9');
        $this->assertStringStartsWith('END ', $fin->getContent());
    }

    public function test_session_expiree_rejoue_les_choix(): void
    {
        $this->ussd('s6', self::ARWAL_R001, '');
        $this->travel(6)->minutes();                 // > 5 min : session expirée
        $r = $this->ussd('s6', self::ARWAL_R001, '3');
        $this->travelBack();

        $this->assertStringContainsString('Forage', $r->getContent());   // on est bien au sous-menu panne
        $this->assertSame('panne_equipement', SessionMenu::find('USSD:s6')->etat);
    }

    public function test_annuler_ne_cree_rien(): void
    {
        $avant = Signalement::count();
        $this->ussd('s7', self::ARWAL_R001, '');
        $this->ussd('s7', self::ARWAL_R001, '1');
        $r = $this->ussd('s7', self::ARWAL_R001, '1*2');
        $this->assertStringStartsWith('CON ', $r->getContent());   // retour au menu principal
        $this->assertSame($avant, Signalement::count());
    }

    // ---------- numéro inconnu ----------

    public function test_numero_inconnu_declare_son_village_et_est_marque_non_verifie(): void
    {
        $r = $this->ussd('s8', self::INCONNU, '');
        $this->assertStringContainsString('village', $r->getContent());
        $this->assertStringNotContainsString('Suivi', $r->getContent());

        $this->assertStringContainsString('Arwal', $this->ussd('s8', self::INCONNU, '1')->getContent());   // village n°1
        $this->ussd('s8', self::INCONNU, '1*1');                                                            // confirme
        $this->ussd('s8', self::INCONNU, '1*1*3');                                                          // Panne
        $this->ussd('s8', self::INCONNU, '1*1*3*2');                                                        // Lampadaire
        $fin = $this->ussd('s8', self::INCONNU, '1*1*3*2*1');
        $s = Signalement::find($this->codeDans($fin));

        $this->assertFalse($s->relais_verifie);
        $this->assertNull($s->id_relais);
        $this->assertSame('NDG-01', $s->code_village);
        $this->assertSame('RESP-02', $s->id_responsable);
        $this->assertStringContainsString('non vérifié', Message::where('code_signalement', $s->code)->where('telephone', '221000099002')->value('texte'));
    }

    // ---------- naissance / décès ----------

    public function test_pre_declaration_naissance_va_a_letat_civil(): void
    {
        $this->ussd('s9', self::ARWAL_R001, '');
        $this->ussd('s9', self::ARWAL_R001, '1');
        $r = $this->ussd('s9', self::ARWAL_R001, '1*1');

        $this->assertStringStartsWith('END ', $r->getContent());
        $this->assertStringContainsString("pas un acte d'état civil", $r->getContent());
        $s = Signalement::find($this->codeDans($r, 'N'));
        $this->assertSame('NAI', $s->type);
        $this->assertNull($s->equipement);
        $this->assertSame('RESP-06', $s->id_responsable);
    }

    // ---------- création : codes uniques et table d'affectation ----------

    public function test_codes_sequentiels_uniques(): void
    {
        $service = app(SignalementService::class);
        $base = ['type' => 'PAN', 'equipement' => 'forage', 'code_village' => 'NDG-01', 'id_relais' => 'R-001', 'telephone' => self::ARWAL_R001, 'canal' => 'SMS'];
        $dernier = (int) substr(Signalement::where('code', 'like', 'P-%')->max('code'), 2);

        $codes = [];
        for ($i = 1; $i <= 12; $i++) {
            $codes[] = $service->creer($base)->code;
        }

        $this->assertCount(12, array_unique($codes));
        $this->assertSame(sprintf('P-%04d', $dernier + 1), $codes[0]);
        $this->assertSame(sprintf('P-%04d', $dernier + 12), $codes[11]);

        $n = $service->creer(['type' => 'NAI'] + $base);
        $d = $service->creer(['type' => 'DEC'] + $base);
        $this->assertStringStartsWith('N-', $n->code);
        $this->assertStringStartsWith('D-', $d->code);
    }

    public function test_table_daffectation(): void
    {
        $service = app(SignalementService::class);
        $base = ['code_village' => 'NDG-01', 'id_relais' => 'R-001', 'telephone' => self::ARWAL_R001, 'canal' => 'SMS'];

        foreach (['forage' => 'RESP-01', 'lampadaire' => 'RESP-02', 'ecole' => 'RESP-03', 'poste_sante' => 'RESP-04', 'autre' => 'RESP-05'] as $equipement => $resp) {
            $this->assertSame($resp, $service->creer($base + ['type' => 'PAN', 'equipement' => $equipement])->id_responsable, $equipement);
        }
        $this->assertSame('RESP-06', $service->creer($base + ['type' => 'NAI'])->id_responsable);
        $this->assertSame('RESP-06', $service->creer($base + ['type' => 'DEC'])->id_responsable);
    }

    // ---------- suivi par le menu ----------

    public function test_suivi_menu_dossier_de_son_village_et_refus_pour_un_autre(): void
    {
        // R-012 (NDG-06, auteur de P-0001 en démo) suit P-0001 (réglé) : 4 = Suivi, 3 = Panne, puis le numéro
        $tel012 = Relais::findOrFail('R-012')->telephone;
        $this->ussd('s10', $tel012, '');
        $this->ussd('s10', $tel012, '4');
        $this->ussd('s10', $tel012, '4*3');
        $ok = $this->ussd('s10', $tel012, '4*3*1');
        $this->assertStringStartsWith('END ', $ok->getContent());
        $this->assertStringContainsString('P-0001', $ok->getContent());
        $this->assertStringContainsString('Réglé', $ok->getContent());

        // R-001 (NDG-01) ne doit pas voir P-0001 (NDG-06)
        $this->ussd('s11', self::ARWAL_R001, '');
        $this->ussd('s11', self::ARWAL_R001, '4');
        $this->ussd('s11', self::ARWAL_R001, '4*3');
        $ko = $this->ussd('s11', self::ARWAL_R001, '4*3*1');
        $this->assertStringContainsString('introuvable', $ko->getContent());
        $this->assertStringNotContainsString('Réglé', $ko->getContent());
    }

    // ---------- APPEL ----------

    public function test_flux_appel_panne_forage(): void
    {
        $a = $this->appel('c1', self::ARWAL_R001)->assertOk()->json('actions');
        $this->assertSame('menu_principal', $a[0]['play']);
        $this->assertArrayHasKey('collect', end($a));

        $this->assertSame('menu_panne', $this->appel('c1', self::ARWAL_R001, '3')->json('actions.0.play'));
        $this->assertSame('confirmation', $this->appel('c1', self::ARWAL_R001, '1')->json('actions.0.play'));

        $fin = $this->appel('c1', self::ARWAL_R001, '1')->json('actions');
        $this->assertSame('fin_panne', $fin[0]['play']);
        $this->assertMatchesRegularExpression('/^P-\d{4}$/', $fin[1]['say']);
        $this->assertSame(['hangup' => true], end($fin));

        $s = Signalement::find($fin[1]['say']);
        $this->assertSame('APPEL', $s->canal);
        $this->assertSame('forage', $s->equipement);
        $this->assertNull($s->message_vocal_ref);
    }

    public function test_appel_message_vocal(): void
    {
        $this->appel('c2', self::ARWAL_R001);
        $a = $this->appel('c2', self::ARWAL_R001, '5')->json('actions');
        $this->assertSame('invite_message_vocal', $a[0]['play']);
        $this->assertArrayHasKey('record', end($a));

        $fin = $this->appel('c2', self::ARWAL_R001, null, 'enregistrements/c2.wav')->json('actions');
        $s = Signalement::find($fin[1]['say']);
        $this->assertSame('enregistrements/c2.wav', $s->message_vocal_ref);
        $this->assertSame('APPEL', $s->canal);
        $this->assertSame('RESP-05', $s->id_responsable);   // sans transcription : "Autre panne"
        $this->assertSame('autre', $s->equipement);
    }

    public function test_message_vocal_absent_du_menu_ussd(): void
    {
        $this->assertStringNotContainsString('vocal', $this->ussd('s12', self::ARWAL_R001, '')->getContent());
    }

    // ---------- simulateur ----------

    public function test_outbox_et_liste_des_relais_du_simulateur(): void
    {
        $this->ussd('s13', self::ARWAL_R001, '');
        $this->ussd('s13', self::ARWAL_R001, '3');
        $this->ussd('s13', self::ARWAL_R001, '3*1');
        $code = $this->codeDans($this->ussd('s13', self::ARWAL_R001, '3*1*1'));

        $o = $this->withHeaders($this->entetes())->getJson('/api/simulator/outbox?phone=+'.self::ARWAL_R001.'&since_id=0')->assertOk()->json('data');
        $this->assertCount(1, $o);
        $this->assertStringContainsString($code, $o[0]['texte']);
        $this->assertArrayHasKey('id', $o[0]);
        $this->assertArrayHasKey('date', $o[0]);

        // since_id : plus rien de nouveau
        $this->withHeaders($this->entetes())->getJson('/api/simulator/outbox?phone='.self::ARWAL_R001.'&since_id='.$o[0]['id'])
            ->assertOk()->assertJson(['data' => []]);

        $this->withHeaders($this->entetes())->getJson('/api/simulator/relais')->assertOk()->assertJsonCount(116, 'data')
            ->assertJsonStructure(['data' => [['id_relais', 'nom_relais', 'telephone', 'code_village']]]);
    }
}
