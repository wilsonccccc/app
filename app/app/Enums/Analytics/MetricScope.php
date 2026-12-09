<?php

namespace App\Enums\Analytics;

/**
 * Whether a metric describes a single post or the account as a whole. The
 * distinction is load-bearing on Facebook, where post `likes` is the Like
 * reaction on one post and account `likes` is the Page's fan count.
 */
enum MetricScope: string
{
    case Post = 'post';
    case Account = 'account';
}
