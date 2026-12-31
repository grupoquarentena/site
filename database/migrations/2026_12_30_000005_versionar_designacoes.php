<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designacoes_servico', function (Blueprint $table): void {
            $table->unsignedBigInteger('revisao')->default(1);
            $table->string('motivo', 500)->nullable();
            $table->string('decisao_ref', 200)->nullable();
            $table->foreignId('substitui_id')->nullable()->constrained('designacoes_servico')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE designacoes_servico ADD CONSTRAINT designacoes_servico_revisao_check CHECK (revisao >= 1)');
            DB::statement('ALTER TABLE designacoes_servico ADD CONSTRAINT designacoes_servico_substitui_check CHECK (substitui_id IS NULL OR substitui_id <> id)');
        }
    }

    public function down(): void
    {
        Schema::table('designacoes_servico', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('substitui_id');
            $table->dropColumn(['revisao', 'motivo', 'decisao_ref']);
        });
    }
};
