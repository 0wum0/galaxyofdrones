<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

/**
 * Everything the owner needs to tell others about the game.
 */
class PromotionController extends Controller
{
    /**
     * file => [title, text for the post]
     */
    const VIDEOS = [
        'promo-schlacht' => [
            'Deine Flotte greift an',
            "Salve um Salve, jeder Treffer zählt. Wen greifst du an? 👇\n\nGalaxy of Drones: kostenloses Weltraum-Strategiespiel, direkt im Browser.\ngalaxyofdrones.eu\n\n#weltraum #strategiespiel #browsergame #scifi #gaming #gamingdeutschland #kostenlosspielen",
        ],
        'promo-kommandanten' => [
            '8 Kommandanten',
            "8 Kommandanten. Wen schickst du los? Schreib den Namen in die Kommentare 👇\n\nDer erste ist geschenkt. Kostenlos im Browser: galaxyofdrones.eu\n\n#scifi #weltraum #gaming #browsergame #strategiespiel #handygame #gamingdeutschland",
        ],
        'promo-reich' => [
            'Vom Planeten zum Reich',
            "Du startest mit einem einzigen Planeten. Wie weit kommst du? 🚀\n\nKostenlos im Browser, ohne Download: galaxyofdrones.eu\n\n#weltraum #aufbauspiel #strategiespiel #browsergame #scifi #indiegame #gamingdeutschland",
        ],
    ];

    /**
     * picture => title
     */
    const PICTURES = [
        'promo-1' => 'Planet ausbauen',
        'promo-2' => 'Deine Flotte greift an',
        'promo-3' => 'Kommandanten',
        'promo-4' => 'Galaxie erobern',
    ];

    const PICTURE_TEXT = "Baue deinen Planeten aus, sammle Kommandanten und erobere mit Freunden die Galaxie. 🚀\n\nGalaxy of Drones ist kostenlos und läuft direkt im Browser, auch am Handy.\nDer Link steht im Profil.\n\n#weltraum #strategiespiel #browsergame #scifi #gaming #aufbauspiel #gamingdeutschland";

    /**
     * Show the videos, the pictures and the way to Google.
     */
    public function index()
    {
        return view('admin.promotion', [
            'videos' => static::VIDEOS,
            'pictures' => static::PICTURES,
            'text' => static::PICTURE_TEXT,
            'isConfirmed' => (bool) config('game.seo.google'),
        ]);
    }
}
