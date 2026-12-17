<?php

namespace Tests\Feature;

use App\Models\Relais;
use App\Models\Signalement;
use App\Models\TypePanne;
use App\Models\Village;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 1 : la base fournie est chargée et les modèles Eloquent s'y adaptent.
 * (DatabaseTransactions, jamais RefreshDatabase : migrate:fresh détruirait les tables fournies.)
 */
class BaseChargeeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_donnees_fournies_presentes(): void
    {
        $this->assertSame(58, Village::count());
        $this->assertSame(116, Relais::count());
        $this->assertSame(48, Signalement::count());
        $this->assertSame(7, DB::table('responsables')->count());
        $this->assertSame(5, DB::table('types_panne')->count());
        $this->assertSame(4, DB::table('statuts')->count());
        $this->assertSame(3, DB::table('canaux')->count());
    }

    public function test_modeles_cles_texte_et_relations(): void
    {
        $this->assertSame('NDG-01', Relais::find('R-001')->village->code);
        $this->assertSame('RESP-01', TypePanne::find('FORAGE')->id_responsable);
        $this->assertSame('forage', TypePanne::find('FORAGE')->type_equipement);

        $s = Signalement::find('P-0001');
        $this->assertNotNull($s->village);
        $this->assertNotNull($s->relais);
        $this->assertNotNull($s->responsable);
        $this->assertNotNull($s->date_reception);   // cast datetime
    }

    public function test_geometrie_non_exposee_en_json(): void
    {
        $this->assertArrayNotHasKey('geom', Village::first()->toArray());
    }

    public function test_nouvelles_tables_et_extensions(): void
    {
        foreach (['users', 'historique_statuts', 'analyses_ia', 'sessions_menu', 'signalement_liens', 'messages_a_verifier'] as $t) {
            $this->assertTrue(Schema::hasTable($t), "Table manquante : $t");
        }
        foreach (['postgis', 'pg_trgm'] as $ext) {
            $this->assertNotNull(DB::selectOne('select 1 as ok from pg_extension where extname = ?', [$ext]), "Extension $ext absente");
        }
    }

    public function test_vue_carte_villages_donne_58_lignes(): void
    {
        $this->assertSame(58, DB::table('carte_villages')->count());
    }

    public function test_route_health(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJson(['status' => 'ok', 'villages' => 58]);
    }
}
