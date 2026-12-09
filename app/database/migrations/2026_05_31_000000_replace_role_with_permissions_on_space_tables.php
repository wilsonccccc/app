<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The permissions a former "member" role maps to (everything they could do before,
     * including connecting accounts; team management was owner-only so it is not granted).
     *
     * @var array<int, string>
     */
    private array $memberPermissions = [
        'create_posts',
        'edit_posts',
        'publish_posts',
        'delete_posts',
        'manage_accounts',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['space_members', 'space_invitations'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->json('permissions')->nullable()->after('id');
            });
        }

        $memberJson = json_encode($this->memberPermissions);

        foreach (['space_members', 'space_invitations'] as $table) {
            DB::table($table)->where('role', 'member')->update(['permissions' => $memberJson]);
            DB::table($table)->where('role', 'viewer')->update(['permissions' => '[]']);
            DB::table($table)->whereNull('permissions')->update(['permissions' => $memberJson]);

            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['space_members' => 'user_id', 'space_invitations' => 'email'] as $table => $after) {
            Schema::table($table, function (Blueprint $table) use ($after) {
                $table->string('role')->default('member')->after($after);
            });

            DB::table($table)->update(['role' => 'member']);
            DB::table($table)->where('permissions', '[]')->update(['role' => 'viewer']);

            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('permissions');
            });
        }
    }
};
