<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->json('metadata')->nullable()->after('alt');
            $table->text('path')->nullable()->change();
            $table->text('mime')->nullable()->change();
            $table->integer('width')->nullable()->change();
            $table->integer('height')->nullable()->change();
            $table->integer('size')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('metadata');
            $table->text('path')->nullable(false)->change();
            $table->text('mime')->nullable(false)->change();
            $table->integer('width')->nullable(false)->change();
            $table->integer('height')->nullable(false)->change();
            $table->integer('size')->nullable(false)->change();
        });
    }
};
