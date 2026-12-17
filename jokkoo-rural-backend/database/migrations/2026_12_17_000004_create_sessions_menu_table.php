<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions_menu', function (Blueprint $table) {
            $table->string('id')->primary();          // sessionId (USSD) ou callId (APPEL)
            $table->string('canal');                  // USSD | APPEL
            $table->string('telephone');
            $table->string('etat');                   // état courant de la machine à états
            $table->jsonb('donnees')->default('{}');
            $table->timestamp('expire_at');           // expiration : 5 minutes
            $table->timestamps();
            $table->index('telephone');
            $table->index('expire_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions_menu');
    }
};
