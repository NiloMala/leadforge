<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 190);
            $table->string('legal_name', 190)->nullable();
            $table->string('cnpj', 14)->nullable();
            $table->string('category', 120)->nullable();
            $table->string('segment', 40)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('domain', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('neighborhood', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 2)->nullable();
            $table->decimal('rating', 2, 1)->nullable();
            $table->unsignedInteger('review_count')->nullable();
            $table->string('source', 40);                       // demo | csv_import | manual | <provider>
            $table->string('external_id', 120)->nullable();
            $table->string('status', 20)->default('new');        // new | qualified | disqualified
            $table->string('validation_state', 20)->default('unverified'); // unverified | verified
            $table->boolean('is_demo')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'domain']);
            $table->index(['workspace_id', 'phone']);
            $table->index(['workspace_id', 'cnpj']);
            $table->index(['workspace_id', 'source', 'external_id']);
            $table->index(['workspace_id', 'segment']);
            $table->index(['workspace_id', 'city']);
        });

        // Proveniencia e licenca por fonte (PRD secao 6): campos observados x declarados.
        Schema::create('company_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->string('provider', 40);
            $table->string('external_id', 120)->nullable();
            $table->string('data_origin', 20); // observed | declared
            $table->json('license')->nullable(); // nome, ttl_days, campos permitidos, armazenavel
            $table->json('payload')->nullable();
            $table->timestamp('fetched_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'provider', 'external_id']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });

        // Pesquisas (kind=search) e importacoes (kind=import) compartilham o mesmo ciclo de vida.
        Schema::create('searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10)->default('search'); // search | import
            $table->string('provider', 40);
            $table->json('filters')->nullable();
            $table->unsignedInteger('result_limit')->default(0);
            $table->unsignedInteger('estimated_credits')->default(0);
            $table->unsignedInteger('budget_credits')->nullable();
            $table->unsignedInteger('charged_credits')->default(0);
            $table->string('status', 20)->default('queued'); // queued | running | succeeded | failed | canceled
            $table->unsignedInteger('results_count')->default(0);
            $table->text('error')->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->unique(['workspace_id', 'idempotency_key']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('search_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('search_id');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('match_company_id')->nullable();
            $table->string('outcome', 10); // created | merged | review
            $table->json('payload')->nullable(); // linha normalizada (usada na resolucao de "review")
            $table->timestamps();

            $table->index(['workspace_id', 'search_id', 'outcome']);
            $table->foreign(['workspace_id', 'search_id'])
                ->references(['workspace_id', 'id'])->on('searches')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'match_company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['search_results', 'searches', 'company_sources', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
