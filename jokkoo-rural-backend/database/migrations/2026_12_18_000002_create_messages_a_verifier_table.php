<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages SMS que le système n'a pas osé classer seul. AUCUN signalement n'est créé tant qu'un agent
 * n'a pas validé. L'analyse (intention, confiance...) est dans `analyses_ia` (lien par id_message).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages_a_verifier', function (Blueprint $table) {
            $table->unsignedInteger('id_message')->primary();   // = messages.id (le contrat API appelle ça "id")
            $table->foreign('id_message')->references('id')->on('messages')->cascadeOnDelete();
            $table->string('raison');
            $table->text('code_village')->nullable();            // village du relais (null si numéro inconnu)
            $table->foreign('code_village')->references('code')->on('villages')->nullOnDelete();
            $table->string('statut')->default('a_traiter');
            $table->text('code_signalement')->nullable();        // renseigné quand un agent valide
            $table->foreign('code_signalement')->references('code')->on('signalements')->nullOnDelete();
            $table->text('commentaire')->nullable();
            $table->foreignId('traite_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traite_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('statut');
        });

        DB::statement("ALTER TABLE messages_a_verifier ADD CONSTRAINT mav_raison_check CHECK (raison IN ('CONFIANCE_FAIBLE','INTENTION_AMBIGUE','NUMERO_INCONNU','VILLAGE_DOUBTEUX','ERREUR_IA'))");
        DB::statement("ALTER TABLE messages_a_verifier ADD CONSTRAINT mav_statut_check CHECK (statut IN ('a_traiter','valide','rejete'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_a_verifier');
    }
};
