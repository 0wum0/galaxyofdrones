<?php

namespace App\Http\Controllers\Admin;

use App\Game\AnnouncementManager;
use App\Game\NewsManager;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Message;
use App\Models\User;
use App\Support\Language;
use App\Support\Universe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Writes what is new in the game.
 */
class AnnouncementController extends Controller
{
    const BADGES = ['new' => 'Neu', 'better' => 'Besser', 'look' => 'Schöner'];

    /**
     * Constructor.
     */
    public function __construct(protected AnnouncementManager $manager)
    {
        // The season does not have own news.
        $this->middleware(fn ($request, $next) => Universe::isSeason()
            ? redirect()->route('admin_tools')->with('admin_error', 'Neuigkeiten gehören zum Hauptspiel. Wechsle oben zuerst zum Hauptspiel.')
            : $next($request));
    }

    /**
     * Show all of them.
     */
    public function index()
    {
        return view('admin.announcements', [
            'announcements' => Announcement::orderByRaw('forum_topic_id is null')->orderByDesc('id')->get(),
            'latestId' => $this->manager->latest()?->id,
            'seen' => User::where('is_bot', false)->whereNotNull('announcement_id')->groupBy('announcement_id')
                ->selectRaw('announcement_id, COUNT(*) as total')->toBase()->pluck('total', 'announcement_id'),
        ]);
    }

    /**
     * Create an empty draft.
     */
    public function create()
    {
        return $this->form(new Announcement([
            'image' => 'banner-update',
            'content' => ['title' => '', 'intro' => '', 'outro' => '', 'entries' => [['image' => 'campaign-funke', 'badge' => 'new', 'target' => null, 'title' => '', 'text' => '', 'detail' => '']]],
        ]));
    }

    public function store(Request $request)
    {
        return $this->save($request, new Announcement());
    }

    public function edit(Announcement $announcement)
    {
        return $this->form($announcement);
    }

    public function update(Request $request, Announcement $announcement)
    {
        return $this->save($request, $announcement);
    }

    /**
     * Show it only to the administrator in the game.
     */
    public function preview(Request $request, Announcement $announcement)
    {
        if ($announcement->forum_topic_id) {
            return redirect()->route('home', ['thema' => $announcement->forum_topic_id]);
        }

        // The message shows the texts of now, so an old copy is replaced.
        Message::where('announcement_id', $announcement->id)->where('recipient_id', $request->user()->id)->delete();
        $this->manager->send($request->user(), $announcement, false);

        return redirect()->route('home', ['neuigkeit' => $announcement->id]);
    }

    public function translate(Announcement $announcement)
    {
        @set_time_limit(180);

        ['open' => $open, 'problem' => $problem] = $this->manager->translate($announcement);

        if (! $open) {
            return back()->with('admin_success', 'Alles ist übersetzt. Jeder Spieler liest es in seiner Sprache.');
        }

        return back()->with('admin_error', "Es fehlen noch {$open} Übersetzungen. ".($problem ? "Grund: {$problem} " : '')
            .'Drücke den Knopf gleich noch einmal. Was fehlt, sehen die Spieler auf Deutsch.');
    }

    /**
     * Show it to all players.
     */
    public function publish(Request $request, Announcement $announcement)
    {
        $data = $request->validate(['mail' => ['nullable', Rule::in(AnnouncementManager::MAIL_SCOPES)]], [], ['mail' => 'E-Mail']);

        @set_time_limit(300);

        $count = $this->manager->publish($announcement);

        if ($count === null) {
            return back()->with('admin_error', 'Diese Neuigkeit wurde schon veröffentlicht.');
        }

        $hasMail = isset($data['mail']) && $this->manager->startMail($announcement, $data['mail']);

        return back()->with('admin_success', "Veröffentlicht! {$count} Spieler haben die Nachricht im Postfach und sehen das Fenster beim nächsten Spielen."
            .($hasMail ? ' Die E-Mails gehen jetzt nach und nach raus.' : ''));
    }

    /**
     * Send it by email after it was published.
     */
    public function mail(Request $request, Announcement $announcement)
    {
        $data = $request->validate(['mail' => ['required', Rule::in(AnnouncementManager::MAIL_SCOPES)]], [], ['mail' => 'E-Mail']);

        return $this->manager->startMail($announcement, $data['mail'])
            ? back()->with('admin_success', 'Die E-Mails gehen jetzt nach und nach raus.')
            : back()->with('admin_error', 'Diese E-Mail wurde schon gestartet, oder die Neuigkeit ist noch nicht veröffentlicht.');
    }

    /**
     * Send the email only to the administrator.
     */
    public function previewMail(Request $request, Announcement $announcement)
    {
        $user = $request->user();

        if (config('mail.default') === 'array') {
            return back()->with('admin_error', 'Der E-Mail-Versand ist ausgeschaltet. Du findest ihn unter „Einstellungen“.');
        }

        try {
            Mail::to($user->email)->send(Language::in(Language::of($user), fn () => $this->manager->letter($user, $announcement)));
        } catch (Throwable $e) {
            return back()->with('admin_error', 'Die E-Mail wurde nicht verschickt: '.$e->getMessage());
        }

        return back()->with('admin_success', "Die Vorschau ist unterwegs an {$user->email}. Schau auch im Spam-Ordner nach.");
    }

    public function destroy(Announcement $announcement)
    {
        // Without it the messages would only show the first lines.
        Message::where('announcement_id', $announcement->id)->delete();
        $announcement->topic?->delete();
        $announcement->delete();

        return redirect()->route('admin_announcements')->with('admin_success', 'Die Neuigkeit und ihre Nachrichten sind gelöscht.');
    }

    protected function save(Request $request, Announcement $announcement)
    {
        $images = $this->images();

        $data = $request->validate([
            'image' => ['required', Rule::in($images)],
            'title' => 'required|string|max:80',
            'intro' => 'required|string|max:600',
            'outro' => 'nullable|string|max:600',
            'entries' => 'required|array|min:1|max:'.$this->maxEntries($announcement),
            'entries.*.image' => ['required', Rule::in($images)],
            'entries.*.badge' => ['required', Rule::in(AnnouncementManager::BADGES)],
            'entries.*.target' => ['nullable', Rule::in(array_keys($this->manager->targets()))],
            'entries.*.title' => 'required|string|max:60',
            'entries.*.text' => 'required|string|max:160',
            'entries.*.detail' => 'nullable|string|max:1200',
            'entries.*.chapter' => 'nullable|string|max:60',
            'entries.*.chapter_image' => ['nullable', Rule::in($images)],
        ], [], [
            'image' => 'Kopfbild', 'title' => 'Überschrift', 'intro' => 'Begrüßung', 'outro' => 'Schluss', 'entries' => 'Punkte',
            'entries.*.image' => 'Bild', 'entries.*.badge' => 'Art', 'entries.*.target' => 'Knopf',
            'entries.*.title' => 'Name', 'entries.*.text' => 'Kurztext', 'entries.*.detail' => 'Erklärung',
            'entries.*.chapter' => 'Kapitel', 'entries.*.chapter_image' => 'Bild des Kapitels',
        ]);

        // The browser sends other line breaks than the translations have.
        $clean = fn ($text) => trim(str_replace("\r\n", "\n", (string) $text));
        $content = [
            'title' => $clean($data['title']),
            'intro' => $clean($data['intro']),
            'outro' => $clean($data['outro'] ?? ''),
            'entries' => array_values(array_map(fn ($entry) => [
                'image' => $entry['image'],
                'badge' => $entry['badge'],
                'target' => $entry['target'] ?? null,
                'title' => $clean($entry['title']),
                'text' => $clean($entry['text']),
                'detail' => $clean($entry['detail'] ?? ''),
            ] + (empty($entry['chapter']) ? [] : [
                'chapter' => $clean($entry['chapter']),
                'chapter_image' => $entry['chapter_image'] ?? null,
            ]), $data['entries'])),
        ];

        $announcement->fill([
            'image' => $data['image'],
            'content' => $content,
            'translations' => $this->manager->clean($announcement->translations ?? [], $content),
        ])->save();
        $this->manager->syncTopic($announcement);

        return redirect()->route('admin_announcements_edit', $announcement)->with('admin_success', 'Gespeichert.');
    }

    protected function maxEntries(Announcement $announcement)
    {
        return $announcement->forum_topic_id ? AnnouncementManager::MAX_CHRONICLE_ENTRIES : AnnouncementManager::MAX_ENTRIES;
    }

    protected function form(Announcement $announcement)
    {
        $locales = array_slice(Language::names(), 1, null, true);

        return view('admin.announcement', [
            'announcement' => $announcement,
            'badges' => static::BADGES,
            'isChronicle' => (bool) $announcement->forum_topic_id,
            'maxEntries' => $this->maxEntries($announcement),
            'images' => $this->images(),
            'targets' => $this->manager->targets(),
            'languages' => $announcement->exists
                ? collect($locales)->map(fn ($name, $locale) => ['name' => $name, 'open' => count($this->manager->missing($announcement, $locale))])
                : collect(),
            'recipientCount' => User::where('is_enabled', true)->where('is_bot', false)->count(),
            'mailCount' => $announcement->exists ? $this->manager->recipients($announcement)->count() : 0,
            'mails' => $announcement->exists
                ? DB::table('announcement_mails')->where('announcement_id', $announcement->id)
                    ->selectRaw('count(sent_at) as sent, sum(case when sent_at is null then 1 else 0 end) as failed')->first()
                : null,
        ]);
    }

    /**
     * Get the names of all pictures of the game.
     *
     * @return array
     */
    protected function images()
    {
        return array_map(fn ($file) => basename($file, '.jpg'), glob(public_path('images/art/*.jpg')) ?: []);
    }
}
