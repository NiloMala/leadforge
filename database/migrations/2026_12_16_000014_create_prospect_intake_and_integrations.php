<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('instagram', 190)->nullable()->after('website');
        });

        // Tokens de API de integracoes (ex.: Muse). O segredo fica so no Sanctum (hash); aqui ficam os metadados.
        Schema::create('api_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // usuario tecnico, papel "prospector"
            $table->unsignedBigInteger('token_id')->nullable();                    // personal_access_tokens.id
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->index(['workspace_id', 'revoked_at']);
        });

        // O que o agente informou sobre cada empresa em cada campanha. Texto do agente, NAO observacao do sistema.
        Schema::create('prospect_intakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('integration_id')->nullable();
            $table->string('origin', 40);
            $table->string('campaign', 190);
            $table->text('diagnosis')->nullable();
            $table->text('opportunity')->nullable();
            $table->text('suggested_message')->nullable();
            $table->unsignedTinyInteger('external_score')->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['workspace_id', 'company_id', 'campaign']);
            $table->index(['workspace_id', 'campaign']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_intakes');
        Schema::dropIfExists('api_integrations');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('instagram');
        });
    }
};
