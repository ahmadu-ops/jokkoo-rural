<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEULE modification d'une table fournie (nécessité : le SQL fourni n'a pas ces informations).
 *  - relais_verifie    : false = numéro inconnu, village déclaré par l'expéditeur (contrat API : relais_verifie)
 *  - message_vocal_ref : référence du fichier audio laissé par APPEL (contrat API : message_vocal = ref non nulle)
 * Les 48 dossiers de démo prennent les valeurs par défaut (relais vérifié, pas de message vocal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signalements', function (Blueprint $table) {
            $table->boolean('relais_verifie')->default(true);
            $table->text('message_vocal_ref')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('signalements', function (Blueprint $table) {
            $table->dropColumn(['relais_verifie', 'message_vocal_ref']);
        });
    }
};
