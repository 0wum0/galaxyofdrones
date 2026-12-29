@php
    $model = app(App\Support\LanguageModel::class);
    $services = config('game.story.is_enabled')
        ? array_map(fn ($provider) => App\Support\LanguageModel::PROVIDERS[$provider]['title'], $model->providers())
        : [];
    $hasAds = App\Game\AdManager::isEnabled();
@endphp

<h2>Wer ist verantwortlich?</h2>
@include('legal.address')

<h2>Kurz gesagt</h2>
<p>
    Wir speichern nur, was das Spiel braucht. Es gibt keine fremden Statistik-Dienste.
    @if ($hasAds)
        Werbung siehst du nur, wenn du sie selbst startest.
    @else
        Es gibt keine Werbung und kein Tracking.
    @endif
    Schriften,
    Symbole und Bilder kommen von unserem eigenen Server. Dein Konto kannst du jederzeit selbst löschen.
</p>

<h2>Besuch der Website</h2>
<p>
    Die Website läuft bei Hostinger (Hostinger International Ltd., 61 Lordou Vironos Street, 6023 Larnaca, Zypern). Der
    Server verarbeitet bei jedem Aufruf deine IP-Adresse, Datum und Uhrzeit, die aufgerufene Adresse und die Angaben
    deines Browsers. Das ist nötig, um die Seite auszuliefern und Angriffe abzuwehren (Art. 6 Abs. 1 Buchst. f DSGVO,
    unser berechtigtes Interesse ist ein sicherer Betrieb).
</p>
<p>
    Hostinger verarbeitet die Daten in unserem Auftrag (Art. 28 DSGVO). Die Verbindung zur Website ist verschlüsselt. Tritt
    im Spiel ein Fehler auf, schreibt der Server ein technisches Protokoll. Darin kann die Nummer deines Kontos stehen. Diese
    Protokolle löschen wir nach 14 Tagen.
</p>

<h2>Dein Konto und das Spiel</h2>
<p>Für dein Konto und das Spielen speichern wir:</p>
<ul>
    <li>Benutzername, E-Mail-Adresse und dein Passwort (nur verschlüsselt als Prüfwert)</li>
    <li>Zeitpunkt der Registrierung und der letzten Anmeldung sowie deine Einstellungen</li>
    @if (config('game.statistic.is_enabled'))
        <li>an welchen Tagen du gespielt hast, ohne Uhrzeit und für höchstens 100 Tage (siehe „Auswertung“)</li>
    @endif
    <li>deinen Spielstand, zum Beispiel Planeten, Flotten, Kämpfe, Handel und Allianz</li>
    <li>deine Nachrichten an andere Spieler und im Allianz-Chat</li>
    <li>deine Beiträge im Forum und deine Anfragen an den Support</li>
</ul>
<p>
    Ohne diese Daten kann das Spiel nicht funktionieren, und wir können dir kein Konto geben (Art. 6 Abs. 1 Buchst. b
    DSGVO). Andere Spieler sehen deinen
    Benutzernamen und deinen Spielstand, aber nie deine E-Mail-Adresse.
    @if (config('game.news.is_enabled') && config('game.news.is_public'))
        Benutzernamen können auch in den Neuigkeiten auf der Startseite stehen.
    @endif
</p>
<p>
    Wir schicken dir E-Mails, um deine Adresse zu bestätigen oder dein Passwort zurückzusetzen. Benachrichtigungen über
    neue Nachrichten kannst du in den Einstellungen abschalten.
</p>
<p>
    Die Spielleitung kann Nachrichten und den Allianz-Chat einsehen. Das tun wir nur, wenn es einen Anlass gibt, zum Beispiel
    eine Meldung oder einen technischen Fehler (Art. 6 Abs. 1 Buchst. f DSGVO, unser Interesse ist ein sicheres Miteinander).
    Schreib deshalb nichts Vertrauliches in die Nachrichten.
</p>
<p>
    Bist du unter 16 Jahre alt? Dann sprich bitte mit deinen Eltern, bevor du ein Konto anlegst.
</p>

<h2>Wenn du uns schreibst</h2>
<p>
    Schreibst du uns eine E-Mail, nutzen wir deine Angaben nur, um dir zu antworten (Art. 6 Abs. 1 Buchst. b oder f DSGVO,
    unser Interesse ist die Antwort auf deine Frage). Das Postfach liegt ebenfalls bei Hostinger. Wir löschen die E-Mail,
    wenn alles geklärt ist und keine gesetzliche Pflicht zur Aufbewahrung besteht.
</p>

<h2>Cookies und Speicher im Browser</h2>
<p>
    Wir setzen nur technisch nötige Cookies: für die Sitzung, den Schutz vor gefälschten Anfragen, das
    Angemeldet-Bleiben und die gewählte Galaxie. Einstellungen wie Ton und Effekte sowie Bilder für die App liegen im
    Speicher deines Browsers. Eine Einwilligung ist dafür nicht nötig (§ 25 Abs. 2 TDDDG).
</p>
<p>
    Das Cookie für die Sitzung läuft ab, wenn du eine Weile nichts machst. Das Cookie zum Angemeldet-Bleiben gilt höchstens
    400 Tage und verschwindet, wenn du dich abmeldest. Du kannst alles auch jederzeit in deinem Browser löschen.
</p>

<h2>Sprachausgabe</h2>
<p>
    Viele Sätze sind fertige Aufnahmen von unserem Server, die mit einer Sprach-KI erzeugt wurden. Dafür gehen keine Daten von
    dir an andere. Die übrigen Sätze spricht dein Browser. Wir nehmen dafür eine Stimme, die auf deinem Gerät liegt. Gibt es keine, kann der Browser den Text an seinen Hersteller schicken, zum Beispiel an
    Google oder Microsoft. Darauf haben wir keinen Einfluss. Wir selbst nehmen keinen Ton auf.
</p>

@if (config('game.push.is_enabled'))
    <h2>Push-Nachrichten</h2>
    <p>
        Nur wenn du sie einschaltest, speichern wir die Push-Adresse deines Geräts. Die verschlüsselte Nachricht läuft über
        den Dienst deines Browsers, zum Beispiel von Google, Apple, Mozilla oder Microsoft, auch in den USA. Grundlage ist
        deine Einwilligung (Art. 6 Abs. 1 Buchst. a DSGVO). Du kannst sie in den Einstellungen jederzeit abschalten.
    </p>
@endif

@if (config('game.statistic.is_enabled'))
    <h2>Auswertung</h2>
    <p>
        Wir zählen, wie viele Spieler an einem Tag da waren, ob neue Spieler wiederkommen und welche Teile des Spiels genutzt
        werden. Dafür merken wir uns zu deinem Konto den Tag und werten den Spielstand aus. Das geschieht nur auf unserem
        Server, und wir sehen dabei nur Summen (Art. 6 Abs. 1 Buchst. f DSGVO, unser Interesse ist, das Spiel zu verbessern).
        Du kannst dem widersprechen.
    </p>
@endif

@if (config('game.share.is_enabled'))
    <h2>Geteilte Schlachten</h2>
    <p>
        Teilst du eine Schlacht, kann sie jeder mit dem Link ansehen. Zu sehen sind dein Benutzername, die Drohnen, die
        getroffenen Gebäude und das Ergebnis. Den Namen des anderen Spielers sehen nur angemeldete Spieler. Wir zählen, wie
        oft der Link geöffnet wird, aber nicht von wem. Du kannst den Link im Kampfbericht jederzeit abschalten (Art. 6
        Abs. 1 Buchst. f DSGVO, unser Interesse ist der Austausch über das Spiel).
    </p>
@endif

<h2>Discord</h2>
<p>
    Trägst du in den Einstellungen einen eigenen Discord-Webhook ein, schicken wir deine gewählten Spielereignisse an
    Discord (Discord Netherlands B.V., Niederlande, und Discord Inc., USA). Das geschieht nur auf deinen Wunsch und lässt sich dort wieder abschalten.
    @if (config('game.news.is_enabled') && config('game.news.discord_url'))
        Außerdem erscheinen die Neuigkeiten aus der Galaxie mit den Benutzernamen in unserem eigenen Discord-Kanal
        (Art. 6 Abs. 1 Buchst. f DSGVO, unser Interesse ist der Austausch in der Gemeinschaft).
    @endif
</p>

@if ($services)
    <h2>Schlachtberichte mit künstlicher Intelligenz</h2>
    <p>
        Manche Schlachtberichte erzählt eine Sprach-KI. Dafür schicken wir die Fakten der Schlacht mit den Benutzernamen
        und den Namen der Planeten an: {{ implode(', ', $services) }}. Die Anbieter können in den USA sitzen.
        E-Mail-Adressen und private Nachrichten geben wir nicht weiter. Grundlage ist unser berechtigtes Interesse an
        abwechslungsreichen Berichten (Art. 6 Abs. 1 Buchst. f DSGVO).
    </p>
@endif

@if (config('game.referral.is_enabled'))
    <h2>Freunde einladen</h2>
    <p>
        Im Einladungslink steht der Benutzername der einladenden Person. Kommst du über so einen Link, merken wir uns das
        für die Sitzung. Legst du dann ein Konto an, speichern wir, wer dich eingeladen hat. Diese Person sieht deinen
        Benutzernamen und deine Stufe und bekommt eine Belohnung im Spiel (Art. 6 Abs. 1 Buchst. f DSGVO, unser Interesse
        ist, dass Freunde zusammen spielen). An WhatsApp oder andere Dienste geht nur etwas, wenn du selbst dort teilst.
    </p>
@endif

@if ($hasAds)
    <h2>Freiwillige Werbung</h2>
    <p>
        Du kannst Werbung ansehen und bekommst dafür Solarion. Erst wenn du darauf tippst und zustimmst, lädt dein Browser die
        Werbung von Google (Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland). Google bekommt dann deine
        IP-Adresse und Angaben zu deinem Gerät und kann Cookies setzen, auch in den USA (Art. 6 Abs. 1 Buchst. a DSGVO, § 25
        Abs. 1 TDDDG). Wir bitten Google um Werbung, die nicht auf deine Person zugeschnitten ist. Wir selbst merken uns
        {{ App\Game\AdManager::KEEP_DAYS }} Tage, wann du Werbung gesehen hast. Ohne Werbung kannst du genauso spielen. Deine
        Zustimmung widerrufst du, indem du keine Werbung mehr startest und die Daten der Website im Browser löschst. Mehr dazu:
        <a href="https://policies.google.com/technologies/partner-sites?hl=de" target="_blank" rel="noopener">Google</a>.
    </p>
@endif

@if (config('game.shop.is_enabled'))
    <h2>Käufe im Shop</h2>
    <p>
        Du bezahlst auf der Seite von Stripe (Stripe Payments Europe, Limited, 1 Grand Canal Street Lower, Dublin, Irland) oder
        PayPal (PayPal (Europe) S.à r.l. et Cie, S.C.A., 22-24 Boulevard Royal, L-2449 Luxemburg). Dort gibst du deine
        Zahlungsdaten ein, wir sehen sie nie. Wir schicken dem Anbieter das Paket, den Preis und eine zufällige Nummer. Wir
        speichern zu deinem Konto Paket, Preis, Zeit, Zahlungsart, deine Zustimmung und die Nummer der Zahlung (Art. 6 Abs. 1
        Buchst. b DSGVO). Belege müssen wir nach Steuer- und Handelsrecht bis zu zehn Jahre aufheben (Art. 6 Abs. 1 Buchst. c
        DSGVO). Löschst du dein Konto, bleibt der Kauf deshalb ohne deinen Namen gespeichert.
    </p>
    <p>
        Widerrufst du über das Formular, bekommen wir deinen Namen, deine E-Mail-Adresse und die Nummer des Kaufs per E-Mail.
    </p>
@endif

<h2>Forum und Support</h2>
<p>
    Was du im Forum schreibst, können alle Spieler zusammen mit deinem Benutzernamen lesen. Du kannst deine Beiträge ändern oder
    löschen. Löschst du dein Konto, bleiben die Beiträge ohne deinen Namen stehen, damit die Gespräche verständlich bleiben.
</p>
<p>
    Anfragen an den Support liest nur unser Team. Fragen zu deinem Konto oder zu Zahlungen sehen darin nur die Administratoren.
    Geschlossene Anfragen löschen wir nach {{ App\Game\ModerationManager::KEEP_DAYS }} Tagen (Art. 6 Abs. 1 Buchst. b und f
    DSGVO, unser Interesse ist ein Austausch unter den Spielern und schnelle Hilfe).
</p>

<h2>Meldungen und Sperren</h2>
<p>
    Wird ein Spieler gemeldet, speichern wir die Meldung mit Grund, beiden Spielern und einer Kopie des gemeldeten Textes.
    Wer gemeldet hat, erfährt der andere nicht. Erledigte Meldungen löschen wir nach
    {{ App\Game\ModerationManager::KEEP_DAYS }} Tagen (Art. 6 Abs. 1 Buchst. c und f DSGVO, unser Interesse ist ein faires
    Miteinander).
</p>

<h2>Wer bekommt Daten, und gehen sie in die USA?</h2>
<p>
    Wir verkaufen keine Daten. Außer den hier genannten Diensten bekommt sie nur, wer sie nach dem Gesetz verlangen darf, zum
    Beispiel eine Behörde.
</p>
<p>
    Einige der genannten Dienste sitzen in den USA oder haben dort Server. Für Unternehmen, die nach dem EU-US Data Privacy
    Framework zertifiziert sind, hat die EU-Kommission ein angemessenes Schutzniveau festgestellt (Art. 45 DSGVO). Bei anderen
    sind die Standardvertragsklauseln der EU die Grundlage (Art. 46 DSGVO). Trotzdem können Behörden in den USA unter Umständen
    auf Daten zugreifen. Schreib uns, wenn du mehr dazu wissen möchtest.
</p>

<h2>Wie lange speichern wir?</h2>
<p>
    Deine Daten bleiben gespeichert, solange es dein Konto gibt. Löschst du es in den Einstellungen unter „Profil“,
    verschwinden Konto, Spielstand und Nachrichten sofort. In Texten anderer Spieler ersetzen wir deinen Namen. In den
    Sicherungen auf unserem Server sind die Daten noch höchstens
    {{ max(1, (int) config('game.backup.keep_days')) + 1 }} Tage enthalten. Damit eine Sicherung ein gelöschtes Konto nicht
    zurückbringt, merken wir uns {{ App\Game\AccountManager::KEEP_DAYS }} Tage lang nur dessen Nummer.
</p>

<h2>Deine Rechte</h2>
<p>
    Du hast das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung und Übertragbarkeit deiner Daten.
    Verarbeitungen, die auf einem berechtigten Interesse beruhen, kannst du widersprechen. Eine Einwilligung kannst du
    jederzeit für die Zukunft widerrufen. Schreib uns dafür einfach eine E-Mail. Du kannst dich auch bei einer
    Datenschutz-Aufsichtsbehörde beschweren, zum Beispiel an deinem Wohnort.
</p>
<p>
    Entscheidungen mit rechtlicher Wirkung trifft bei uns kein Computer allein. Über Sperren entscheidet immer ein Mensch.
</p>

@if ($legal['privacy_text'])
    <h2>Weitere Hinweise</h2>
    <p>{!! nl2br(e($legal['privacy_text'])) !!}</p>
@endif

<h2>Änderungen</h2>
<p>
    Ändert sich das Spiel, passen wir diesen Text an. Stand: Dezember 2026.
</p>
