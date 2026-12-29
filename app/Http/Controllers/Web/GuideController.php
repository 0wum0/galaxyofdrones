<?php

namespace App\Http\Controllers\Web;

use App\Game\FaqManager;
use App\Http\Controllers\Controller;
use Illuminate\Support\Str;

/**
 * The help as public pages, so that search engines can find the game.
 */
class GuideController extends Controller
{
    public function __construct(protected FaqManager $manager)
    {
    }

    /**
     * Get all areas with the names for their addresses.
     *
     * @return \Illuminate\Support\Collection
     */
    public static function areas()
    {
        return collect(app(FaqManager::class)->areas())->map(fn ($area) => $area + [
            'slug' => Str::slug(trans("faq.areas.{$area['key']}.title", [], 'de'), '-', 'de'),
        ])->keyBy('slug');
    }

    /**
     * Get questions with their answers in the format of the search engines.
     *
     * @return array
     */
    public static function questions(array $items)
    {
        return [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($item) => [
                '@type' => 'Question',
                'name' => $item[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item[1]],
            ], $items),
        ];
    }

    /**
     * Show all areas.
     */
    public function index()
    {
        return view('welcome.guide', ['areas' => static::areas()]);
    }

    /**
     * Show the questions of one area.
     */
    public function show($slug)
    {
        $areas = static::areas();

        abort_unless($areas->has($slug), 404);

        $slugs = $areas->keys();

        return view('welcome.area', [
            'area' => $areas[$slug],
            'areas' => $areas,
            'next' => $areas[$slugs[($slugs->search($slug) + 1) % $slugs->count()]],
        ]);
    }

    /**
     * Tell the search engines which pages there are.
     */
    public function sitemap()
    {
        $urls = [
            route('home'), route('register'), route('guide'),
            ...static::areas()->keys()->map(fn ($slug) => route('guide_area', $slug)),
        ];

        return response()->view('welcome.sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml');
    }
}
