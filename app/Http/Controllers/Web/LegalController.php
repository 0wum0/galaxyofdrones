<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;

class LegalController extends Controller
{
    /**
     * The details without which the pages are not shown.
     */
    const REQUIRED = ['name', 'street', 'city', 'country', 'email'];

    /**
     * Has the administrator entered the details?
     *
     * @return bool
     */
    public static function isComplete()
    {
        $details = static::details();

        foreach (static::REQUIRED as $key) {
            if (! trim((string) ($details[$key] ?? ''))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the details. The address of the game is used if there is no other one.
     *
     * @return array
     */
    public static function details()
    {
        $details = config('game.legal');

        if (! trim((string) ($details['email'] ?? ''))) {
            $details['email'] = config('mail.from.address');
        }

        return $details;
    }

    /**
     * Show who is responsible for the website.
     */
    public function imprint()
    {
        return $this->page('imprint');
    }

    /**
     * Show what happens to the personal data.
     */
    public function privacy()
    {
        return $this->page('privacy');
    }

    /**
     * Until the details are complete, only the administrator can see the page.
     */
    protected function page($name)
    {
        $isComplete = static::isComplete();

        abort_unless($isComplete || auth()->user()?->isAdmin(), 404);

        $locale = app()->getLocale();

        return view('legal.show', [
            'name' => $name,
            'content' => 'legal.'.$name.'-'.($locale === 'de' ? 'de' : 'en'),
            'isComplete' => $isComplete,
            'legal' => static::details(),
        ]);
    }
}
