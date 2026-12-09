<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /** Read the legacy columns directly; Space now resolves through its organization. */
        $timezones = DB::table('spaces')
            ->whereNull('deleted_at')
            ->whereNotNull('timezone')
            ->whereNotIn('timezone', ['', 'UTC'])
            ->select('organization_id', 'timezone')
            ->distinct()
            ->get()
            ->groupBy('organization_id');

        $conflicts = $timezones->filter(fn ($zones) => $zones->count() > 1)->keys();

        if ($conflicts->isNotEmpty()) {
            throw new RuntimeException('Conflicting space timezones in organizations: '.$conflicts->implode(', '));
        }

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('timezone')->default('UTC');
        });

        foreach ($timezones as $organizationId => $zones) {
            DB::table('organizations')->where('id', $organizationId)->update([
                'timezone' => $zones->first()->timezone,
            ]);
        }

        /** Keep the dormant spaces.timezone column intact so rollback preserves the old settings. */
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
