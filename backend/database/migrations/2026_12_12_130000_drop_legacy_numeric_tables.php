<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/support/NumericSchema.php';

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            foreach (NumericSchema::TABLES as $table) {
                Schema::dropIfExists('old_'.$table);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        // Legacy snapshots are intentionally not recreated.
    }
};
