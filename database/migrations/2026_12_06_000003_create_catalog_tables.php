<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->string('kind', 20); // site | system | automation | service
            $table->text('description')->nullable();
            $table->json('segments')->nullable();
            $table->string('supplier', 120)->nullable();
            $table->string('sla', 120)->nullable();
            $table->unsignedBigInteger('direct_cost_cents')->nullable();
            $table->boolean('available')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->unique(['workspace_id', 'slug']);
            $table->unique(['workspace_id', 'id']); // alvo das FKs compostas
            $table->index(['workspace_id', 'available']);
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('kind', 20); // setup | recurring (mensal)
            $table->unsignedBigInteger('amount_cents');
            $table->string('currency', 3)->default('BRL');
            $table->timestamps();

            $table->unique(['product_id', 'kind']);
            $table->foreign(['workspace_id', 'product_id'])
                ->references(['workspace_id', 'id'])->on('products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('products');
    }
};
