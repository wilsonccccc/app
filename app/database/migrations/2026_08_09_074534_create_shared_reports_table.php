<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A client-facing analytics report reachable by an unguessable link.
     *
     * The branding is deliberately not stored here. It is resolved from the
     * space and its organization every time the page is rendered, so an agency
     * that changes its logo updates every link already sitting in a client's
     * inbox rather than leaving a trail of reports wearing last year's brand.
     *
     * The range is the opposite: a fixed report is a statement about two dates
     * and must not drift, while a rolling one is a standing "last 30 days" the
     * client can re-open every month. Which of the two it is belongs to the
     * report, so it is stored.
     *
     * What earns a row here is revocation and a list — being able to take one
     * client's link down, and to answer "which links are live?". A signed URL
     * would carry the range and the accounts just as well but can only be
     * revoked by rotating APP_KEY, which breaks every signed URL in the app.
     * Columns that serve neither purpose are deliberately absent. There is no
     * expiry and no disabled flag, because deleting or rotating the token
     * already stops a link and nothing offered to set either; no author,
     * because nothing shows it; and no last-viewed timestamp, because the view
     * count is what the list actually prints. Each was a column that could only
     * ever hold its default — a feature in the schema and nowhere else.
     */
    public function up(): void
    {
        Schema::create('shared_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->string('token', 32)->unique();
            $table->string('title')->nullable();
            $table->jsonb('account_ids')->nullable();
            $table->string('range_mode');
            $table->unsignedSmallInteger('rolling_days')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamps();

            $table->index('space_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_reports');
    }
};
