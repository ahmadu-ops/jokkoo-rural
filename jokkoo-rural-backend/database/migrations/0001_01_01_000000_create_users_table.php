<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Remplace la migration "users" du squelette Laravel (agents de la mairie / responsables).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            // Lien vers la table fournie `responsables` (clé texte RESP-xx)
            $table->text('id_responsable')->nullable();
            $table->foreign('id_responsable')->references('id_responsable')->on('responsables')->nullOnDelete();
            $table->rememberToken();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin','secretaire','agent_etat_civil','responsable','agent_technique'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
