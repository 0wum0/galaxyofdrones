<?php

namespace App\Admin\Sections;

use App\Admin\Field;
use App\Admin\Section;
use App\Models\HouseAd;

class Ads
{
    /**
     * Get the sections.
     *
     * @return Section[]
     */
    public static function sections()
    {
        return [new Section(
            key: 'eigene-werbung',
            group: 'Handel',
            title: 'Eigene Werbung',
            singular: 'Anzeige',
            icon: 'fa-ad',
            model: HouseAd::class,
            label: fn ($ad) => "{$ad->name}: {$ad->title}",
            isSmall: true,
            help: 'Diese Anzeigen kommen von deinem eigenen Server, ohne Google. Sie laufen, solange Google noch nicht eingerichtet ist oder gerade keine Werbung hat. Es ist immer zufällig eine aktive Anzeige dran.',
            columns: [
                'Name' => 'name',
                'Überschrift' => 'title',
                'Aktiv' => 'is_enabled',
                'Angesehen' => 'views',
                'Angetippt' => 'clicks',
            ],
            fields: [
                Field::text('name', 'Name (steht groß in der Anzeige)', 40),
                Field::text('title', 'Überschrift', 80),
                Field::text('text', 'Text', 200),
                Field::text('button', 'Text auf dem Knopf', 30)->default('Mehr erfahren'),
                Field::text('url', 'Link')->rules('url:https')->help('Muss mit https:// anfangen.'),
                Field::select('image', 'Bild', static::images()),
                Field::text('color', 'Farbe', 7)->default('#d3af37')->rules('regex:/^#[0-9a-f]{6}$/iD')->help('Zum Beispiel #d3af37 für Gold.'),
                Field::int('seconds', 'So viele Sekunden muss man sie ansehen', 5, 60)->default('10'),
                Field::bool('is_enabled', 'Aktiv')->default('1'),
            ],
        )];
    }

    protected static function images()
    {
        return [
            'ad-leiu-travel' => 'leiu: Wohnmobil am See',
            'ad-leiu-tools' => 'leiu: Werkzeug',
            'ad-leiu-share' => 'leiu: Auto',
            'banner-welcome' => 'Drohnen',
            'banner-shop' => 'Shop',
            'banner-invite' => 'Freunde',
            'banner-market' => 'Marktplatz',
        ];
    }
}
