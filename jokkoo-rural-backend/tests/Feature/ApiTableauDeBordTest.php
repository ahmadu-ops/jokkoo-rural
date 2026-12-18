<?php

namespace Tests\Feature;

use App\Models\AnalyseIa;
use App\Models\JournalAcces;
use App\Models\MessageAVerifier;
use App\Models\Relais;
use App\Models\Signalement;
use App\Models\User;
use App\Services\SignalementService;
use Database\Seeders\UtilisateursDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Phase 4 : API du tableau de bord, rôles et cloisonnement, erreurs uniformes. */
class ApiTableauDeBordTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UtilisateursDemoSeeder::class);
    }

    private function agir(string $email): User
    {
        $u = User::where('email', $email)->firstOrFail();
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    private function creerPanne(string $equipement = 'forage', string $village = 'NDG-01'): Signalement
    {
        $relais = Relais::where('code_village', $village)->orderBy('id_relais')->firstOrFail();

        return app(SignalementService::class)->creer([
            'type' => 'PAN', 'equipement' => $equipement, 'code_village' => $village, 'id_relais' => $relais->id_relais,
            'telephone' => $relais->telephone, 'canal' => 'SMS', 'texte' => 'test', 'lu_par' => 'IA',
        ]);
    }

    private function sms(string $from, string $text): TestResponse
    {
        return $this->withHeaders(['X-Webhook-Secret' => config('jokkoo.webhook_secret')])
            ->postJson('/api/webhooks/sms', ['from' => $from, 'text' => $text]);
    }

    private function iaIncertaine(): void
    {
        $sortie = ['intention' => 'AUTRE', 'equipement' => null, 'village_cite' => null, 'langue' => 'fr', 'confiance' => 0.2, 'resume_fr' => 'Vague.'];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($sortie)]]]]]], 200)]);
    }

    // ---------- authentification et erreurs ----------

    public function test_login_me_et_logout(): void
    {
        $r = $this->postJson('/api/auth/login', ['email' => 'forage@jokkoo.test', 'password' => config('jokkoo.demo_password')])->assertOk();
        $r->assertJsonStructure(['token', 'token_type', 'utilisateur' => ['id', 'nom', 'email', 'role', 'id_responsable']]);
        $this->assertSame('Bearer', $r->json('token_type'));
        $this->assertSame('RESP-01', $r->json('utilisateur.id_responsable'));

        $moi = $this->withToken($r->json('token'))->getJson('/api/me')->assertOk();
        $this->assertFalse($moi->json('droits.affecter'));
        $this->assertFalse($moi->json('droits.voir_detail_etat_civil'));
        $this->assertFalse($moi->json('droits.voir_a_verifier'));

        $this->withToken($r->json('token'))->postJson('/api/auth/logout')->assertNoContent();
        $this->assertSame(0, User::where('email', 'forage@jokkoo.test')->firstOrFail()->tokens()->count());
    }

    public function test_login_refuse_et_format_derreur_uniforme(): void
    {
        $r = $this->postJson('/api/auth/login', ['email' => 'forage@jokkoo.test', 'password' => 'mauvais'])->assertStatus(422);
        $this->assertSame('VALIDATION', $r->json('code'));
        $this->assertArrayHasKey('email', $r->json('erreurs'));

        $r = $this->getJson('/api/signalements')->assertStatus(401);
        $this->assertSame(['message' => 'Non authentifié', 'code' => 'NON_AUTHENTIFIE'], $r->json());

        $r = $this->actingAsAdmin()->getJson('/api/route-inexistante')->assertStatus(404);
        $this->assertSame('INTROUVABLE', $r->json('code'));
    }

    private function actingAsAdmin(): static
    {
        $this->agir('admin@jokkoo.test');

        return $this;
    }

    public function test_login_limite_les_essais(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'x@jokkoo.test', 'password' => 'a'])->assertStatus(422);
        }
        $r = $this->postJson('/api/auth/login', ['email' => 'x@jokkoo.test', 'password' => 'a'])->assertStatus(429);
        $this->assertSame('TROP_DE_REQUETES', $r->json('code'));
    }

    public function test_droits_par_role(): void
    {
        $this->agir('etatcivil@jokkoo.test');
        $d = $this->getJson('/api/me')->json('droits');
        $this->assertTrue($d['voir_detail_etat_civil']);
        $this->assertFalse($d['gerer_referentiels']);

        $this->agir('admin@jokkoo.test');
        $d = $this->getJson('/api/me')->json('droits');
        $this->assertTrue($d['gerer_referentiels']);
        $this->assertTrue($d['affecter']);
        $this->assertFalse($d['voir_detail_etat_civil']);   // même l'admin ne voit pas le détail d'état civil
    }

    // ---------- liste : cloisonnement, filtres, pagination ----------

    public function test_liste_cloisonnee_par_role(): void
    {
        $this->agir('secretaire@jokkoo.test');
        $this->assertSame(Signalement::count(), $this->getJson('/api/signalements?par_page=100')->assertOk()->json('meta.total'));

        $this->agir('forage@jokkoo.test');
        $r = $this->getJson('/api/signalements?par_page=100')->assertOk();
        $this->assertSame(Signalement::where('id_responsable', 'RESP-01')->count(), $r->json('meta.total'));
        foreach ($r->json('data') as $d) {
            $this->assertSame('RESP-01', $d['id_responsable']);
        }

        $this->agir('etatcivil@jokkoo.test');
        foreach ($this->getJson('/api/signalements?par_page=100')->json('data') as $d) {
            $this->assertContains($d['type'], ['NAI', 'DEC']);
            $this->assertFalse($d['detail_masque']);
        }
    }

    public function test_dossier_hors_perimetre_repond_404(): void
    {
        $autre = Signalement::where('id_responsable', '!=', 'RESP-01')->where('type', 'PAN')->firstOrFail();
        $this->agir('forage@jokkoo.test');

        $r = $this->getJson('/api/signalements/'.$autre->code)->assertStatus(404);
        $this->assertSame('INTROUVABLE', $r->json('code'));
        $this->patchJson('/api/signalements/'.$autre->code.'/statut', ['statut' => 'REGLE'])->assertStatus(404);
    }

    public function test_filtres_tri_et_pagination(): void
    {
        $this->agir('secretaire@jokkoo.test');

        foreach ($this->getJson('/api/signalements?statut=REGLE&par_page=100')->json('data') as $d) {
            $this->assertSame('REGLE', $d['statut']);
        }
        foreach ($this->getJson('/api/signalements?type=NAI&par_page=100')->json('data') as $d) {
            $this->assertSame('NAI', $d['type']);
        }
        $this->assertSame('P-0001', $this->getJson('/api/signalements?q=P-0001')->json('data.0.code'));

        $v = Signalement::firstOrFail()->code_village;
        foreach ($this->getJson("/api/signalements?village=$v&par_page=100")->json('data') as $d) {
            $this->assertSame($v, $d['code_village']);
        }

        $asc = $this->getJson('/api/signalements?tri=date_reception&ordre=asc&par_page=100')->json('data');
        $this->assertGreaterThanOrEqual($asc[0]['date_reception'], $asc[1]['date_reception']);   // ordre croissant
        $this->assertGreaterThanOrEqual($asc[1]['date_reception'], $asc[count($asc) - 1]['date_reception']);

        $p = $this->getJson('/api/signalements?par_page=10&page=2')->json();
        $this->assertCount(10, $p['data']);
        $this->assertSame(['page' => 2, 'par_page' => 10, 'total' => Signalement::count(), 'derniere_page' => (int) ceil(Signalement::count() / 10)], $p['meta']);

        $r = $this->getJson('/api/signalements?par_page=500&statut=NIMPORTE')->assertStatus(422);
        $this->assertSame('VALIDATION', $r->json('code'));
        $this->assertArrayHasKey('par_page', $r->json('erreurs'));
        $this->assertArrayHasKey('statut', $r->json('erreurs'));
    }

    // ---------- état civil : masquage et journal ----------

    public function test_detail_etat_civil_masque_sauf_pour_lagent_et_acces_journalise(): void
    {
        $nai = Signalement::where('type', 'NAI')->firstOrFail();

        $this->agir('technique@jokkoo.test');
        $liste = collect($this->getJson('/api/signalements?type=NAI&par_page=100')->json('data'));
        $this->assertTrue($liste->every(fn ($d) => $d['detail_masque'] === true));
        $d = $this->getJson('/api/signalements/'.$nai->code)->assertOk()->json();
        $this->assertTrue($d['detail_masque']);
        $this->assertNull($d['texte']);
        $this->assertNull($d['relais']);
        $this->assertSame([], $d['messages']);
        $this->assertSame(0, JournalAcces::where('code_signalement', $nai->code)->count());   // rien de sensible montré : pas de journal

        $agent = $this->agir('etatcivil@jokkoo.test');
        $d = $this->getJson('/api/signalements/'.$nai->code)->assertOk()->json();
        $this->assertFalse($d['detail_masque']);
        $this->assertArrayHasKey('relais', $d);
        $j = JournalAcces::where('code_signalement', $nai->code)->get();
        $this->assertCount(1, $j);
        $this->assertSame($agent->id, $j[0]->user_id);
        $this->assertSame('consultation', $j[0]->action);

        // une panne n'est jamais journalisée
        $this->agir('secretaire@jokkoo.test');
        $pan = Signalement::where('type', 'PAN')->firstOrFail();
        $this->getJson('/api/signalements/'.$pan->code)->assertOk();
        $this->assertSame(0, JournalAcces::where('code_signalement', $pan->code)->count());
    }

    // ---------- statut ----------

    public function test_marquer_regle_puis_transitions_invalides(): void
    {
        $s = $this->creerPanne('forage');
        $u = $this->agir('forage@jokkoo.test');

        $r = $this->patchJson("/api/signalements/{$s->code}/statut", ['statut' => 'REGLE', 'commentaire' => 'Pompe remplacée'])->assertOk();
        $this->assertSame('REGLE', $r->json('statut'));
        $this->assertNotNull($r->json('date_reglement'));
        $h = collect($r->json('historique'))->last();
        $this->assertSame($u->email, $h['acteur']);
        $this->assertSame('RECU', $h['ancien_statut']);
        $this->assertSame('REGLE', $h['nouveau_statut']);

        // SMS de confirmation au relais
        $this->assertSame(1, DB::table('messages')->where('code_signalement', $s->code)->where('sens', 'sortant')
            ->where('telephone', $s->telephone)->where('texte', 'like', '%réglé%')->count());

        $x = $this->patchJson("/api/signalements/{$s->code}/statut", ['statut' => 'REGLE'])->assertStatus(422);
        $this->assertSame('TRANSITION_INVALIDE', $x->json('code'));
        $this->assertStringContainsString('REGLE → REGLE', $x->json('message'));

        $autre = $this->creerPanne('forage');
        $this->patchJson("/api/signalements/{$autre->code}/statut", ['statut' => 'RAPPELE'])->assertStatus(422)->assertJson(['code' => 'TRANSITION_INVALIDE']);
        $this->patchJson("/api/signalements/{$autre->code}/statut", ['statut' => 'BIZARRE'])->assertStatus(422)->assertJson(['code' => 'VALIDATION']);
        $this->assertSame('RECU', Signalement::find($autre->code)->statut);
    }

    // ---------- affectation ----------

    public function test_affecter_reserve_aux_coordinateurs_et_regles_etat_civil(): void
    {
        $s = $this->creerPanne('forage');

        $this->agir('forage@jokkoo.test');
        $this->postJson("/api/signalements/{$s->code}/affecter", ['id_responsable' => 'RESP-02'])->assertStatus(403)->assertJson(['code' => 'INTERDIT']);

        $this->agir('secretaire@jokkoo.test');
        $r = $this->postJson("/api/signalements/{$s->code}/affecter", ['id_responsable' => 'RESP-02'])->assertOk();
        $this->assertSame('RESP-02', $r->json('id_responsable'));
        $this->assertSame(1, DB::table('messages')->where('code_signalement', $s->code)->where('telephone', '221000099002')->count());

        $this->postJson("/api/signalements/{$s->code}/affecter", ['id_responsable' => 'RESP-06'])->assertStatus(422)->assertJsonStructure(['erreurs' => ['id_responsable']]);
        $nai = Signalement::where('type', 'NAI')->firstOrFail();
        $this->postJson("/api/signalements/{$nai->code}/affecter", ['id_responsable' => 'RESP-01'])->assertStatus(422);
        $this->postJson("/api/signalements/{$s->code}/affecter", ['id_responsable' => 'RESP-99'])->assertStatus(422);
    }

    // ---------- doublons ----------

    public function test_lier_et_delier_un_doublon(): void
    {
        config(['jokkoo.doublon_auto' => false]);   // ici on teste le rattachement MANUEL
        $parent = $this->creerPanne('forage');
        $enfant = $this->creerPanne('forage');
        $autreVillage = $this->creerPanne('forage', 'NDG-02');
        $lampadaire = $this->creerPanne('lampadaire');

        $this->agir('technique@jokkoo.test');
        $r = $this->postJson("/api/signalements/{$enfant->code}/lier", ['code_parent' => $parent->code])->assertOk();
        $this->assertSame($parent->code, $r->json('liens.parent.code'));
        $this->assertSame('regle', $r->json('liens.parent.methode'));
        $this->assertSame(2, Signalement::find($parent->code)->nb_signalements);
        $p = $this->getJson("/api/signalements/{$parent->code}")->json();
        $this->assertSame($enfant->code, $p['liens']['enfants'][0]['code']);
        $this->assertSame(2, $p['nb_signalements']);

        // refus : déjà rattaché, autre village, autre équipement, lui-même
        $this->postJson("/api/signalements/{$enfant->code}/lier", ['code_parent' => $parent->code])->assertStatus(422)->assertJsonStructure(['erreurs' => ['code_parent']]);
        $this->postJson("/api/signalements/{$autreVillage->code}/lier", ['code_parent' => $parent->code])->assertStatus(422);
        $this->postJson("/api/signalements/{$lampadaire->code}/lier", ['code_parent' => $parent->code])->assertStatus(422);
        $this->postJson("/api/signalements/{$parent->code}/lier", ['code_parent' => $parent->code])->assertStatus(422);

        $r = $this->postJson("/api/signalements/{$enfant->code}/delier")->assertOk();
        $this->assertNull($r->json('liens.parent'));
        $this->assertSame(1, Signalement::find($parent->code)->nb_signalements);
        $this->postJson("/api/signalements/{$enfant->code}/delier")->assertStatus(422);   // plus rattaché
    }

    // ---------- à vérifier ----------

    public function test_a_verifier_lister_valider_et_rejeter(): void
    {
        $this->iaIncertaine();
        $relais = Relais::findOrFail('R-001');
        $this->sms($relais->telephone, 'Lii dafa metti')->assertOk();
        $this->sms($relais->telephone, 'Xam naa dara')->assertOk();
        $this->sms('22100999999', 'Forage en panne chez nous')->assertOk();   // numéro inconnu

        $this->agir('forage@jokkoo.test');
        $this->getJson('/api/a-verifier')->assertStatus(403)->assertJson(['code' => 'INTERDIT']);

        $this->agir('secretaire@jokkoo.test');
        $liste = $this->getJson('/api/a-verifier')->assertOk();
        $this->assertSame(3, $liste->json('meta.total'));
        $items = collect($liste->json('data'));
        $connu = $items->firstWhere('texte', 'Lii dafa metti');
        $inconnu = $items->firstWhere('raison', 'NUMERO_INCONNU');
        $this->assertSame('CONFIANCE_FAIBLE', $connu['raison']);
        $this->assertSame('NDG-01', $connu['code_village']);
        $this->assertSame('AUTRE', $connu['analyse']['intention']);
        $this->assertNull($inconnu['code_village']);
        $this->assertNull($inconnu['analyse']);

        // valider : le dossier est créé par l'agent, la correction est enregistrée
        $r = $this->postJson("/api/a-verifier/{$connu['id']}/valider", ['type' => 'PAN', 'equipement' => 'lampadaire', 'commentaire' => 'Lampadaire éteint'])->assertStatus(201);
        $this->assertSame('AGENT', $r->json('lu_par'));
        $this->assertSame('lampadaire', $r->json('equipement'));
        $this->assertSame('NDG-01', $r->json('code_village'));
        $this->assertSame('Lii dafa metti', $r->json('texte'));
        $code = $r->json('code');
        $this->assertSame('valide', MessageAVerifier::findOrFail($connu['id'])->statut);
        $this->assertSame($code, MessageAVerifier::findOrFail($connu['id'])->code_signalement);
        $a = AnalyseIa::where('id_message', $connu['id'])->firstOrFail();
        $this->assertSame('valide', $a->correction_humaine['decision']);
        $this->assertSame('lampadaire', $a->correction_humaine['equipement']);
        $this->postJson("/api/a-verifier/{$connu['id']}/valider", ['type' => 'PAN', 'equipement' => 'forage'])->assertStatus(422);   // déjà traité

        // numéro inconnu : le village est obligatoire
        $this->postJson("/api/a-verifier/{$inconnu['id']}/valider", ['type' => 'PAN', 'equipement' => 'forage'])->assertStatus(422)->assertJsonStructure(['erreurs' => ['code_village']]);
        $this->postJson("/api/a-verifier/{$inconnu['id']}/valider", ['type' => 'PAN'])->assertStatus(422)->assertJsonStructure(['erreurs' => ['equipement']]);
        $r = $this->postJson("/api/a-verifier/{$inconnu['id']}/valider", ['type' => 'PAN', 'equipement' => 'forage', 'code_village' => 'NDG-05'])->assertStatus(201);
        $this->assertSame('NDG-05', $r->json('code_village'));
        $this->assertFalse($r->json('relais_verifie'));

        // rejeter
        $reste = collect($this->getJson('/api/a-verifier')->json('data'))->first();
        $this->postJson("/api/a-verifier/{$reste['id']}/rejeter", ['commentaire' => 'Spam'])->assertNoContent();
        $this->assertSame('rejete', MessageAVerifier::findOrFail($reste['id'])->statut);
        $this->assertSame('rejete', AnalyseIa::where('id_message', $reste['id'])->firstOrFail()->correction_humaine['decision']);
        $this->assertSame(0, $this->getJson('/api/a-verifier')->json('meta.total'));
        $this->postJson('/api/a-verifier/999999/rejeter')->assertStatus(404);
    }

    // ---------- statistiques ----------

    public function test_stats_mensuelles_et_perimetre(): void
    {
        $this->agir('secretaire@jokkoo.test');
        $debut = '2026-11-01 00:00:00';
        $fin = '2026-12-01 00:00:00';
        $attendu = DB::table('signalements')->where('date_reception', '>=', $debut)->where('date_reception', '<', $fin);

        $r = $this->getJson('/api/stats/mensuel?mois=2026-11')->assertOk();
        $this->assertSame('2026-11', $r->json('mois'));
        $this->assertSame((clone $attendu)->count(), $r->json('total_signalements'));
        $this->assertSame((clone $attendu)->where('statut', 'REGLE')->count(), $r->json('dossiers_regles'));
        $this->assertSame((clone $attendu)->where('type', 'NAI')->count(), $r->json('pre_declarations_transmises.naissances'));
        $this->assertSame((clone $attendu)->where('type', 'DEC')->count(), $r->json('pre_declarations_transmises.deces'));
        $this->assertSame((clone $attendu)->where('type', 'PAN')->count(), array_sum(array_column($r->json('pannes_par_village'), 'pannes')));
        $this->assertSame((clone $attendu)->count(), array_sum(array_column($r->json('delais_moyens'), 'recus')));
        $this->assertArrayHasKey('delai_moyen_jours', $r->json('delais_moyens.0'));

        $this->agir('forage@jokkoo.test');
        $r = $this->getJson('/api/stats/mensuel?mois=2026-11')->assertOk();
        $this->assertSame((clone $attendu)->where('id_responsable', 'RESP-01')->count(), $r->json('total_signalements'));
        $this->assertSame(0, $r->json('pre_declarations_transmises.naissances'));   // hors de son périmètre

        $this->getJson('/api/stats/mensuel?mois=2026-13')->assertStatus(422)->assertJson(['code' => 'VALIDATION']);
        $this->getJson('/api/stats/mensuel')->assertStatus(422);
    }

    // ---------- carte ----------

    public function test_carte_villages_commune_et_couleur_verte(): void
    {
        $this->agir('secretaire@jokkoo.test');
        $r = $this->getJson('/api/map/villages')->assertOk();
        $this->assertSame('FeatureCollection', $r->json('type'));
        $this->assertCount(58, $r->json('features'));
        $f = $r->json('features.0');
        $this->assertCount(2, $f['geometry']['coordinates']);
        $this->assertLessThan(0, $f['geometry']['coordinates'][0]);   // longitude d'abord (Sénégal : négative)
        $this->assertGreaterThan(0, $f['geometry']['coordinates'][1]);
        foreach (['code', 'numero_ussd', 'nom', 'couleur', 'pannes_en_cours', 'etat_civil_a_traiter', 'dossiers_ouverts'] as $k) {
            $this->assertArrayHasKey($k, $f['properties']);
        }

        // un village "gris" devient "rouge" avec une panne, puis "vert" une fois réglée
        $gris = collect($r->json('features'))->first(fn ($x) => $x['properties']['couleur'] === 'gris');
        $this->assertNotNull($gris, 'Il faut au moins un village gris dans la base de démo');
        $code = $gris['properties']['code'];
        $couleur = fn () => collect($this->getJson('/api/map/villages')->json('features'))->firstWhere('properties.code', $code)['properties']['couleur'];

        $s = $this->creerPanne('forage', $code);
        $this->assertSame('rouge', $couleur());
        $this->patchJson("/api/signalements/{$s->code}/statut", ['statut' => 'REGLE'])->assertOk();
        $this->assertSame('vert', $couleur());

        $c = $this->getJson('/api/map/commune')->assertOk();
        $this->assertSame('Feature', $c->json('type'));
        $this->assertSame('MultiPolygon', $c->json('geometry.type'));
    }

    // ---------- référentiels et administration ----------

    public function test_referentiels_en_lecture(): void
    {
        $this->agir('forage@jokkoo.test');
        $this->assertCount(58, $this->getJson('/api/villages')->assertOk()->json('data'));
        $this->assertSame('NDG-01', $this->getJson('/api/villages')->json('data.0.code'));
        $this->assertCount(2, $this->getJson('/api/relais?village=NDG-01')->assertOk()->json('data'));
        $this->assertTrue($this->getJson('/api/relais?village=NDG-01')->json('data.0.actif'));
        $this->assertCount(7, $this->getJson('/api/responsables')->assertOk()->json('data'));

        $t = $this->getJson('/api/types')->assertOk();
        $t->assertJsonStructure(['types_signalement', 'types_panne', 'statuts', 'canaux']);
        $this->assertSame(['RECU', 'RAPPELE', 'REMONTE', 'REGLE'], array_column($t->json('statuts'), 'code'));
    }

    public function test_administration_des_relais_reservee_a_ladmin(): void
    {
        $corps = ['nom_relais' => 'Relais test', 'role' => 'relais_sante', 'code_village' => 'NDG-01', 'telephone' => '+221 00 000 999'];

        $this->agir('secretaire@jokkoo.test');
        $this->postJson('/api/relais', $corps)->assertStatus(403)->assertJson(['code' => 'INTERDIT']);

        $this->agir('admin@jokkoo.test');
        $r = $this->postJson('/api/relais', $corps)->assertStatus(201);
        $this->assertSame('R-117', $r->json('id_relais'));
        $this->assertSame('22100000999', $r->json('telephone'));
        $this->assertTrue($r->json('actif'));
        $this->assertSame('oui', DB::table('relais')->where('id_relais', 'R-117')->value('actif'));

        $this->postJson('/api/relais', $corps)->assertStatus(422)->assertJsonStructure(['erreurs' => ['telephone']]);   // doublon
        $this->postJson('/api/relais', ['nom_relais' => 'x'])->assertStatus(422);

        $this->patchJson('/api/relais/R-117', ['actif' => false])->assertOk()->assertJson(['actif' => false]);
        $this->assertSame('non', DB::table('relais')->where('id_relais', 'R-117')->value('actif'));
        $this->patchJson('/api/relais/R-999', ['actif' => false])->assertStatus(404);

        $this->deleteJson('/api/relais/R-117')->assertNoContent();
        $this->deleteJson('/api/relais/R-012')->assertStatus(422);   // référencé par P-0001
    }

    public function test_administration_des_responsables(): void
    {
        $this->agir('admin@jokkoo.test');

        $this->patchJson('/api/responsables/RESP-01', ['nom' => 'Mamadou Test'])->assertOk()->assertJson(['nom' => 'Mamadou Test']);
        $r = $this->postJson('/api/responsables', [
            'recoit' => 'autre', 'fonction' => 'Test', 'structure' => 'Mairie', 'nom' => 'Nouveau', 'telephone' => '221000099099',
        ])->assertStatus(201);
        $this->assertSame('RESP-08', $r->json('id_responsable'));

        $this->deleteJson('/api/responsables/RESP-01')->assertStatus(422);        // encore utilisé
        $this->deleteJson('/api/responsables/RESP-08')->assertNoContent();
        $this->deleteJson('/api/responsables/RESP-08')->assertStatus(404);
    }
}
