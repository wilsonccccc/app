<?php

namespace App\Http\Controllers\Landing;

use App\Enums\Plan;
use App\Http\Controllers\Controller;
use App\Services\FreeTrial;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Http\JsonResponse;

class PricingController extends Controller
{
    #[ExcludeRouteFromDocs]
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'currency' => 'USD',
            /** The free week every new owner starts on, no card (FreeTrial). */
            'trial_days' => FreeTrial::DAYS,
            'plans' => array_values(array_filter(
                Plan::catalog(),
                fn (array $plan): bool => Plan::from($plan['key'])->isPaid(),
            )),
        ])->setPublic()->setMaxAge(300)->setSharedMaxAge(300);
    }
}
