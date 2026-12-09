<?php

namespace App\Http\Controllers\Bio;

use App\Enums\BioBlockType;
use App\Http\Controllers\Controller;
use App\Models\BioPage;
use Illuminate\View\View;

class BioPageController extends Controller
{
    public function show(string $slug): View
    {
        $bioPage = BioPage::query()
            ->where('slug', $slug)
            ->where('is_enabled', true)
            ->with([
                'blocks' => fn ($q) => $q->where('is_visible', true)->orderBy('sort_order'),
                'space.accounts' => fn ($q) => $q->where('is_active', true),
            ])
            ->firstOrFail();

        $ogTitle = $bioPage->title ?? $bioPage->slug;
        $ogDescription = $bioPage->description ?? '';
        $avatar = $bioPage->avatar_url;

        $settings = $bioPage->effectiveSettings();
        $font = config('bio.fonts')[$settings['font']] ?? config('bio.fonts.inter');

        [$socialBlocks, $contentBlocks] = $bioPage->blocks->partition(
            fn ($block) => $block->type === BioBlockType::SocialIcons
        );

        return view('bio.show', [
            'bioPage' => $bioPage,
            'socialBlocks' => $socialBlocks,
            'blocks' => $contentBlocks,
            'accounts' => $bioPage->space->accounts,
            'avatar' => $avatar,
            'ogTitle' => $ogTitle,
            'ogDescription' => $ogDescription,
            'ogImage' => $avatar,
            'cssVariables' => $bioPage->cssVariables(),
            'fontHref' => 'https://fonts.bunny.net/css?family='.$font['bunny'].'&display=swap',
        ]);
    }
}
