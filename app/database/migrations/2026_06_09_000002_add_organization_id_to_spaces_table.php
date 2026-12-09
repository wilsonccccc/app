<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Spaces are grouped under organizations (one per owner). Every existing
     * space's owner gets a single organization holding all of their spaces;
     * users who only joined other spaces as members own none, so they get none.
     */
    public function up(): void
    {
        Schema::table('spaces', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
        });

        foreach (DB::table('spaces')->distinct()->pluck('user_id') as $userId) {
            $organizationId = DB::table('organizations')->insertGetId([
                'user_id' => $userId,
                'name' => 'Acme',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('spaces')->where('user_id', $userId)->update(['organization_id' => $organizationId]);
        }

        Schema::table('spaces', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spaces', function (Blueprint $table) {
            $table->dropForeign(['organization_id']);
            $table->dropColumn('organization_id');
        });
    }
};
