<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissoes', function (Blueprint $table): void {
            $table->id();
            $table->string('chave', 80)->unique();
            $table->string('descricao', 200);
            $table->string('dominio', 60);
            $table->timestampsTz();
        });

        Schema::create('permissoes_usuario', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('permissao_id')->constrained('permissoes')->restrictOnDelete();
            $table->foreignId('concedida_por_usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('escopo', 200);
            $table->timestampTz('inicio');
            $table->timestampTz('validade');
            $table->string('motivo', 500);
            $table->timestampTz('revogada_em')->nullable();
            $table->foreignId('revogada_por_usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('motivo_revogacao', 500)->nullable();
            $table->unsignedBigInteger('revisao')->default(1);
            $table->timestampsTz();
            $table->index(['usuario_id', 'revogada_em']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE permissoes_usuario ADD CONSTRAINT permissoes_usuario_validade_check CHECK (validade > inicio)');
            DB::statement('ALTER TABLE permissoes_usuario ADD CONSTRAINT permissoes_usuario_revisao_check CHECK (revisao >= 1)');
        }

        // Catálogo fechado de capacidades existentes; capacidades exclusivas (tesouraria, kit, root) não constam.
        $catalogo = [
            ['chave' => 'gestao_pessoas', 'descricao' => 'Gestão de pessoas', 'dominio' => 'identidade'],
            ['chave' => 'gestao_contas', 'descricao' => 'Gestão de contas', 'dominio' => 'identidade'],
            ['chave' => 'gestao_encargos', 'descricao' => 'Gestão do catálogo de encargos', 'dominio' => 'servico'],
            ['chave' => 'gestao_designacoes', 'descricao' => 'Gestão de designações e manutenção de mandatos', 'dominio' => 'servico'],
        ];
        foreach ($catalogo as $item) {
            if (DB::table('permissoes')->where('chave', $item['chave'])->doesntExist()) {
                DB::table('permissoes')->insert($item + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('permissoes_usuario');
        Schema::dropIfExists('permissoes');
    }
};
