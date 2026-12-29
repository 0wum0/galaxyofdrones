<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Models\ForumCategory;

class Forum
{
    const IMAGES = [
        'forum-general' => 'Gespräch',
        'forum-news' => 'Megafon',
        'forum-team' => 'Team-Wappen',
        'forum-rules' => 'Waage',
        'forum-question' => 'Fragezeichen',
        'forum-ideas' => 'Glühbirne',
        'forum-bugs' => 'Käfer mit Lupe',
        'forum-offtopic' => 'Weltraum-Café',
        'forum-intern' => 'Tresortür',
        'faq-start' => 'Winkender Roboter',
        'path-warrior' => 'Krieger',
        'path-trader' => 'Händler',
        'path-explorer' => 'Entdecker',
        'blueprint' => 'Bauplan',
        'news-alliance' => 'Allianz',
        'news-market' => 'Marktplatz',
        'news-battle' => 'Schlacht',
        'news-war' => 'Krieg',
        'news-boss' => 'Weltraumboss',
        'news-record' => 'Rekord',
        'season-artifact' => 'Artefakt',
        'season-portal' => 'Portal',
        'technology-weapon' => 'Waffen',
        'solarion' => 'Solarion',
        'invite-gift' => 'Geschenk',
    ];

    const ACCESS = [
        ForumCategory::ACCESS_ALL => 'Alle Spieler',
        ForumCategory::ACCESS_TEAM => 'Nur das Team',
    ];

    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [
            static::categories(),
        ];
    }

    protected static function categories()
    {
        return new Section(
            key: 'forum',
            group: 'Forum',
            title: 'Forum-Bereiche',
            singular: 'Forum-Bereich',
            icon: 'fa-comments',
            model: ForumCategory::class,
            label: fn ($category) => $category->translation('name'),
            with: ['parent'],
            isSmall: true,
            sort: ['sort_order', 'asc'],
            help: 'Oberkategorien sind die Überschriften im Forum. Darunter liegen die Bereiche, in denen Spieler schreiben. Beides kannst du hier umbenennen, sortieren, anlegen und löschen. Die Reihenfolge bestimmt die Zahl: Kleine Zahlen stehen oben. Einzelne Themen und Beiträge verwaltest du direkt im Forum im Spiel.',
            columns: [
                'Reihenfolge' => 'sort_order',
                'Name' => fn ($category) => ($category->parent_id ? '– ' : '').$category->translation('name'),
                'Gehört zu' => fn ($category) => $category->parent?->translation('name') ?? 'Oberkategorie',
                'Lesen' => fn ($category) => static::ACCESS[$category->read_access] ?? '',
                'Themen starten' => fn ($category) => $category->parent_id ? static::ACCESS[$category->topic_access] ?? '' : '',
                'Themen' => fn ($category) => $category->parent_id ? $category->topics()->count() : '',
            ],
            fields: [
                Field::translated('name', 'Name'),
                Field::translated('description', 'Beschreibung', true)->optional()
                    ->help('Ein kurzer Satz unter dem Namen.'),
                Field::select('parent_id', 'Gehört zu', fn () => ForumCategory::whereNull('parent_id')->orderBy('sort_order')->get()
                    ->mapWithKeys(fn ($category) => [$category->id => $category->translation('name')])->all())
                    ->optional()->help('Leer = das ist selbst eine Oberkategorie (Überschrift).'),
                Field::int('sort_order', 'Reihenfolge', 0, 100000)->default(fn () => (int) ForumCategory::max('sort_order') + 10),
                Field::select('image', 'Bild', static::IMAGES)->default('forum-general'),
                Field::select('read_access', 'Wer darf lesen?', static::ACCESS)->default(ForumCategory::ACCESS_ALL)
                    ->help('Bei einer Oberkategorie gilt das auch für alle Bereiche darunter.'),
                Field::select('topic_access', 'Wer darf Themen starten?', static::ACCESS)->default(ForumCategory::ACCESS_ALL),
                Field::select('reply_access', 'Wer darf antworten?', static::ACCESS)->default(ForumCategory::ACCESS_ALL),
                Field::bool('has_status', 'Themen bekommen ein Schild')
                    ->help('Zum Beispiel „Offen“, „Geplant“ oder „Umgesetzt“. Praktisch für Ideen und Fehler.'),
            ],
            check: function (ForumCategory $category, array $values) {
                if (! $category->exists || ! $values['parent_id']) {
                    return $category->exists && ! $values['parent_id'] && $category->topics()->exists()
                        ? ['parent_id' => 'In diesem Bereich stehen schon Themen, er kann keine Oberkategorie werden.']
                        : [];
                }

                if ($values['parent_id'] == $category->id || $category->children()->exists()) {
                    return ['parent_id' => 'Diese Oberkategorie hat eigene Bereiche und kann nicht unter eine andere.'];
                }

                return [];
            },
            blocker: function (ForumCategory $category) {
                if ($category->children()->exists()) {
                    return 'Darunter liegen noch Bereiche. Verschiebe oder lösche sie zuerst.';
                }

                return $category->topics()->exists()
                    ? 'In diesem Bereich stehen noch Themen. Verschiebe oder lösche sie zuerst im Forum.'
                    : null;
            },
        );
    }
}
