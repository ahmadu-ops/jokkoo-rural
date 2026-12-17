<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Doublons : un signalement "enfant" rattaché à un signalement "parent" (règle, puis IA en phase 2 des doublons).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signalement_liens', function (Blueprint $table) {
            $table->id();
            $table->text('code_parent');
            $table->text('code_enfant')->unique();    // un enfant n'a qu'un parent
            $table->foreign('code_parent')->references('code')->on('signalements')->cascadeOnDelete();
            $table->foreign('code_enfant')->references('code')->on('signalements')->cascadeOnDelete();
            $table->string('methode');                // regle | ia
            $table->foreignId('confirme_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index('code_parent');
        });

        DB::statement("ALTER TABLE signalement_liens ADD CONSTRAINT signalement_liens_methode_check CHECK (methode IN ('regle','ia'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('signalement_liens');
    }
};
