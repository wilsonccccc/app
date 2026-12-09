<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One token per user is the account's API key: the one the app hands out at
     * signup and can show again later. Showing it again means keeping the
     * plaintext, which the hashed `token` column cannot give back, so it is
     * stored encrypted alongside — see App\Models\PersonalAccessToken.
     */
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->boolean('is_primary')->default(false)->index();
            $table->text('secret')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn(['is_primary', 'secret']);
        });
    }
};
