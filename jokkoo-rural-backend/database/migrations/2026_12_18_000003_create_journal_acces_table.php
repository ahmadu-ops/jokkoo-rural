<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'audit des accès aux dossiers d'état civil (naissances / décès) : qui, quoi, quand, d'où.
 * Pas de clé étrangère vers signalements : le journal doit survivre à une remise à zéro de la démo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_acces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('code_signalement');
            $table->string('action');                  // consultation | changement_statut | affectation | lien | delien | validation
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('code_signalement');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_acces');
    }
};
