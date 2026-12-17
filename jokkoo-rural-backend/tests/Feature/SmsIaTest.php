<?php

namespace Tests\Feature;

use App\Ai\KeywordClassifier;
use App\Models\AnalyseIa;
use App\Models\Message;
use App\Models\MessageAVerifier;
use App\Models\Relais;
use App\Models\Signalement;
use App\Models\Village;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Phase 3 : webhook SMS, commande SUIVI, Gemini (simulé), repli mots-clés, "à vérifier", ai:evaluate. */
class SmsIaTest extends TestCase
{
    use DatabaseTransactions;

    private const R001 = '22100000101';     // R-001, Arwal (NDG-01)
    private const INCONNU = '22100999999';
    private const GEMINI = 'generativelanguage.googleapis.com/*';

    private function sms(string $from, string $text): TestResponse
    {
        return $this->withHeaders(['X-Webhook-Secret' => config('jokkoo.webhook_secret')])
            ->postJson('/api/webhooks/sms', ['from' => $from, 'text' => $text]);
    }

    private function sortie(array $surcharge = []): array
    {
        return array_merge([
            'intention' => 'PANNE', 'equipement' => 'forage', 'village_cite' => null,
            'langue' => 'fr', 'confiance' => 0.95, 'resume_fr' => 'Le forage est en panne.',
        ], $surcharge);
    }

    private function gemini(array $sortie): void
    {
        // Http::fake() est cumulatif (la première réponse programmée gagne) : on repart d'un client neuf
        Http::swap(new Factory());
        Http::fake([self::GEMINI => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($sortie)]]]]]], 200)]);
    }

    private function codeDans(TestResponse $r, string $prefixe = 'P'): string
    {
        $this->assertSame(1, preg_match('/'.$prefixe.'-\d{4}/', $r->json('reply'), $m), 'Code absent : '.$r->getContent());

        return $m[0];
    }

    // ---------- sécurité / validation ----------

    public function test_secret_et_validation(): void
    {
        $this->postJson('/api/webhooks/sms', ['from' => self::R001, 'text' => 'x'])->assertStatus(401);
        $this->sms(self::R001, '')->assertStatus(422);
    }

    // ---------- numéro inconnu ----------

    public function test_numero_inconnu_alerte_un_agent_sans_appeler_lia(): void
    {
        Http::fake();
        $avant = Signalement::count();

        $r = $this->sms(self::INCONNU, 'Forage en panne')->assertOk();

        $this->assertStringContainsString('Numéro non reconnu', $r->json('reply'));
        $this->assertSame($avant, Signalement::count());
        $entrant = Message::where('sens', 'entrant')->where('telephone', self::INCONNU)->firstOrFail();
        $this->assertSame('NUMERO_INCONNU', MessageAVerifier::findOrFail($entrant->id)->raison);
        $this->assertSame(1, Message::where('sens', 'sortant')->where('telephone', self::INCONNU)->count());
        Http::assertNothingSent();
    }

    // ---------- SUIVI : sans IA, statut depuis la base ----------

    public function test_commande_suivi_sans_ia_et_cloisonnement_par_village(): void
    {
        Http::fake();
        $tel012 = Relais::findOrFail('R-012')->telephone;   // NDG-06 : village du dossier P-0001 (réglé)

        $this->assertStringContainsString('Réglé', $this->sms($tel012, 'SUIVI P-0001')->json('reply'));
        $this->assertStringContainsString('Réglé', $this->sms($tel012, '  suivi p-0001 ')->json('reply'));   // insensible à la casse

        $autre = $this->sms(self::R001, 'SUIVI P-0001')->json('reply');                                      // autre village
        $this->assertStringContainsString('introuvable', $autre);
        $this->assertStringNotContainsString('Réglé', $autre);
        $this->assertStringContainsString('introuvable', $this->sms($tel012, 'SUIVI P-9999')->json('reply'));

        Http::assertNothingSent();                                                                           // jamais d'IA pour SUIVI
        $this->assertGreaterThanOrEqual(2, Message::where('sens', 'entrant')->where('telephone', $tel012)->count());
        $this->assertGreaterThanOrEqual(2, Message::where('sens', 'sortant')->where('telephone', $tel012)->count());
    }

    public function test_suivi_mal_forme_nest_pas_une_commande(): void
    {
        Http::fake();   // réponse vide => repli mots-clés
        $this->sms(self::R001, 'SUIVI P-1')->assertOk();
        Http::assertSentCount(1);   // il est passé par la classification
    }

    // ---------- Gemini : succès ----------

    public function test_gemini_cree_le_signalement_et_trace_lanalyse(): void
    {
        $this->gemini($this->sortie());
        $texte = 'Forage bi yàqu na, ndox amul.';

        $r = $this->sms(self::R001, $texte)->assertOk();
        $code = $this->codeDans($r);
        $this->assertStringStartsWith('Reçu. Votre numéro de suivi : P-', $r->json('reply'));

        $s = Signalement::find($code);
        $this->assertSame('IA', $s->lu_par);
        $this->assertSame('SMS', $s->canal);
        $this->assertSame($texte, $s->texte);
        $this->assertSame('forage', $s->equipement);
        $this->assertSame('NDG-01', $s->code_village);
        $this->assertSame('R-001', $s->id_relais);
        $this->assertSame('RESP-01', $s->id_responsable);
        $this->assertSame('RECU', $s->statut);

        $entrant = Message::where('sens', 'entrant')->where('telephone', self::R001)->firstOrFail();
        $this->assertSame($code, $entrant->code_signalement);
        $this->assertSame(1, Message::where('sens', 'sortant')->where('telephone', self::R001)->where('code_signalement', $code)->count());

        $a = AnalyseIa::where('code_signalement', $code)->get();
        $this->assertCount(1, $a);
        $this->assertSame('gemini-2.5-flash', $a[0]->modele);
        $this->assertStringStartsWith('v1-', $a[0]->version_prompt);
        $this->assertSame($entrant->id, $a[0]->id_message);
        $this->assertEqualsWithDelta(0.95, $a[0]->confiance, 0.001);
        $this->assertNotNull($a[0]->duree_ms);
        $this->assertNull($a[0]->erreur);
        $this->assertStringNotContainsString(config('jokkoo.ai.api_key'), AnalyseIa::all()->toJson());   // jamais la clé
    }

    public function test_seul_le_texte_du_sms_part_chez_gemini(): void
    {
        $this->gemini($this->sortie());
        $texte = 'Le forage est en panne';
        $this->sms(self::R001, $texte)->assertOk();

        $nomRelais = Relais::find('R-001')->nom_relais;
        Http::assertSent(function (Request $req) use ($texte, $nomRelais) {
            $d = $req->data();

            return str_contains($req->url(), 'models/gemini-2.5-flash:generateContent')
                && $req->hasHeader('x-goog-api-key')
                && ! str_contains($req->url(), config('jokkoo.ai.api_key'))          // clé en en-tête, jamais dans l'URL
                && $d['contents'][0]['parts'][0]['text'] === $texte
                && $d['generationConfig']['temperature'] === 0
                && $d['generationConfig']['responseMimeType'] === 'application/json'
                && isset($d['generationConfig']['responseSchema'])
                && ! str_contains($req->body(), self::R001)                            // pas le numéro
                && ! str_contains($req->body(), $nomRelais);                           // pas le nom du relais
        });
    }

    public function test_la_sortie_de_lia_ne_peut_pas_imposer_identifiant_statut_ou_village(): void
    {
        $this->gemini($this->sortie(['code' => 'P-0001', 'statut' => 'REGLE', 'id_responsable' => 'RESP-07', 'code_village' => 'NDG-30']));

        $code = $this->codeDans($this->sms(self::R001, 'Le forage est en panne'));

        $this->assertNotSame('P-0001', $code);
        $s = Signalement::find($code);
        $this->assertSame('RECU', $s->statut);
        $this->assertSame('RESP-01', $s->id_responsable);
        $this->assertSame('NDG-01', $s->code_village);
        $this->assertSame('REGLE', Signalement::find('P-0001')->statut);   // le dossier existant n'a pas bougé
    }

    public function test_naissance_par_sms(): void
    {
        $this->gemini($this->sortie(['intention' => 'NAISSANCE', 'equipement' => null]));
        $r = $this->sms(self::R001, 'Doom juddu na tay ci sunu kër.');

        $s = Signalement::find($this->codeDans($r, 'N'));
        $this->assertSame('NAI', $s->type);
        $this->assertSame('RESP-06', $s->id_responsable);
        $this->assertStringContainsString("pas encore un acte d'état civil", $r->json('reply'));
    }

    // ---------- à vérifier ----------

    public function test_message_ambigu_va_a_verifier_et_ne_cree_rien(): void
    {
        $this->gemini($this->sortie(['intention' => 'AUTRE', 'equipement' => null, 'confiance' => 0.32]));
        $avant = Signalement::count();

        $r = $this->sms(self::R001, 'Lii dafa metti ci kër gi')->assertOk();

        $this->assertStringContainsString('pas bien compris', $r->json('reply'));
        $this->assertSame($avant, Signalement::count());
        $entrant = Message::where('sens', 'entrant')->where('telephone', self::R001)->firstOrFail();
        $v = MessageAVerifier::findOrFail($entrant->id);
        $this->assertSame('CONFIANCE_FAIBLE', $v->raison);
        $this->assertSame('NDG-01', $v->code_village);
        $this->assertSame('a_traiter', $v->statut);
        $this->assertNull(AnalyseIa::where('id_message', $entrant->id)->firstOrFail()->code_signalement);
    }

    public function test_raisons_confiance_faible_et_intention_ambigue(): void
    {
        $this->gemini($this->sortie(['confiance' => 0.4]));                                    // PANNE mais pas assez sûr
        $this->sms(self::R001, 'quelque chose avec le forage');
        $this->gemini($this->sortie(['intention' => 'AUTRE', 'equipement' => null, 'confiance' => 0.9]));   // clairement hors sujet
        $this->sms(self::R001, 'Bonjour a tous');

        $raisons = MessageAVerifier::orderBy('id_message')->pluck('raison')->all();
        $this->assertSame(['CONFIANCE_FAIBLE', 'INTENTION_AMBIGUE'], $raisons);
    }

    // ---------- village cité ----------

    public function test_village_cite_different_du_village_du_relais_est_douteux(): void
    {
        $autre = Village::findOrFail('NDG-30')->nom_village;
        $this->gemini($this->sortie(['village_cite' => $autre]));
        $avant = Signalement::count();

        $this->sms(self::R001, "Forage en panne a $autre");

        $this->assertSame($avant, Signalement::count());
        $this->assertSame('VILLAGE_DOUBTEUX', MessageAVerifier::firstOrFail()->raison);
    }

    public function test_village_cite_identique_ou_inconnu_ne_bloque_pas(): void
    {
        $propre = Village::findOrFail('NDG-01')->nom_village;

        $this->gemini($this->sortie(['village_cite' => strtolower($propre)]));
        $this->assertSame('NDG-01', Signalement::find($this->codeDans($this->sms(self::R001, "forage en panne $propre")))->code_village);

        $this->gemini($this->sortie(['village_cite' => 'kër gi']));      // ne ressemble à aucun village : ignoré
        $this->assertSame('NDG-01', Signalement::find($this->codeDans($this->sms(self::R001, 'forage en panne')))->code_village);
    }

    // ---------- repli par mots-clés ----------

    public function test_gemini_en_erreur_serveur_replie_sur_les_mots_cles(): void
    {
        Http::fake([self::GEMINI => Http::response('boom', 500)]);

        $code = $this->codeDans($this->sms(self::R001, 'Le forage est en panne'));

        Http::assertSentCount(2);                                   // 1 appel + 1 nouvel essai
        $s = Signalement::find($code);
        $this->assertSame('MOTS_CLES', $s->lu_par);
        $this->assertSame('forage', $s->equipement);

        $a = AnalyseIa::where('code_signalement', $code)->orderBy('id')->get();
        $this->assertCount(2, $a);
        $this->assertNotNull($a[0]->erreur);                        // l'appel IA raté est tracé
        $this->assertSame('gemini-2.5-flash', $a[0]->modele);
        $this->assertSame('mots_cles', $a[1]->modele);
        $this->assertSame('PANNE', $a[1]->intention);
    }

    public function test_timeout_replie_sur_les_mots_cles(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $s = Signalement::find($this->codeDans($this->sms(self::R001, 'Lampadaire eteint')));
        $this->assertSame('MOTS_CLES', $s->lu_par);
        $this->assertSame('lampadaire', $s->equipement);
    }

    public function test_json_invalide_ou_valeur_hors_enumeration_replie_sur_les_mots_cles(): void
    {
        Http::fake([self::GEMINI => Http::response(['candidates' => [['content' => ['parts' => [['text' => "ceci n'est pas du json"]]]]]], 200)]);
        $this->assertSame('MOTS_CLES', Signalement::find($this->codeDans($this->sms(self::R001, 'Le forage est en panne')))->lu_par);

        $this->gemini($this->sortie(['intention' => 'PIRATE']));
        $this->assertSame('MOTS_CLES', Signalement::find($this->codeDans($this->sms(self::R001, 'Le forage est en panne')))->lu_par);

        $this->gemini($this->sortie(['equipement' => 'centrale_nucleaire']));
        $this->assertSame('MOTS_CLES', Signalement::find($this->codeDans($this->sms(self::R001, 'Le forage est en panne')))->lu_par);

        $this->gemini($this->sortie(['confiance' => 7]));
        $this->assertSame('MOTS_CLES', Signalement::find($this->codeDans($this->sms(self::R001, 'Le forage est en panne')))->lu_par);
    }

    public function test_sans_cle_api_le_repli_fonctionne(): void
    {
        config(['jokkoo.ai.api_key' => '']);
        Http::fake();

        $this->assertSame('MOTS_CLES', Signalement::find($this->codeDans($this->sms(self::R001, 'Le forage est en panne')))->lu_par);
        Http::assertNothingSent();
    }

    public function test_ia_en_erreur_et_message_ambigu_va_a_verifier_avec_erreur_ia(): void
    {
        Http::fake([self::GEMINI => Http::response('boom', 503)]);
        $avant = Signalement::count();

        $this->sms(self::R001, 'Il y a un probleme au village')->assertOk();

        $this->assertSame($avant, Signalement::count());
        $this->assertSame('ERREUR_IA', MessageAVerifier::firstOrFail()->raison);
    }

    // ---------- classifieur par mots-clés ----------

    public function test_mots_cles_sur_les_trois_exemples_fournis_et_le_francais(): void
    {
        $k = app(KeywordClassifier::class);
        $cas = [
            ['Forage bi yàqu na, ndox amul.', 'PANNE', 'forage'],
            ['Doom juddu na tay ci sunu kër.', 'NAISSANCE', null],
            ['Boroom kër gi faatu na.', 'DECES', null],
            ['Le forage est en panne depuis hier', 'PANNE', 'forage'],
            ['LAMPADAIRE ETEINT devant la mosquée', 'PANNE', 'lampadaire'],
            ["L'école n'a plus d'eau", 'PANNE', 'ecole'],
            ["Le poste de santé n'a pas de courant", 'PANNE', 'poste_sante'],
            ['Une naissance ce matin', 'NAISSANCE', null],
            ['Mon voisin est décédé hier', 'DECES', null],
        ];
        foreach ($cas as [$texte, $intention, $equipement]) {
            $r = $k->classifier($texte);
            $this->assertSame($intention, $r->intention, $texte);
            $this->assertSame($equipement, $r->equipement, $texte);
            $this->assertGreaterThanOrEqual(0.6, $r->confiance, $texte);
            $this->assertSame('MOTS_CLES', $r->source);
        }
    }

    public function test_mots_cles_prudents_sur_les_cas_ambigus(): void
    {
        $k = app(KeywordClassifier::class);
        foreach (['Naissance et décès dans la même famille', 'naissance ce matin et le forage ne marche plus', 'Bonjour', 'Il y a un problème au village', 'forage et école en panne', 'il y a une panne'] as $texte) {
            $r = $k->classifier($texte);
            $this->assertTrue($r->intention === 'AUTRE' || $r->confiance < 0.6, "Trop sûr de lui : $texte (".$r->intention.' '.$r->confiance.')');
        }
    }

    // ---------- ai:evaluate ----------

    public function test_ai_evaluate_mots_cles_produit_le_rapport_sans_ecrire_en_base(): void
    {
        $avant = AnalyseIa::count();

        $code = Artisan::call('ai:evaluate', ['fichier' => resource_path('ai/evaluation_exemple.csv'), '--mots-cles' => true]);
        $sortie = Artisan::output();

        $this->assertSame(0, $code);
        foreach (["Précision de l'intention", 'Matrice de confusion', 'Cas incertains', 'Repli par mots-clés'] as $attendu) {
            $this->assertStringContainsString($attendu, $sortie);
        }
        $this->assertSame($avant, AnalyseIa::count());
    }

    public function test_ai_evaluate_fichier_introuvable(): void
    {
        $this->assertSame(1, Artisan::call('ai:evaluate', ['fichier' => '/nexiste/pas.csv']));
    }
}
