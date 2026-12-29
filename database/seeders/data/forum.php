<?php

/**
 * The first content of the forum, used by the migration.
 */
return [
    [
        'name' => ['de' => 'Offizielles', 'en' => 'Official'],
        'children' => [
            [
                'name' => ['de' => 'News', 'en' => 'News'],
                'description' => ['de' => 'Neuigkeiten und Änderungen am Spiel. Schreiben darf hier das Team, antworten dürfen alle.', 'en' => 'News and changes. The team writes here, everybody can answer.'],
                'image' => 'forum-news', 'topic' => 'team',
                'topics' => [
                    'Willkommen im Forum!' => "Schön, dass du da bist!\n\nHier trifft sich die ganze Galaxie. Du kannst Fragen stellen, Ideen vorschlagen, Fehler melden oder einfach andere Spieler kennenlernen.\n\nSo geht es:\n1. Such dir einen Bereich aus, der zu deinem Thema passt.\n2. Tippe auf „Neues Thema“, gib ihm einen klaren Titel und schreib los.\n3. Bei neuen Beiträgen siehst du oben am Forum-Knopf eine rote Zahl.\n\nWichtig: Alle Spieler können lesen, was du hier schreibst. Geht es um dein Konto oder eine Zahlung, dann nimm bitte den Support links im Menü. Das sieht nur das Team.\n\nViel Spaß beim Mitreden!",
                ],
            ],
            [
                'name' => ['de' => 'Team', 'en' => 'Team'],
                'description' => ['de' => 'Wer hilft hier mit? Vorstellungen und Mitteilungen des Teams.', 'en' => 'Who helps here? Introductions and messages of the team.'],
                'image' => 'forum-team', 'topic' => 'team',
            ],
            [
                'name' => ['de' => 'Regeln', 'en' => 'Rules'],
                'description' => ['de' => 'Kurz und einfach: So gehen wir miteinander um.', 'en' => 'Short and simple: how we treat each other.'],
                'image' => 'forum-rules', 'topic' => 'team', 'reply' => 'team',
                'topics' => [
                    'Unsere Forenregeln' => "Damit sich hier alle wohlfühlen, gelten ein paar einfache Regeln:\n\n1. Sei freundlich. Beleidigungen, Hetze und Drohungen löschen wir.\n2. Keine Werbung und kein Spam.\n3. Schreib keine privaten Daten ins Forum, auch nicht von anderen: keine Adressen, Telefonnummern oder Passwörter. Das Team fragt dich nie nach deinem Passwort.\n4. Ein Thema, ein Anliegen. Schau vorher kurz, ob es dein Thema schon gibt.\n5. Fehler im Spiel nicht ausnutzen, sondern melden.\n6. Stört dich ein Beitrag? Dann tippe auf die kleine Fahne. Das Team sieht ihn sich an.\n\nWer sich nicht daran hält, darf eine Zeit lang nicht im Forum schreiben. In schweren Fällen sperren wir das Konto.",
                ],
            ],
        ],
    ],
    [
        'name' => ['de' => 'Community', 'en' => 'Community'],
        'children' => [
            [
                'name' => ['de' => 'Allgemein', 'en' => 'General'],
                'description' => ['de' => 'Alles rund ums Spiel, was sonst nirgends passt.', 'en' => 'Everything about the game that fits nowhere else.'],
                'image' => 'forum-general',
            ],
            [
                'name' => ['de' => 'Vorstellungsrunde', 'en' => 'Introduce yourself'],
                'description' => ['de' => 'Neu hier? Sag Hallo!', 'en' => 'New here? Say hello!'],
                'image' => 'faq-start',
            ],
            [
                'name' => ['de' => 'Allianzen suchen und finden', 'en' => 'Find an alliance'],
                'description' => ['de' => 'Du suchst eine Allianz oder deine Allianz sucht Mitglieder?', 'en' => 'Are you looking for an alliance or does yours need members?'],
                'image' => 'news-alliance',
            ],
            [
                'name' => ['de' => 'Handel', 'en' => 'Trade'],
                'description' => ['de' => 'Angebote, Gesuche und Absprachen für den Marktplatz.', 'en' => 'Offers, wishes and deals for the marketplace.'],
                'image' => 'news-market',
            ],
            [
                'name' => ['de' => 'Plauderecke', 'en' => 'Off-topic'],
                'description' => ['de' => 'Hier darf es um alles gehen, auch ohne Drohnen.', 'en' => 'Talk about anything, even without drones.'],
                'image' => 'forum-offtopic',
            ],
        ],
    ],
    [
        'name' => ['de' => 'Hilfe unter Spielern', 'en' => 'Help among players'],
        'children' => [
            [
                'name' => ['de' => 'Fragen und Antworten', 'en' => 'Questions and answers'],
                'description' => ['de' => 'Du kommst nicht weiter? Frag die anderen Spieler.', 'en' => 'Are you stuck? Ask the other players.'],
                'image' => 'forum-question',
            ],
            [
                'name' => ['de' => 'Tipps und Strategien', 'en' => 'Tips and strategies'],
                'description' => ['de' => 'Was baust du zuerst? Welche Flotte gewinnt?', 'en' => 'What do you build first? Which fleet wins?'],
                'image' => 'path-warrior',
            ],
            [
                'name' => ['de' => 'Anleitungen von Spielern', 'en' => 'Guides by players'],
                'description' => ['de' => 'Ausführliche Erklärungen von Spielern für Spieler.', 'en' => 'Detailed explanations by players for players.'],
                'image' => 'blueprint',
            ],
        ],
    ],
    [
        'name' => ['de' => 'Mitgestalten', 'en' => 'Shape the game'],
        'children' => [
            [
                'name' => ['de' => 'Ideen', 'en' => 'Ideas'],
                'description' => ['de' => 'Was fehlt dir im Spiel? Schlag es vor und stimme mit dem Daumen ab.', 'en' => 'What is missing? Suggest it and vote with your thumb.'],
                'image' => 'forum-ideas', 'status' => true,
                'topics' => [
                    'So werden aus Ideen Neuerungen' => "Du hast eine Idee für das Spiel? Dann öffne hier ein neues Thema.\n\nSo hilfst du uns am meisten:\n- Nimm für jede Idee ein eigenes Thema.\n- Beschreibe kurz, was dir fehlt und wie es besser wäre.\n- Gefällt dir die Idee eines anderen? Dann gib ihr einen Daumen nach oben.\n\nDas Team setzt an jedes Thema ein Schild, zum Beispiel „Geplant“ oder „Umgesetzt“. So siehst du, was daraus wird.",
                ],
            ],
            [
                'name' => ['de' => 'Bugmeldungen', 'en' => 'Bug reports'],
                'description' => ['de' => 'Etwas funktioniert nicht? Melde den Fehler hier.', 'en' => 'Something does not work? Report it here.'],
                'image' => 'forum-bugs', 'status' => true,
                'topics' => [
                    'So meldest du einen Fehler' => "Damit wir einen Fehler schnell finden, schreib uns bitte:\n\n1. Was hast du gemacht?\n2. Was ist passiert?\n3. Was hättest du erwartet?\n4. Welches Gerät und welchen Browser benutzt du?\n5. Wann war das ungefähr?\n\nSchau vorher kurz, ob der Fehler schon gemeldet ist. Dann reicht ein Daumen nach oben.\n\nGeht es um dein Konto oder eine Zahlung? Dann schreib uns bitte über den Support links im Menü.",
                ],
            ],
            [
                'name' => ['de' => 'Balance', 'en' => 'Balance'],
                'description' => ['de' => 'Ist eine Drohne zu stark oder ein Gebäude zu teuer?', 'en' => 'Is a drone too strong or a building too expensive?'],
                'image' => 'technology-weapon', 'status' => true,
            ],
        ],
    ],
    [
        'name' => ['de' => 'Kampf und Wettbewerb', 'en' => 'Battles and competition'],
        'children' => [
            [
                'name' => ['de' => 'Schlachten und Kriege', 'en' => 'Battles and wars'],
                'description' => ['de' => 'Zeig deine besten Schlachten. Den Link bekommst du im Kampfbericht unter „Teilen“.', 'en' => 'Show your best battles. You get the link in the battle report with “Share”.'],
                'image' => 'news-battle',
            ],
            [
                'name' => ['de' => 'Saison', 'en' => 'Season'],
                'description' => ['de' => 'Alles über die laufende Saison und das Artefakt.', 'en' => 'Everything about the season and the artifact.'],
                'image' => 'season-artifact',
            ],
        ],
    ],
    [
        'name' => ['de' => 'Intern', 'en' => 'Internal'],
        'read' => 'team',
        'children' => [
            [
                'name' => ['de' => 'Teamraum', 'en' => 'Team room'],
                'description' => ['de' => 'Nur für Admins und Moderatoren sichtbar.', 'en' => 'Only visible for administrators and moderators.'],
                'image' => 'forum-intern', 'read' => 'team', 'topic' => 'team', 'reply' => 'team',
            ],
        ],
    ],
];
