<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_comments', function (Blueprint $table) {
            $table->id();
            $table->integer('status')->default(0);
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('remote_comment_id');
            $table->string('remote_parent_id')->nullable();
            $table->string('remote_post_id')->nullable();
            $table->string('remote_author_id')->nullable();
            $table->string('author_username')->nullable();
            $table->string('author_name')->nullable();
            $table->text('author_avatar')->nullable();
            $table->text('content')->nullable();
            $table->text('permalink')->nullable();
            $table->boolean('is_owned_by_me')->default(false);
            $table->timestamp('remote_created_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'remote_comment_id']);
            $table->index(['account_id', 'status']);
            $table->index(['post_id', 'remote_created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_comments');
    }
};
