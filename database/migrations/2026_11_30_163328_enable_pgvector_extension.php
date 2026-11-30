<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            Schema::ensureVectorExtensionExists();
        }
    }

    public function down(): void
    {
        // Extension lifecycle is managed at the database level on rollback.
    }
};
