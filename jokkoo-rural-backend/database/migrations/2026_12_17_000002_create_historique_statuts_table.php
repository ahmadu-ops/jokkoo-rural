<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historique_statuts', function (Blueprint $table) {
            $table->id();
            $table->text('code_signalement');
            $table->foreign('code_signalement')->references('code')->on('signalements')->cascadeOnDelete();
            $table->string('acteur');                 // email/id d'un user, 'systeme' ou 'relais'
            $table->string('action');                 // creation, rappel, escalade, changement_statut, affectation...
            $table->string('ancien_statut')->nullable();
            $table->string('nouveau_statut')->nullable();
            $table->text('commentaire')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('code_signalement');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historique_statuts');
    }
};
