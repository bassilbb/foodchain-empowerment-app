<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Preserve legacy production tables, records, columns,
     * and permissions during the marketplace transition.
     */
    public function up(): void
    {
        // Intentionally left empty.
    }

    public function down(): void
    {
        // No operation required.
    }
};
