<?php

namespace App\Http\Controllers\Api;

use App\Game\NewsManager;
use App\Http\Controllers\Controller;
use App\Models\News;

class NewsController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected NewsManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the newspaper.
     *
     * @return array
     */
    public function index()
    {
        $news = $this->manager->paginate();

        return [
            'is_enabled' => (bool) config('game.news.is_enabled'),
            'data' => $news->getCollection()->map(fn (News $item) => $this->manager->transform($item)),
            'current_page' => $news->currentPage(),
            'last_page' => $news->lastPage(),
        ];
    }

    /**
     * Show the hall of fame.
     *
     * @return array
     */
    public function fame()
    {
        return $this->manager->fame();
    }
}
