<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analyses_ia', function (Blueprint $table) {
            $table->id();
            $table->text('code_signalement')->nullable();
            $table->foreign('code_signalement')->references('code')->on('signalements')->nullOnDelete();
            // messages.id est un "serial" (integer) dans le SQL fourni.
            // Nullable : ai:evaluate analyse des textes sans message associé.
            $table->unsignedInteger('id_message')->nullable();
            $table->foreign('id_message')->references('id')->on('messages')->nullOnDelete();
            $table->string('modele');
            $table->string('version_prompt');
            $table->text('entree');                   // UNIQUEMENT le texte du SMS
            $table->jsonb('sortie_json')->nullable();
            $table->string('intention')->nullable();
            $table->string('equipement')->nullable();
            $table->decimal('confiance', 4, 3)->nullable();
            $table->jsonb('correction_humaine')->nullable();
            $table->text('erreur')->nullable();
            $table->unsignedInteger('duree_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('code_signalement');
            $table->index('id_message');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analyses_ia');
    }
};
