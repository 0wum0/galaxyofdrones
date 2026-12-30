<?php

namespace App\Admin;

use App\Game\WatchManager;
use App\Models\Report;
use App\Models\Ticket;
use App\Support\Universe;

/**
 * The navigation of the admin panel, in the order of the daily work.
 */
class Menu
{
    /**
     * title => [icon, picture, routes and keys of the sections]
     */
    const GROUPS = [
        'Überblick' => ['fa-chart-pie', 'banner-admin', ['admin', 'admin_statistics', 'admin_promotion']],
        'Sicherheit' => ['fa-shield-alt', 'banner-watch', ['admin_watch', 'admin_reports', 'admin_team', 'blockierungen']],
        'Spieler' => ['fa-users', 'banner-invite', [
            'spieler', 'nachrichten', 'chat', 'forum', 'technologien', 'erfolge', 'bauweisen', 'horchposten', 'lesezeichen',
        ]],
        'Allianzen' => ['fa-handshake', 'banner-alliance', ['allianzen', 'allianz-chat', 'grossbauten', 'allianzkriege']],
        'Handel' => ['fa-store', 'banner-market', ['marktplatz', 'auftraege', 'kaeufe', 'eigene-werbung', 'einladungen']],
        'Gerade im Gange' => ['fa-rocket', 'banner-convoy', [
            'flotten', 'bauten', 'ausbauten', 'produktion', 'forschungen', 'missionen', 'expeditionen', 'gegner',
        ]],
        'Galaxie' => ['fa-globe-americas', 'banner-discovery', [
            'planeten', 'felder', 'lager', 'truppen', 'schilde', 'sterne', 'sektoren', 'wurmloecher', 'truemmerfelder',
        ]],
        'Welt-Geschehen' => ['fa-newspaper', 'banner-news', ['zeitung', 'ereignisse', 'turniere', 'turnier-punkte', 'invasionen', 'rat', 'saisons', 'saison-ergebnisse']],
        'Spielregeln' => ['fa-gem', 'banner-workshop', ['gebaeude', 'einheiten', 'rohstoffe']],
        'Berichte' => ['fa-clipboard-check', 'banner-battle', [
            'kampfberichte', 'missionsberichte', 'expeditionsberichte', 'geteilte-schlachten', 'rangliste',
        ]],
        'Betrieb' => ['fa-cogs', 'banner-support', ['admin_settings', 'admin_bots', 'admin_backups', 'admin_tools', 'admin_announcements']],
    ];

    /**
     * What the game admins see.
     */
    const TEAM_GROUPS = [
        'Dein Bereich' => ['fa-user-shield', 'banner-admin', ['admin', 'admin_accounts', 'admin_reports', 'admin_watch']],
    ];

    const PAGES = [
        'admin_accounts' => ['fa-users', 'Konten'],
        'admin' => ['fa-tachometer-alt', 'Übersicht'],
        'admin_statistics' => ['fa-chart-line', 'Auswertung'],
        'admin_promotion' => ['fa-bullhorn', 'Bekannter werden'],
        'admin_watch' => ['fa-user-secret', 'Anti-Cheat'],
        'admin_reports' => ['fa-flag', 'Meldungen'],
        'admin_team' => ['fa-user-shield', 'Team'],
        'admin_settings' => ['fa-cog', 'Einstellungen'],
        'admin_bots' => ['fa-robot', 'Bots'],
        'admin_backups' => ['fa-database', 'Datensicherung'],
        'admin_tools' => ['fa-tools', 'Werkzeuge'],
        'admin_announcements' => ['fa-gift', 'Neuigkeiten'],
    ];

    /**
     * Get the groups with their links.
     *
     * @return array
     */
    public static function groups()
    {
        $sections = Sections::all();
        $counts = static::counts();
        $current = request()->route('section');
        $groups = [];

        foreach (static::isOwner() ? static::GROUPS : static::TEAM_GROUPS as $title => [$icon, $image, $names]) {
            $links = [];

            foreach ($names as $name) {
                if ($page = static::PAGES[$name] ?? null) {
                    $links[] = [
                        'url' => route($name), 'icon' => $page[0], 'title' => $page[1],
                        'is_active' => request()->routeIs($name), 'count' => $counts[$name] ?? 0,
                    ];
                } elseif ($section = $sections[$name] ?? null) {
                    $links[] = [
                        'url' => route('admin_index', $name), 'icon' => $section->icon, 'title' => $section->title,
                        'is_active' => $current === $name, 'count' => 0,
                    ];
                }
            }

            $groups[$title] = [
                'icon' => $icon,
                'image' => $image,
                'links' => $links,
                'count' => array_sum(array_column($links, 'count')),
                'is_active' => in_array(true, array_column($links, 'is_active'), true),
            ];
        }

        return $groups;
    }

    /**
     * Can the user do everything here?
     *
     * @return bool
     */
    public static function isOwner()
    {
        return (bool) auth()->user()?->isAdmin();
    }

    /**
     * Get the address of the page of a player. The game admins only see what
     * they need.
     *
     * @return string
     */
    public static function player($id, $username)
    {
        return static::isOwner()
            ? route('admin_edit', ['spieler', $id])
            : route('admin_accounts', ['q' => $username]);
    }

    /**
     * Get everything somebody has to look at.
     *
     * @return array
     */
    public static function counts()
    {
        return Universe::inMain(fn () => [
            'admin_watch' => app(WatchManager::class)->openCount(),
            'admin_reports' => Report::whereNull('closed_at')->count(),
            'admin_team' => Ticket::where('status', 'open')->count(),
        ]);
    }

    /**
     * Get the picture for the head of a page.
     *
     * @return string
     */
    public static function image($name)
    {
        foreach (static::GROUPS as [, $image, $names]) {
            if (in_array($name, $names, true)) {
                return $image;
            }
        }

        return 'banner-admin';
    }
}
