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
        Schema::table('recurring_transactions', function (Blueprint $table) {
            $table->string('necessity')->nullable()->after('type');
        });

        Schema::table('transaction_groups', function (Blueprint $table) {
            $table->string('necessity')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('recurring_transactions', function (Blueprint $table) {
            $table->dropColumn('necessity');
        });

        Schema::table('transaction_groups', function (Blueprint $table) {
            $table->dropColumn('necessity');
        });
    }
};
