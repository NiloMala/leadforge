<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('contacted_at')->nullable();
            $table->string('contact_channel', 20)->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->index(['workspace_id', 'contacted_at']);
        });
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('kind', 20)->nullable();           // cadence | hot
            $table->unsignedTinyInteger('cadence_step')->nullable();
            $table->text('message')->nullable();               // mensagem pronta para copiar/abrir no WhatsApp
        });
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $t) => $t->dropColumn(['kind', 'cadence_step', 'message']));
        Schema::table('companies', function (Blueprint $t) {
            $t->dropIndex(['workspace_id', 'contacted_at']);
            $t->dropColumn(['contacted_at', 'contact_channel', 'replied_at']);
        });
    }
};
