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
        Schema::table('generations', function (Blueprint $table) {
            $table->decimal('held_credits_usd', 18, 9)->nullable()->after('estimated_cost_usd');
            $table->decimal('provider_cost_usd', 18, 9)->nullable()->after('actual_cost_usd');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropColumn(['held_credits_usd', 'provider_cost_usd']);
        });
    }
};
