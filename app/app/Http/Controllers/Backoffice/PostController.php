<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\IndexPostRequest;
use App\Services\BackofficePostReport;
use Inertia\Response;

class PostController extends Controller
{
    public function index(IndexPostRequest $request, BackofficePostReport $report): Response
    {
        return inertia('backoffice/posts', $report->data($request));
    }
}
