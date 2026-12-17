<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Les référentiels (villages, relais, responsables, types, statuts, canaux) viennent du SQL fourni.
        // Ici : uniquement les comptes de démo.
        $this->call(UtilisateursDemoSeeder::class);
    }
}
