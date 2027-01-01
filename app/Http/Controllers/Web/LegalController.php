<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\Letter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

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
     * Show how to delete the account, also without the app.
     */
    public function deletion()
    {
        return $this->page('deletion');
    }

    /**
     * Show the rules of the game and the shop.
     */
    public function terms()
    {
        return $this->page('terms');
    }

    /**
     * Show how to withdraw from a purchase.
     */
    public function withdrawal()
    {
        return $this->page('withdrawal');
    }

    /**
     * Someone withdraws from a purchase.
     */
    public function withdraw(Request $request)
    {
        abort_unless(static::isComplete(), 404);

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:200',
            'number' => 'required|integer|min:1|max:4294967295',
        ]);

        $time = Carbon::now(config('game.admin_timezone'))->format('d.m.Y H:i');
        $values = ['number' => $data['number'], 'time' => $time, 'title' => setting('title')];

        // The operator has to know it, the confirmation can be sent again.
        try {
            Mail::to(static::details()['email'])->send((new Letter("Widerruf für Kauf Nr. {$data['number']}", [
                'image' => 'mail-shop',
                'title' => "Widerruf für Kauf Nr. {$data['number']}",
                'lines' => ["Name: {$data['name']}\nE-Mail: {$data['email']}\nZeit: {$time}", 'Den Kauf findest du im Admin-Panel unter „Käufe“.'],
            ]))->replyTo($data['email']));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['number' => trans('messages.legal.withdraw.failed', ['email' => static::details()['email']])]);
        }

        rescue(fn () => Mail::to($data['email'])->send(new Letter(trans('messages.legal.withdraw.subject', $values), [
            'image' => 'mail-shop',
            'title' => trans('messages.legal.withdraw.subject', $values),
            'lines' => preg_split('/\R{2,}/', trans('messages.legal.withdraw.mail', $values)),
        ])));

        return redirect()->route('withdrawal')->with('withdrawn', $time);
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
