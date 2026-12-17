<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Signalement;
use App\Models\User;
use Database\Seeders\UtilisateursDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoResetTest extends TestCase
{
    use DatabaseTransactions;

    public function test_demo_reset_recharge_et_decale_les_dates(): void
    {
        Message::create(['telephone' => '22100000101', 'sens' => 'entrant', 'texte' => 'test']);

        $this->assertSame(0, Artisan::call('demo:reset'));

        $this->assertSame(48, Signalement::count());
        $this->assertSame(0, Message::count());

        // La date la plus récente tombe ~1 h avant maintenant
        $max = DB::selectOne('select greatest(max(date_reception), max(date_rappel), max(date_remontee), max(date_reglement)) as m from signalements')->m;
        $this->assertEqualsWithDelta(60, now()->diffInMinutes(\Carbon\Carbon::parse($max), true), 3);

        // Les écarts sont conservés : rappel = réception + 2 jours pour P-0001
        $p = Signalement::find('P-0001');
        $this->assertSame(2 * 86400, $p->date_rappel->timestamp - $p->date_reception->timestamp);
    }

    public function test_demo_reset_refuse_en_prod(): void
    {
        config(['jokkoo.mode' => 'prod']);
        $this->assertSame(1, Artisan::call('demo:reset'));
        $this->assertSame(48, Signalement::count());   // rien n'a été touché
    }

    public function test_seeder_cree_un_compte_par_role_sans_doublon(): void
    {
        $this->seed(UtilisateursDemoSeeder::class);
        $this->seed(UtilisateursDemoSeeder::class);

        $this->assertSame(5, User::whereIn('email', [
            'admin@jokkoo.test', 'secretaire@jokkoo.test', 'etatcivil@jokkoo.test',
            'forage@jokkoo.test', 'technique@jokkoo.test',
        ])->count());
        $roles = User::pluck('role')->sort()->values()->all();
        $attendus = User::ROLES;
        sort($attendus);
        $this->assertSame($attendus, $roles);   // un compte par rôle
    }
}
