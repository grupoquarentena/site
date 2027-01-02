<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ocorrencias_reuniao', function (Blueprint $table): void {
            $table->unsignedBigInteger('tipo_versao')->default(1);
            $table->unsignedBigInteger('reuniao_versao')->default(1);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ocorrencias_reuniao ADD CONSTRAINT ocorrencias_tipo_versao_check CHECK (tipo_versao >= 1)');
            DB::statement('ALTER TABLE ocorrencias_reuniao ADD CONSTRAINT ocorrencias_reuniao_versao_check CHECK (reuniao_versao >= 1)');
        }
    }

    public function down(): void
    {
        Schema::table('ocorrencias_reuniao', function (Blueprint $table): void {
            $table->dropColumn(['tipo_versao', 'reuniao_versao']);
        });
    }
};
