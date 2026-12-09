<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            /** Historical identifiers must survive deletion of the content and space. */
            $table->unsignedBigInteger('post_id')->unique();
            $table->unsignedBigInteger('space_id');
            $table->date('quota_month');
            $table->timestamps();
            $table->index(['owner_id', 'quota_month']);
            $table->index(['space_id', 'quota_month']);
        });

        DB::table('posts')
            ->join('accounts', 'accounts.id', '=', 'posts.account_id')
            ->join('spaces', 'spaces.id', '=', 'accounts.space_id')
            ->whereNull('posts.parent_id')
            ->whereNull('posts.metadata->imported_at')
            ->where(fn ($query) => $query->where('posts.status', 1)->orWhereNotNull('posts.published_at'))
            ->select('posts.id', 'posts.created_at', 'spaces.id as space_id', 'spaces.user_id as owner_id')
            ->chunkById(500, function (Collection $posts) {
                DB::table('post_usage')->insert($posts->map(fn ($post) => [
                    'post_id' => $post->id,
                    'owner_id' => $post->owner_id,
                    'space_id' => $post->space_id,
                    'quota_month' => Carbon::parse($post->created_at, 'UTC')->startOfMonth()->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all());
            }, 'posts.id', 'id');
    }

    public function down(): void
    {
        Schema::dropIfExists('post_usage');
    }
};
