<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bio_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('slug', 100)->unique();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('theme', 50)->default('minimal');
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bio_pages');
    }
};
