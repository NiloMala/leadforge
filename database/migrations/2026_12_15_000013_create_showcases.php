<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Apresentacao comercial (mini-landing por empresa + produto) com link rastreavel.
        Schema::create('showcases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('product_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Token em claro de proposito: e um link de marketing (sem dados sensiveis) que o usuario precisa recopiar.
            $table->string('token', 40)->unique();
            $table->string('title', 190);
            $table->text('intro')->nullable();               // paragrafo de abertura (pode vir da IA)
            $table->string('intro_source', 12)->default('template'); // template | ai
            $table->string('sender_phone', 20)->nullable();  // WhatsApp do vendedor para o botao da pagina
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('total_seconds')->default(0);
            $table->unsignedTinyInteger('max_scroll')->default(0);
            $table->unsignedInteger('cta_clicks')->default(0);
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->unique(['workspace_id', 'company_id', 'product_id']);
            $table->index(['workspace_id', 'last_viewed_at']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });

        // Uma linha por abertura (visitante + janela de 30 min); o tempo vem dos "batimentos" da pagina.
        Schema::create('showcase_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('showcase_id');
            $table->char('public_id', 24)->unique();         // devolvido a pagina para ela enviar os batimentos
            $table->char('viewer_hash', 64);
            $table->string('user_agent', 160)->nullable();
            $table->string('referrer', 190)->nullable();
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedTinyInteger('max_scroll')->default(0);
            $table->boolean('cta_clicked')->default(false);
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');

            $table->index(['workspace_id', 'showcase_id']);
            $table->foreign(['workspace_id', 'showcase_id'])
                ->references(['workspace_id', 'id'])->on('showcases')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showcase_views');
        Schema::dropIfExists('showcases');
    }
};
