<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipelines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
        });

        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('pipeline_id');
            $table->string('key', 40);
            $table->string('name', 80);
            $table->unsignedSmallInteger('position');
            $table->string('kind', 10)->default('open'); // open | won | lost
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->unique(['pipeline_id', 'key']);
            $table->foreign(['workspace_id', 'pipeline_id'])
                ->references(['workspace_id', 'id'])->on('pipelines')->cascadeOnDelete();
        });

        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('pipeline_id');
            $table->unsignedBigInteger('stage_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 190);
            $table->unsignedBigInteger('estimated_value_cents')->nullable();
            $table->unsignedTinyInteger('probability')->nullable(); // manual, 0-100
            $table->date('expected_close_date')->nullable();
            $table->string('source', 40)->nullable();
            $table->string('next_action', 190)->nullable();
            $table->string('status', 10)->default('open'); // open | won | lost
            $table->string('lost_reason', 190)->nullable();
            $table->timestamp('last_interaction_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'id']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'owner_id']);
            $table->index(['workspace_id', 'stage_id']);
            $table->index(['workspace_id', 'company_id', 'product_id', 'status']);
            $table->index(['workspace_id', 'created_at']);
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'pipeline_id'])
                ->references(['workspace_id', 'id'])->on('pipelines')->restrictOnDelete();
            $table->foreign(['workspace_id', 'stage_id'])
                ->references(['workspace_id', 'id'])->on('pipeline_stages')->restrictOnDelete();
            $table->foreign(['workspace_id', 'product_id'])
                ->references(['workspace_id', 'id'])->on('products')->restrictOnDelete();
        });

        Schema::create('opportunity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('opportunity_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40); // created | stage_changed | note_added | updated
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['workspace_id', 'opportunity_id', 'created_at']);
            $table->foreign(['workspace_id', 'opportunity_id'])
                ->references(['workspace_id', 'id'])->on('opportunities')->cascadeOnDelete();
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('opportunity_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['workspace_id', 'opportunity_id']);
            $table->foreign(['workspace_id', 'opportunity_id'])
                ->references(['workspace_id', 'id'])->on('opportunities')->cascadeOnDelete();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('opportunity_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 190);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'assigned_to']);
            $table->index(['workspace_id', 'due_at']);
            $table->foreign(['workspace_id', 'opportunity_id'])
                ->references(['workspace_id', 'id'])->on('opportunities')->cascadeOnDelete();
            $table->foreign(['workspace_id', 'company_id'])
                ->references(['workspace_id', 'id'])->on('companies')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['tasks', 'notes', 'opportunity_events', 'opportunities', 'pipeline_stages', 'pipelines'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
