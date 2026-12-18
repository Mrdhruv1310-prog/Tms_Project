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
        if (Schema::hasTable('task_verifications')) {
            return;
        }

        Schema::table('task_verifications', function (Blueprint $table) {
            $table->string('previous_status')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('task_verifications', function (Blueprint $table) {
            $table->dropColumn('previous_status');
        });
    }
};
