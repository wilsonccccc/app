<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_gifted')->default(false)->after('email');
        });

        DB::table('users')
            ->whereNotNull('gifted_plan')
            ->update(['is_gifted' => true]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('gifted_plan');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('gifted_plan')->nullable()->after('email');
        });

        DB::table('users')
            ->where('is_gifted', true)
            ->update(['gifted_plan' => 'pro']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_gifted');
        });
    }
};
