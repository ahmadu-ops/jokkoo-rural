<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Un compte de démo par rôle (données fictives). Idempotent : peut être relancé sans doublon.
 * Désactivé quand JOKKOO_MODE=prod.
 */
class UtilisateursDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (config('jokkoo.mode') === 'prod') {
            $this->command?->warn('Mode prod : comptes de démo non créés.');
            return;
        }

        $comptes = [
            ['nom' => 'Admin Démo',            'email' => 'admin@jokkoo.test',      'role' => 'admin',            'id_responsable' => null],
            ['nom' => 'Secrétaire Démo',       'email' => 'secretaire@jokkoo.test', 'role' => 'secretaire',       'id_responsable' => 'RESP-07'],
            ['nom' => 'Agent état civil Démo', 'email' => 'etatcivil@jokkoo.test',  'role' => 'agent_etat_civil', 'id_responsable' => 'RESP-06'],
            ['nom' => 'Responsable forage Démo', 'email' => 'forage@jokkoo.test',   'role' => 'responsable',      'id_responsable' => 'RESP-01'],
            ['nom' => 'Agent technique Démo',  'email' => 'technique@jokkoo.test',  'role' => 'agent_technique',  'id_responsable' => null],
        ];

        foreach ($comptes as $compte) {
            User::updateOrCreate(
                ['email' => $compte['email']],
                $compte + ['password' => config('jokkoo.demo_password')]   // haché par le cast 'hashed'
            );
        }
    }
}
