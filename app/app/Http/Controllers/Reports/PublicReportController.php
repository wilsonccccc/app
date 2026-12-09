<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\SharedReport;
use App\Services\Analytics\Reporting\SharedReportBuilder;
use Illuminate\Http\Response;

/**
 * A client's view of their own numbers, with no account and no login.
 *
 * An unknown token 404s with nothing else said. The link is the only credential
 * the report has, so there is exactly one way to take one down — delete it, or
 * rotate it — and exactly one thing a probe can learn: nothing.
 */
class PublicReportController extends Controller
{
    public function __invoke(string $token, SharedReportBuilder $builder): Response
    {
        $report = SharedReport::query()
            ->where('token', $token)
            ->with('space.organization')
            ->first();

        abort_if($report === null, 404);

        $report->recordView();

        return response()
            ->view('reports.show', $builder->build($report))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
