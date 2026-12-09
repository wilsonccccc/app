<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_comments', function (Blueprint $table) {
            $table->id();
            $table->integer('status')->default(0);
            $table->text('content');
            $table->unsignedInteger('delay_minutes');
            $table->unsignedInteger('order')->default(0);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('reply_to_platform_id')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_comments');
    }
};
