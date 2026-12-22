<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Leads excluidos que nao devem voltar pelo agente, pela pesquisa ou pelo CSV. Guarda so o minimo para reconhecer.
        Schema::create('blocked_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 190);
            $table->string('city', 120)->nullable();
            $table->string('name_key', 190);             // nome normalizado
            $table->string('city_key', 120)->nullable(); // cidade normalizada
            $table->string('phone', 20)->nullable();
            $table->string('landline', 20)->nullable();
            $table->string('cnpj', 14)->nullable();
            $table->string('instagram', 190)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['workspace_id', 'phone']);
            $table->index(['workspace_id', 'landline']);
            $table->index(['workspace_id', 'name_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_leads');
    }
};
