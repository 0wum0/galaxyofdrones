<?php

/*
 * The help. Every answer is recorded, too: run "voice:texts" after a change,
 * see resources/voice/README.md.
 */
return [
    'title' => 'Hilfe',
    'banner' => 'Das ganze Spiel, ganz einfach erklärt. Such dir ein Bild aus.',
    'search' => 'Wonach suchst du?',
    'nothing' => 'Dazu steht hier nichts. Frag im Forum oder schreib dem Support.',
    'listen' => 'Vorlesen',
    'stop' => 'Anhalten',
    'show' => 'Zeig es mir',
    'back' => 'Alle Themen',
    'next' => 'Weiter',
    'more' => 'Noch Fragen?',
    'forum' => 'Im Forum fragen',
    'support' => 'Support',
    'lexicon' => 'Alle Werte im Lexikon',

    'areas' => [
        'start' => [
            'title' => 'Die ersten Schritte',
            'intro' => 'Du startest mit einem eigenen Planeten. Hier erfährst du, was du als Erstes tust.',
            'items' => [
                ['Worum geht es im Spiel?', 'Du baust deinen Planeten aus, produzierst Drohnen und holst dir weitere Planeten. Du kannst kämpfen, handeln, forschen oder dich mit anderen verbünden. Was du daraus machst, entscheidest du.'],
                ['Was mache ich zuerst?', 'Folge der Einführung. Sie führt dich mit einem Pfeil durch jeden Schritt und belohnt dich dafür. Zuerst baust du eine Mine, dann ein Kraftwerk.'],
                ['Läuft das Spiel weiter, wenn ich weg bin?', 'Ja. Minen graben, Gebäude werden fertig und Flotten fliegen, auch wenn du schläfst. Kommst du zurück, zeigt dir ein Fenster, was inzwischen passiert ist.'],
                ['Kann mich jemand gleich angreifen?', 'Nein. Am Anfang stehst du unter Neulingsschutz. Er endet, wenn seine Zeit um ist, wenn du eine bestimmte Stufe erreichst oder wenn du selbst einen Spieler angreifst.'],
                ['Wo finde ich alles?', 'Links ist das Menü. Von oben nach unten: dein Planet, die Sternenkarte, das Mutterschiff und viele weitere Bereiche. Oben rechts findest du dein Postfach, das Forum und die Einstellungen.'],
            ],
        ],
        'resources' => [
            'title' => 'Rohstoffe und Energie',
            'intro' => 'Ohne Energie geht nichts. So kommst du an genug davon.',
            'items' => [
                ['Woher bekomme ich Rohstoffe?', 'Baue eine Mine auf ein Feld mit Kristallen. Jeder Planet hat seinen eigenen Rohstoff. Möchtest du andere, brauchst du weitere Planeten oder den Marktplatz.'],
                ['Woher bekomme ich Energie?', 'Aus dem Kraftwerk. Tippe darauf und wandle deine Rohstoffe um. Außerdem liefern deine Gebäude von allein etwas Energie, und du bekommst sie für Aufgaben und Missionen.'],
                ['Wofür brauche ich Energie?', 'Für fast alles: Gebäude, Ausbauten, Drohnen und Forschung. Wie viel du hast, siehst du oben rechts neben dem Blitz.'],
                ['Warum kommt nichts mehr dazu?', 'Wahrscheinlich ist dein Lager voll. Wandle Rohstoffe um, schicke sie zum Mutterschiff oder baue ein größeres Lagerhaus.'],
                ['Was ist Solarion?', 'Solarion ist ein seltener, leuchtender Kristall. Damit überspringst du Wartezeit. Du findest ihn auf Sternen, bei Missionen und Aufgaben oder im Shop. Alles im Spiel erreichst du auch ohne Kauf.'],
            ],
        ],
        'buildings' => [
            'title' => 'Bauen und ausbauen',
            'intro' => 'Jedes Gebäude hat eine Aufgabe. Und jede Stufe macht es stärker.',
            'items' => [
                ['Wie baue ich etwas?', 'Tippe auf deinem Planeten auf ein freies Feld. Wähle ein Gebäude aus und tippe auf Bauen. Auf den Feldern mit Kristallen stehen nur Minen.'],
                ['Warum kann ich ein Gebäude nicht bauen?', 'Viele Gebäude brauchen zuerst ein anderes. Was fehlt, steht im Lexikon bei jedem Gebäude. Manchmal fehlt auch nur Energie, dann warte einen Moment.'],
                ['Welches Gebäude ist am wichtigsten?', 'Die Kommandozentrale. Je höher ihre Stufe, desto schneller baust du und desto mehr Energie bekommst du. Halte sie immer gut ausgebaut.'],
                ['Kann ich mehrere Ausbauten planen?', 'Ja. Im Fenster eines Gebäudes kannst du die nächsten Stufen in die Warteschlange legen. Sie starten von selbst, und bezahlt wird erst beim Start.'],
                ['Geht es auch schneller?', 'Ja. Eine höhere Kommandozentrale spart bei jedem Bau Zeit. Mit Solarion überspringst du Wartezeit sofort.'],
            ],
        ],
        'drones' => [
            'title' => 'Drohnen',
            'intro' => 'Drohnen sind deine Hände im All. Jede kann etwas anderes.',
            'items' => [
                ['Wie bekomme ich Drohnen?', 'Baue eine Drohnenfabrik. Tippe darauf, wähle eine Drohne und gib die Anzahl ein. Neue Arten schaltest du im Mutterschiff im Labor frei.'],
                ['Welche Drohnen gibt es?', 'Frachter tragen Rohstoffe. Späher sehen nach, was auf anderen Planeten steht. Kampfdrohnen greifen an und verteidigen. Siedler nehmen neue Planeten ein. Bergbaudrohnen holen Erz von Asteroiden.'],
                ['Warum kann ich keine mehr bauen?', 'Entweder fehlt Energie, oder dein Hangar ist voll. Baue den Drohnenhangar aus, dann ist wieder Platz.'],
                ['Kosten viele Drohnen etwas?', 'Ja, sehr große Flotten brauchen laufend Energie. Eine kleine oder mittlere Flotte ist kostenlos.'],
                ['Was ist die Drohnenwerkstatt?', 'Dort baust du Module in deine Drohnen ein, zum Beispiel mehr Laderaum oder stärkere Waffen. So entsteht dein eigenes Modell.'],
            ],
        ],
        'starmap' => [
            'title' => 'Sternenkarte und Flüge',
            'intro' => 'Hier siehst du die Galaxie und schickst deine Flotten los.',
            'items' => [
                ['Wie benutze ich die Karte?', 'Tippe links im Menü auf die Satellitenschüssel. Mit dem Finger oder der Maus verschiebst du die Karte. Tippe auf einen Planeten, und du siehst, was du dort tun kannst.'],
                ['Wie schicke ich eine Flotte los?', 'Tippe auf einen Planeten und wähle zum Beispiel Spähen, Angreifen oder Besetzen. Gib ein, wie viele Drohnen fliegen sollen, und schicke sie ab.'],
                ['Wie lange dauert ein Flug?', 'Das hängt von der Entfernung ab und davon, wie schnell deine Drohnen sind. Die langsamste Drohne bestimmt das Tempo. Die Ankunftszeit siehst du vor dem Start.'],
                ['Was kann ich dort noch entdecken?', 'Asteroiden mit Erz, Trümmerfelder mit Beute, geheime Verstecke und Wurmlöcher. Durch ein Wurmloch kommen deine Flotten viel schneller ans andere Ende.'],
                ['Wo sehe ich meine Flotten?', 'Auf der Sternenkarte fliegen sie als kleine Symbole. In deinem Radar steht, wann sie ankommen.'],
            ],
        ],
        'planets' => [
            'title' => 'Neue Planeten',
            'intro' => 'Mit jedem Planeten wird dein Reich größer und stärker.',
            'items' => [
                ['Wie bekomme ich einen zweiten Planeten?', 'Erforsche im Mutterschiff im Labor den Siedler. Produziere ihn in deiner Drohnenfabrik und schicke ihn auf der Sternenkarte mit Besetzen zu einem freien Planeten.'],
                ['Warum kann ich einen Planeten nicht besetzen?', 'Meistens fehlt der Siedler, die Forschung für den Rohstoff des Planeten, oder ein Schild schützt ihn. Das Spiel nennt dir den Grund, wenn du auf den Planeten tippst.'],
                ['Kann mir jemand einen Planeten wegnehmen?', 'Ja, aber nie deinen Hauptplaneten. Den bewacht dein Mutterschiff. Die anderen schützt du mit Drohnen, Türmen und Schilden.'],
                ['Wie wechsle ich zwischen meinen Planeten?', 'Klappe links das Menü auf und wähle oben den Planeten aus. Mit dem Stift daneben gibst du ihm einen eigenen Namen.'],
            ],
        ],
        'battle' => [
            'title' => 'Kämpfen',
            'intro' => 'Wer gut plant, gewinnt. Glück spielt keine Rolle.',
            'items' => [
                ['Wie greife ich an?', 'Spähe den Planeten zuerst aus. Tippe dann auf Angreifen und wähle deine Kampfdrohnen. Der Kampf-Simulator sagt dir vorher, ob du gewinnst.'],
                ['Wer gewinnt einen Kampf?', 'Das Spiel vergleicht den Angriff deiner Flotte mit der Verteidigung des Gegners. Die höhere Zahl gewinnt. Je größer dein Vorsprung ist, desto weniger Drohnen verlierst du.'],
                ['Was bringt ein Sieg?', 'Deine Drohnen nehmen Rohstoffe mit, so viele, wie sie tragen können. Dazu bekommst du Erfahrung.'],
                ['Warum darf ich manche Spieler nicht angreifen?', 'Neulinge und viel schwächere Spieler sind geschützt. So bleibt das Spiel fair. Such dir ein Ziel auf Augenhöhe, oder kämpfe gegen Piraten.'],
                ['Kann ich den Kampf ansehen?', 'Ja. Öffne im Postfach die Kampfberichte und tippe auf Ansehen. Du kannst eine Schlacht dort auch mit anderen teilen.'],
            ],
        ],
        'defense' => [
            'title' => 'Dich schützen',
            'intro' => 'So bleiben deine Planeten sicher, auch in der Nacht.',
            'items' => [
                ['Wie verteidige ich meinen Planeten?', 'Baue Raketentürme und Schildgeneratoren, und lasse Drohnen mit viel Verteidigung zu Hause. Alles zusammen zählt, wenn dich jemand angreift.'],
                ['Was ist ein Schild?', 'Ein Schild hält alle Angriffe ab, solange er läuft. Du schaltest ihn mit Solarion für einen deiner Planeten ein.'],
                ['Woher weiß ich, dass jemand kommt?', 'Das Spiel warnt dich mit einem Zeichen, einem Ton und auf Wunsch mit einer Nachricht auf dein Handy. Ein guter Sensorturm zeigt dir fremde Flotten früher.'],
                ['Ich fahre in den Urlaub. Was nun?', 'Schalte in den Einstellungen den Urlaubsmodus ein. Dann kann dich niemand angreifen. Dafür steht auf deinen Planeten alles still.'],
                ['Was mache ich, wenn ich verloren habe?', 'Nicht aufgeben! Dein Hauptplanet gehört immer dir. Baue neue Drohnen, verstärke deine Türme und bitte deine Allianz um Hilfe.'],
            ],
        ],
        'espionage' => [
            'title' => 'Spionage',
            'intro' => 'Wer mehr weiß, macht weniger Fehler. Schau nach, bevor du handelst.',
            'items' => [
                ['Wie spähe ich jemanden aus?', 'Tippe auf der Sternenkarte auf seinen Planeten und wähle Spähen. Schicke ein paar Späher los. Der Bericht kommt danach in dein Postfach.'],
                ['Wo finde ich die Berichte?', 'Im Postfach unter Spionage. Sie haben dort ihren eigenen Platz und liegen nicht mehr bei den Kampfberichten.'],
                ['Warum kommen meine Späher nicht zurück?', 'Der Gegner hat sie entdeckt. Das passiert, wenn seine Aufklärung besser ist. Schicke mehr oder bessere Späher.'],
                ['Was ist ein Horchposten?', 'Ein kleines verstecktes Gerät auf einem fremden Planeten. Es schickt dir regelmäßig Berichte. Setze beim Spähen den Haken bei Horchposten verstecken.'],
                ['Kann mich auch jemand ausspähen?', 'Ja. Ein hoher Sensorturm und eigene Späher helfen dagegen. Unter Spionage kannst du deine Planeten nach fremden Horchposten durchsuchen.'],
            ],
        ],
        'mothership' => [
            'title' => 'Mutterschiff und Forschung',
            'intro' => 'Dein Mutterschiff ist Lager, Labor und Zuhause zugleich.',
            'items' => [
                ['Was mache ich im Mutterschiff?', 'Du erforschst neue Drohnen und Rohstoffe, lagerst Fracht und schließt Missionen ab. Tippe links im Menü auf die Rakete.'],
                ['Wie bringe ich etwas dorthin?', 'Mit dem Handelsposten. Tippe darauf und schicke Rohstoffe oder Drohnen zum Mutterschiff. Für Rohstoffe brauchst du Frachter.'],
                ['Was sind Technologien?', 'Verbesserungen für dein ganzes Reich, zum Beispiel schnellere Flüge oder stärkere Waffen. Es läuft immer nur eine Forschung gleichzeitig.'],
                ['Was sind Missionen?', 'Die Missionszentrale bittet dich um Rohstoffe. Lieferst du sie rechtzeitig, bekommst du Energie und Erfahrung. Neue Missionen findest du im Postfach.'],
                ['Was sind Expeditionen?', 'Du schickst Drohnen zu einem fernen Stern. Von dort bringen sie Solarion und Erfahrung mit.'],
            ],
        ],
        'alliance' => [
            'title' => 'Allianzen',
            'intro' => 'Allein bist du gut. Zusammen seid ihr richtig stark.',
            'items' => [
                ['Was bringt mir eine Allianz?', 'Mitglieder greifen sich nicht an. Ihr schickt euch Rohstoffe und Drohnen, sprecht im Chat und besiegt gemeinsam große Gegner.'],
                ['Wie trete ich einer bei?', 'Tippe links auf das Zeichen mit den Personen. Dort siehst du alle Allianzen und kannst beitreten oder dich bewerben. Du kannst auch selbst eine gründen.'],
                ['Was sind Weltraumbosse?', 'Riesige Gegner, die für einen allein zu stark sind. Greift gemeinsam an. Der Schaden bleibt, und jeder bekommt seinen Anteil an der Belohnung.'],
                ['Wie schicke ich jemandem Energie?', 'Öffne deine Allianz und tippe auf Hilfe. Wähle ein Mitglied, gib die Menge ein und tippe auf Geben. Die Energie kommt sofort an. Jeder kann an einem Tag nur eine bestimmte Menge bekommen, und neue Mitglieder warten zuerst einen Tag.'],
                ['Ich habe zu wenig Energie. Was nun?', 'Bitte deine Allianz darum. Unter Hilfe schreibst du, wie viel du brauchst und wofür. Alle Mitglieder sehen deinen Wunsch und können dir etwas geben.'],
                ['Was ist die Allianz-Kasse?', 'Ein gemeinsamer Topf voller Energie. Jeder darf einzahlen. Anführer und Offiziere geben sie an Mitglieder weiter oder bauen damit Großbauten.'],
                ['Wie beschütze ich einen Freund?', 'Öffne deine Allianz und tippe auf Verteidigung. Suche seinen Planeten aus und schicke eine Flotte hin. Deine Drohnen bleiben dort und kämpfen mit, wenn jemand angreift. Du kannst auch einen Schild schenken.'],
                ['Gehören mir die Drohnen dann noch?', 'Ja. Du kannst sie jederzeit zurückrufen. Verlierst du im Kampf Drohnen, sind diese aber weg. Verlässt einer von euch die Allianz, fliegt die Flotte von selbst nach Hause.'],
                ['Ich werde angegriffen! Wer hilft mir?', 'Tippe in deiner Allianz unter Verteidigung auf Um Hilfe rufen. Alle Mitglieder bekommen sofort eine Nachricht und sehen, wann der Angriff ankommt.'],
                ['Wie greife ich mit Freunden zusammen an?', 'Tippe links im Menü auf Flotten. Greift ein Freund oder ein Mitglied deiner Allianz gerade etwas an, tippe dort auf Mit angreifen und wähle deine Drohnen. Alle Flotten kommen gleichzeitig an und kämpfen gemeinsam. Die Beute wird geteilt.'],
                ['Was ist der rote Alarm?', 'Anführer und Offiziere lösen ihn aus, wenn es ernst wird. Dann verteidigen sich alle Planeten der Allianz eine Zeit lang besser. Bezahlt wird aus der Kasse.'],
                ['Wie ändern wir das Logo der Allianz?', 'Der Anführer öffnet die Allianz und tippt auf Bearbeiten. Dort sucht er ein Wappen aus oder lädt ein eigenes Bild hoch.'],
                ['Was sind Großbauten?', 'Gewaltige Anlagen, für die alle Mitglieder spenden. Ist eine Stufe fertig, wirkt sie für die ganze Allianz.'],
                ['Was ist ein Allianzkrieg?', 'Zwei Allianzen kämpfen eine Zeit lang um Punkte. Die Führung erklärt den Krieg. Am Ende gewinnt die Seite mit den meisten Punkten.'],
            ],
        ],
        'trade' => [
            'title' => 'Handel und Aufträge',
            'intro' => 'Du musst nicht kämpfen, um reich zu werden.',
            'items' => [
                ['Wie funktioniert der Marktplatz?', 'Du verkaufst, was du zu viel hast, und kaufst, was dir fehlt. Bezahlt wird mit Energie. Verkaufen kannst du, was im Mutterschiff oder auf dem Hauptplaneten liegt.'],
                ['Wie kommt gekaufte Ware zu mir?', 'Frachter bringen sie zu deinem Mutterschiff. Unterwegs können sie überfallen werden. Schicke Begleitschutz mit, wenn die Ladung wertvoll ist.'],
                ['Was ist die Söldner-Börse?', 'Dort geben Spieler einander Aufträge: etwas liefern, einen Konvoi begleiten oder einen Planeten ausspähen. Wer den Auftrag erfüllt, bekommt den Lohn.'],
                ['Was ist ein Kopfgeld?', 'Auf sehr mächtige Spieler wird Energie ausgesetzt. Wer ihre Flotten zerstört, bekommt einen Teil davon.'],
            ],
        ],
        'rewards' => [
            'title' => 'Belohnungen und Aufgaben',
            'intro' => 'Hier bekommst du etwas geschenkt. Schau jeden Tag vorbei.',
            'items' => [
                ['Was bekomme ich jeden Tag?', 'Ein Geschenk für deinen Besuch und neue Aufgaben. Kommst du jeden Tag, wird das Geschenk immer größer.'],
                ['Wie steige ich auf?', 'Für fast alles bekommst du Erfahrung: bauen, forschen, kämpfen und Missionen. Ist der Balken oben rechts voll, steigst du eine Stufe auf.'],
                ['Was sind Erfolge?', 'Ziele, die du nebenbei erreichst. Du bekommst dafür Titel, die alle in deinem Profil sehen können.'],
                ['Was ist die Geschichte?', 'Ein Abenteuer in mehreren Kapiteln, mit Kommandantin Voss und mir. Tippe links auf das offene Buch.'],
                ['Was ist eine Saison?', 'Eine schnelle Runde in einer eigenen Galaxie. Alle fangen dort bei null an. Dein Hauptspiel läuft daneben ganz normal weiter.'],
            ],
        ],
        'account' => [
            'title' => 'Konto und Hilfe',
            'intro' => 'Einstellungen, App, Sicherheit und wo du Hilfe bekommst.',
            'items' => [
                ['Wie bekomme ich das Spiel auf mein Handy?', 'Öffne es im Browser und füge es zum Startbildschirm hinzu. Dann startet es wie eine App und kann dir Nachrichten schicken, wenn du das erlaubst.'],
                ['Wie ändere ich mein Profilbild?', 'Tippe oben rechts auf das Zahnrad und dann auf Profil. Suche dir ein Bild aus oder lade ein eigenes hoch. Alle Spieler können es sehen.'],
                ['Wo stelle ich Ton und Stimme ein?', 'Tippe oben rechts auf das Zahnrad. Dort findest du Musik, Geräusche, Sprachausgabe und Benachrichtigungen.'],
                ['Jemand ist gemein zu mir. Was kann ich tun?', 'Tippe auf die kleine Fahne neben der Nachricht oder im Profil. Unser Team sieht sich das an, und niemand erfährt, dass du es warst. Du kannst den Spieler auch blockieren.'],
                ['Was passiert, wenn jemand schummelt?', 'Das Spiel erkennt auffällige Spieler und sagt unserem Team Bescheid. Ein Mensch sieht sich jeden Fall an. Wer wirklich schummelt, wird gesperrt.'],
                ['Wo bekomme ich Hilfe?', 'Im Forum helfen dir andere Spieler. Geht es um dein Konto oder eine Zahlung, schreibe dem Support. Den liest nur unser Team.'],
                ['Wie lösche ich mein Konto?', 'In den Einstellungen unter Profil, ganz unten. Überlege es dir gut: Danach ist alles weg und kommt nicht wieder.'],
            ],
        ],
    ],
];
