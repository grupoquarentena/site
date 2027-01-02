<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designacoes_servico', function (Blueprint $table): void {
            $table->foreignId('terminado_por_usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('motivo_termino', 500)->nullable();
            $table->string('fundamento_ref', 200)->nullable();
            $table->timestampTz('efetivo_em')->nullable();
            $table->timestampTz('registrado_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('designacoes_servico', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('terminado_por_usuario_id');
            $table->dropColumn(['motivo_termino', 'fundamento_ref', 'efetivo_em', 'registrado_em']);
        });
    }
};
