<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE referencias_publicas ALTER COLUMN url TYPE TEXT');
            DB::statement('ALTER TABLE referencias_publicas DROP CONSTRAINT IF EXISTS referencias_url_check');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE referencias_publicas ALTER COLUMN url TYPE VARCHAR(500)');
        }
    }
};
