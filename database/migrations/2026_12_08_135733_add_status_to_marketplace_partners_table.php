<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('marketplace_partners', function (Blueprint $table) {
            $table->enum('status', ['draft', 'published', 'unpublished'])->default('draft')->after('is_active');
            $table->index(['status', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marketplace_partners', function (Blueprint $table) {
            //
        });
    }
};
