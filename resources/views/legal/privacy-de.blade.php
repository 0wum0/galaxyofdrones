@php
    $model = app(App\Support\LanguageModel::class);
    $services = config('game.story.is_enabled')
        ? array_map(fn ($provider) => App\Support\LanguageModel::PROVIDERS[$provider]['title'], $model->providers())
        : [];
    $translators = App\Game\ChatManager::isEnabled()
        ? array_map(fn ($provider) => App\Support\LanguageModel::PROVIDERS[$provider]['title'], app(App\Game\ChatManager::class)->providers())
        : [];
    $hasAds = App\Game\AdManager::isGoogleEnabled();
@endphp

<h2>Wer ist verantwortlich?</h2>
@include('legal.address')

<h2>Kurz gesagt</h2>
<p>
    Wir speichern nur, was das Spiel braucht. Es gibt keine fremden Statistik-Dienste.
    Werbung siehst du nur, wenn du sie selbst startest, und Werbung von Google nur, wenn du vorher zustimmst.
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
    <li>wenn du die Zwei-Faktor-Anmeldung einschaltest: den Schlüssel für deine App (verschlüsselt) und deine Notfall-Codes (als Prüfwert), bis du sie ausschaltest</li>
    <li>Zeitpunkt der Registrierung und der letzten Anmeldung sowie deine Einstellungen</li>
    @if (config('game.statistic.is_enabled'))
        <li>deine Spielzeit, und je Tag Spielzeit, Stunden, Zahl der Aktionen und Art des Geräts, höchstens 100 Tage (siehe „Auswertung“)</li>
        <li>wann du zuletzt da warst</li>
    @endif
    <li>deinen Spielstand, zum Beispiel Planeten, Flotten, Kämpfe, Handel und Allianz</li>
    <li>dein Profilbild und das Logo deiner Allianz, wenn ihr eines wählt</li>
    <li>was sich Mitglieder deiner Allianz schicken: Absender, Empfänger, Art und Wert, 60 Tage lang</li>
    <li>deine Nachrichten an andere Spieler und im Allianz-Chat</li>
    @if (App\Game\ChatManager::isEnabled())
        <li>deine Nachrichten und Reaktionen im globalen Chat, {{ config('game.chat.keep_days') }} Tage lang. Alle Spieler können sie lesen.</li>
    @endif
    <li>deine Beiträge im Forum und deine Anfragen an den Support</li>
</ul>
<p>
    Ohne diese Daten kann das Spiel nicht funktionieren, und wir können dir kein Konto geben (Art. 6 Abs. 1 Buchst. b
    DSGVO). Andere Spieler sehen deinen
    Benutzernamen, dein Profilbild und deinen Spielstand, aber nie deine E-Mail-Adresse. Mitglieder deiner Allianz sehen
    auch, ob du gerade online bist, wann du zuletzt da warst und was du für die Allianz gegeben hast.
    In der Rangliste und auf deiner Spielerkarte sehen alle Spieler deinen Platz, deine Erfolge, deine Planeten, die Zahl deiner
    Kämpfe an den letzten {{ App\Game\ProfileManager::DAYS }} Tagen und den Verlauf deiner Erfahrung. Diesen Verlauf speichern wir {{ App\Game\RankManager::KEEP_DAYS }} Tage. Dort steht auch, ob du
    gerade online bist. Das kannst du jederzeit in den Einstellungen unter „Profil“ abschalten (Art. 6 Abs. 1 Buchst. f DSGVO,
    unser Interesse ist, dass Spieler zueinander finden).
    Deine Freundesliste siehst nur du. Freunde sehen außerdem die Namen und Orte deiner Planeten und deine fliegenden Flotten, damit ihr euch helfen könnt. Wir merken uns, an welchem Tag ihr euch zuletzt etwas geschenkt habt. Freunde sehen, ob du online bist und wann du zuletzt da warst, solange du das nicht abgeschaltet hast.
    Beim Wochen-Turnier sehen alle deine Punkte und deinen Platz. Die Ergebnisse und Pokale bleiben gespeichert, bis du dein Konto löschst.
    @if (config('game.news.is_enabled') && config('game.news.is_public'))
        Benutzernamen können auch in den Neuigkeiten auf der Startseite stehen.
    @endif
</p>
<p>
    Wir schicken dir E-Mails, um deine Adresse zu bestätigen oder dein Passwort zurückzusetzen. Benachrichtigungen über
    neue Nachrichten und Neuigkeiten kannst du in den Einstellungen abschalten. Betrifft etwas Wichtiges dein Konto, zum Beispiel
    eine neue Adresse des Spiels, schreiben wir dir auch dann eine E-Mail (Art. 6 Abs. 1 Buchst. b DSGVO). Wir speichern, welche
    dieser E-Mails wir dir schon geschickt haben, damit du keine doppelt bekommst.
</p>
<p>
    Die Spielleitung kann Nachrichten und die Chats einsehen. Das tun wir nur, wenn es einen Anlass gibt, zum Beispiel
    eine Meldung oder einen technischen Fehler (Art. 6 Abs. 1 Buchst. f DSGVO, unser Interesse ist ein sicheres Miteinander).
    Schreib deshalb nichts Vertrauliches in die Nachrichten.
</p>
<p>
    Lädst du ein eigenes Bild hoch, verkleinert es schon dein Browser. Wir speichern nur das kleine Bild ohne Ort und andere
    versteckte Angaben. Jeder mit der Adresse des Bildes kann es sehen. Wählst du ein anderes oder löschst du dein Konto,
    löschen wir die Datei. Lade nur Bilder hoch, die du benutzen darfst. Unser Team kann unpassende Bilder entfernen.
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
    Speicher deines Browsers. Eine Einwilligung ist dafür nicht nötig (§ 25 Abs. 2 TDDDG). Nur wenn du Werbung zustimmst,
    kommen Cookies und ähnliche Kennungen von Google dazu (siehe <a href="#werbung">„Freiwillige Werbung von Google“</a>).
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

@if (config('game.return.is_enabled'))
    <h2>Erinnerungen per E-Mail</h2>
    <p>
        Nur wenn du im Spiel zugestimmt hast, schreiben wir dir, wenn du mehrere Tage nicht da warst: höchstens zwei E-Mails, jede
        mit einem Geschenk. Dafür nutzen wir deine E-Mail-Adresse, deinen Spielernamen und den Zeitpunkt deines letzten Besuchs, und
        wir merken uns, wann du zugestimmt hast. Grundlage ist deine Einwilligung (Art. 6 Abs. 1 Buchst. a DSGVO, § 7 Abs. 2 UWG).
        Du kannst sie jederzeit widerrufen: über den Link in jeder E-Mail oder in den Einstellungen unter „Profil“.
    </p>
@endif

<h2>Smartwatch</h2>
<p>
    Nur wenn du eine Uhr mit deinem Konto verbindest, speichern wir ihren Namen (das Modell), von ihrem Schlüssel nur
    einen Prüfwert und wann du sie zuletzt benutzt hast. Die App auf der Uhr lädt deinen Spielstand von unserem Server und
    speichert ihn auf der Uhr, bis du sie trennst. Grundlage ist die Erfüllung des Nutzungsvertrags (Art. 6 Abs. 1 Buchst. b DSGVO).
    In den Einstellungen unter „Smartwatch“ kannst du die Uhr jederzeit trennen, dann löschen wir diese Angaben.
</p>

@if (config('game.push.is_enabled'))
    <h2>Push-Nachrichten</h2>
    <p>
        Nur wenn du sie einschaltest, speichern wir die Push-Adresse deines Geräts. Du wählst selbst, worüber wir dich
        benachrichtigen, zum Beispiel abends über deine tägliche Belohnung. Dafür merken wir uns deine Tage in Folge. Die verschlüsselte Nachricht läuft über
        den Dienst deines Browsers, zum Beispiel von Google, Apple, Mozilla oder Microsoft, auch in den USA. In unserer App für
        Android läuft sie über Google. Grundlage ist
        deine Einwilligung (Art. 6 Abs. 1 Buchst. a DSGVO). Du kannst sie in den Einstellungen jederzeit abschalten.
    </p>
@endif

@if (config('game.statistic.is_enabled'))
    <h2>Auswertung</h2>
    <p>
        Wir messen, wie lange und in welchen Stunden eines Tages gespielt wird, wie viele Aktionen es gibt und ob am Handy, Tablet oder
        Computer. Dazu zählen wir, ob neue Spieler wiederkommen und welche Teile des Spiels genutzt werden. Die Spielleitung sieht
        Summen, wer gerade online ist, und eine Rangliste der Spieler mit der meisten Spielzeit. Das geschieht nur auf unserem Server, kein
        fremder Dienst bekommt etwas davon. Grundlage ist unser berechtigtes Interesse, das Spiel zu verbessern, den Betrieb zu planen und faire
        Regeln zu sichern (Art. 6 Abs. 1 Buchst. f DSGVO). Die Angaben zu den Tagen löschen wir nach 100 Tagen, die gesamte Spielzeit mit deinem
        Konto. Du kannst dem widersprechen.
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

@if ($translators)
    <h2>Übersetzung im Chat</h2>
    <p>
        Im Chat gibt es einen Knopf zum Übersetzen. Tippt jemand darauf, der die Nachricht lesen darf, schicken wir ihren Text an: {{ implode(', ', $translators) }}.
        Die Anbieter können in den USA sitzen. Benutzernamen, E-Mail-Adressen und private Nachrichten aus dem Postfach
        schicken wir dafür nicht mit. Schreib deshalb nichts Vertrauliches in den Chat. Die Übersetzung merken wir uns einen Tag lang. Grundlage ist unser berechtigtes Interesse daran,
        dass sich Spieler mit verschiedenen Sprachen verstehen (Art. 6 Abs. 1 Buchst. f DSGVO).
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

<h2 id="eigene-werbung">Eigene Werbung im Spiel</h2>
<p>
    Du kannst freiwillig Anzeigen ansehen, die wir selbst ins Spiel gestellt haben, und bekommst dafür Solarion. Bild, Video und Text kommen von
    unserem eigenen Server. Dabei gehen keine Daten an den Werbenden, und es werden keine Cookies gesetzt. Erst wenn du den Knopf
    in der Anzeige antippst, öffnet dein Browser die fremde Website. Dort gilt deren Datenschutzerklärung.
</p>
<p>
    Wir zählen, wie oft eine Anzeige angesehen und angetippt wurde, aber nicht, wer sie angetippt hat. Zu deinem Konto speichern wir {{ App\Game\AdManager::KEEP_DAYS }} Tage lang, wann du welche
    Anzeige gesehen hast, damit die Belohnung nur einmal kommt und die Grenze am Tag stimmt (Art. 6 Abs. 1 Buchst. b und f DSGVO, unser
    Interesse ist der Schutz vor Missbrauch).
</p>

<h2 id="werbung">Freiwillige Werbung von Google</h2>
@unless ($hasAds)
    <p><strong>Zurzeit ist die Werbung von Google ausgeschaltet, und dein Browser lädt nichts von Google.</strong> Sobald wir sie einschalten, gilt dieser Abschnitt.</p>
@endunless
<p>
    <strong>Was passiert?</strong> Du kannst freiwillig eine Werbung ansehen und bekommst dafür Solarion. Dafür nutzen wir Google
    AdSense mit den „H5 Games Ads“. Anbieter ist die Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland.
    Anzeigen laufen nie von selbst.
</p>
<p>
    <strong>Wann werden Daten übertragen?</strong> Erst wenn du auf „Werbung ansehen“ tippst und in dem Fenster danach zustimmst.
    Vorher gibt es keine Verbindung zu Google. Nach deiner Zustimmung lädt dein Browser das Programm von Google (von
    googlesyndication.com, doubleclick.net und weiteren Adressen von Google) und die Anzeige.
</p>
<p><strong>Welche Daten bekommt Google?</strong></p>
<ul>
    <li>deine IP-Adresse und daraus deinen ungefähren Ort, zum Beispiel das Land oder die Region</li>
    <li>Angaben zu Gerät, Betriebssystem, Browser, Sprache und Bildschirm</li>
    <li>die Adresse unserer Website, Datum und Uhrzeit</li>
    <li>welche Anzeige du gesehen, angetippt, zu Ende angesehen oder geschlossen hast</li>
    <li>Cookies und ähnliche Kennungen, die Google in deinem Browser speichert oder ausliest</li>
</ul>
<p>
    Deinen Benutzernamen, deine E-Mail-Adresse und deinen Spielstand geben wir nicht an Google. Bist du im selben Browser bei
    Google angemeldet, kann Google den Aufruf möglicherweise deinem Google-Konto zuordnen.
</p>
<p>
    <strong>Wofür?</strong> Um die Anzeige auszuliefern, die Häufigkeit zu begrenzen, zu messen, ob sie gesehen wurde, abzurechnen
    und Betrug zu verhindern. Wir bitten Google bei jeder Anzeige um <strong>nicht personalisierte Werbung</strong>. Sie richtet sich nach dem Inhalt
    der Seite und deinem ungefähren Ort, nicht nach deinem früheren Verhalten. Auch dafür nutzt Google Cookies oder ähnliche
    Kennungen, nämlich für Häufigkeit, zusammengefasste Berichte und den Schutz vor Betrug.
</p>
<p>
    <strong>Rechtsgrundlage</strong> ist deine Einwilligung (Art. 6 Abs. 1 Buchst. a DSGVO und für Cookies und ähnliche Techniken
    § 25 Abs. 1 TDDDG). Sie ist freiwillig. Ohne sie kannst du das ganze Spiel genauso nutzen, du bekommst nur das Solarion
    für die Werbung nicht. Bist du unter 16 Jahre alt, müssen deine Eltern zustimmen.
</p>
<p>
    <strong>Wer ist verantwortlich?</strong> Dafür, dass die Werbung eingebunden ist, sind wir verantwortlich. Was Google danach mit den
    Daten macht, entscheidet Google selbst und ist dafür eigener Verantwortlicher. Google kann Daten an die Google LLC in den USA und an
    beteiligte Werbepartner weitergeben. Google gibt an, nach dem EU-US Data Privacy Framework zertifiziert zu sein (Art. 45 DSGVO), und nutzt außerdem
    Standardvertragsklauseln (Art. 46 DSGVO).
</p>
<p>
    <strong>Wie lange?</strong> Nach eigenen Angaben macht Google Werbe-Protokolle unkenntlich, indem es Teile der IP-Adresse nach 9 Monaten und Cookie-Daten
    nach 18 Monaten entfernt. Einzelne Cookies können länger als ein Jahr gelten. Darauf haben wir keinen Einfluss. Wir selbst speichern
    zu deinem Konto {{ App\Game\AdManager::KEEP_DAYS }} Tage lang, wann du Werbung gestartet und zu Ende gesehen hast, damit die Belohnung nur einmal kommt und
    die Grenze am Tag stimmt (Art. 6 Abs. 1 Buchst. b und f DSGVO, unser Interesse ist der Schutz vor Missbrauch). Deine Zustimmung mit Datum liegt nur im Speicher deines Browsers.
</p>
<p>
    <strong>So nimmst du deine Zustimmung zurück:</strong> mit dem Knopf hier oder im Spiel in den Einstellungen unter „Profil“ und im
    Shop. Das gilt ab sofort für dieses Gerät. Wir löschen dann die Kennungen, die Google auf unserer Website gespeichert hat.
    Cookies auf den Adressen von Google selbst löschst du in deinem Browser. Was vorher war, bleibt erlaubt.
</p>
@include('partials.ad-consent')
<p>
    Mehr dazu von Google:
    <a href="https://policies.google.com/technologies/partner-sites?hl=de" target="_blank" rel="noopener">So nutzt Google Daten von Partner-Websites</a>,
    <a href="https://policies.google.com/privacy?hl=de" target="_blank" rel="noopener">Datenschutzerklärung</a>,
    <a href="https://policies.google.com/technologies/ads?hl=de" target="_blank" rel="noopener">Werbung und Cookies</a>,
    <a href="https://myadcenter.google.com/?hl=de" target="_blank" rel="noopener">Einstellungen für Werbung</a>.
</p>

<h2 id="app">Google in der Android-App</h2>
<p>
    Dieser Abschnitt gilt nur in unserer Android-App ab Version 1.1. Anbieter ist jeweils die Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland.
</p>
<p>
    <strong>Google Play:</strong> Lädst du die App bei Google Play, verarbeitet Google dein Google-Konto, dein Gerät und die Installation in eigener
    Verantwortung. Wir sehen dort nur Zahlen und, wenn du in Android das Teilen von Nutzungs- und Diagnosedaten erlaubst, Berichte über Abstürze ohne deinen
    Namen. Schreibst du eine Bewertung, sehen wir sie mit dem Namen, den Google dazu anzeigt (Art. 6 Abs. 1 Buchst. f DSGVO, unser Interesse ist eine App ohne Fehler).
</p>
<p>
    <strong>Kein Google-Login:</strong> Im Spiel meldest du dich nur mit deinem Spielkonto an. Wir bekommen weder den Namen noch die E-Mail-Adresse
    deines Google-Kontos.
</p>
<p>
    <strong>Werbung (Google AdMob):</strong> Sie läuft nur, wenn du auf „Werbung ansehen“ tippst. Google fragt dich dann in einem eigenen Fenster
    nach deiner Zustimmung. Dafür und für die Anzeige bekommt Google deine IP-Adresse und daraus deinen ungefähren Ort, Angaben zu Gerät und App, die Werbe-ID deines
    Handys und eine Kennung für unsere App (App-Set-ID), welche Anzeige du gesehen oder angetippt hast und technische Daten, zum Beispiel über Abstürze. Ob die Werbung auf dich zugeschnitten ist, entscheidest du in dem Fenster. Rechtsgrundlage ist deine
    Einwilligung (Art. 6 Abs. 1 Buchst. a DSGVO, § 25 Abs. 1 TDDDG). Du änderst sie im Shop oder in den Einstellungen unter „Profil“. Die
    Werbe-ID kannst du in den Einstellungen von Android löschen. Alles andere steht unter <a href="#werbung">Werbung von Google</a>.
</p>
<p>
    <strong>Käufe (Google Play):</strong> Bezahlst du in der App, schließt du den Kauf über Google Play ab, zum Beispiel mit Google Pay. Deine
    Zahlungsdaten sehen wir nie. Google bekommt von uns das Paket und zwei Kennungen ohne deinen Namen. Wir bekommen die
    Bestellnummer und ob bezahlt wurde, und speichern beides mit Paket, Zeit und deiner Zustimmung zu deinem Konto (Art. 6 Abs. 1 Buchst. b und c DSGVO).
    Beim Start fragt die App Google Play, ob noch ein bezahltes Paket offen ist.
</p>
<p>
    <strong>Google Play Games:</strong> Hast du dort ein Profil, meldet dich Google beim Start der App von selbst an, sonst erst wenn du im Spiel auf
    „Verbinden“ tippst. Dann übertragen wir an dein Profil dort deine Erfolge, deine Erfahrung, deine gewonnenen Schlachten und die Zahl deiner Planeten. Wer das sehen kann,
    stellst du in Google Play Games ein. Rechtsgrundlage ist unser Interesse, die üblichen Funktionen von Android-Spielen anzubieten (Art. 6 Abs. 1 Buchst. f DSGVO).
    Dein Profil von Google verbinden wir nicht mit deinem Spielkonto, und wir speichern nichts davon.
    Ausschalten kannst du es in den Einstellungen von Google Play Games.
</p>

<h2 id="ios">Apple und Google in der App für iPhone und iPad</h2>
<p>
    Dieser Abschnitt gilt nur in unserer App aus dem App Store. Anbieter der Dienste von Apple ist die Apple Distribution International Ltd.,
    Hollyhill Industrial Estate, Hollyhill, Cork, Irland.
</p>
<p>
    <strong>Nachrichten:</strong> Erlaubst du Mitteilungen, gibt Apple deinem Gerät eine Adresse. Wir speichern sie zu deinem Konto und schicken
    die Nachrichten über Apple an dein Gerät. Apple bekommt dabei Titel und Text der Nachricht. Rechtsgrundlage ist deine Einwilligung (Art. 6 Abs. 1
    Buchst. a DSGVO). Du schaltest sie im Spiel oder in den Einstellungen deines Geräts wieder aus.
</p>
<p>
    <strong>Käufe (App Store):</strong> Bezahlst du in der App, schließt du den Kauf über Apple ab, zum Beispiel mit Apple Pay. Deine
    Zahlungsdaten sehen wir nie. Apple bekommt von uns das Paket und eine zufällige Kennung. Wir bekommen einen Beleg mit der Nummer des Kaufs
    und speichern sie mit Paket, Zeit und deiner Zustimmung zu deinem Konto. Apple sagt uns auch, wenn es Geld zurückgibt (Art. 6 Abs. 1
    Buchst. b und c DSGVO).
</p>
<p>
    <strong>Game Center:</strong> Bist du auf deinem Gerät dort angemeldet, übertragen wir deine Erfolge, deine Erfahrung, deine gewonnenen Schlachten und
    die Zahl deiner Planeten an Apple. Wer das sehen kann, stellst du im Game Center ein. Rechtsgrundlage ist unser Interesse, die üblichen
    Funktionen von Spielen auf dem iPhone anzubieten (Art. 6 Abs. 1 Buchst. f DSGVO). Ausschalten kannst du es in den Einstellungen deines Geräts.
</p>
<p>
    <strong>Werbung (Google AdMob):</strong> Es gilt dasselbe wie in der <a href="#app">Android-App</a>. Zusätzlich fragt dich Apple, ob die App dich
    über andere Apps hinweg verfolgen darf. Sagst du nein, bekommt Google die Werbe-ID deines Geräts nicht. Du änderst das in den Einstellungen
    unter „Datenschutz und Sicherheit“ → „Tracking“.
</p>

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
    Meldest du einen Fehler, schickst du uns deine Beschreibung, auf Wunsch ein Bildschirmfoto des Spiels und Angaben zu deinem Gerät:
    Browser, Bildschirmgröße, Sprache, Verbindung, die geöffnete Seite und die letzten technischen Fehler. Das Foto entsteht nur in
    deinem Browser, du siehst es vor dem Absenden und kannst es weglassen. Es wird mit der Anfrage gelöscht.
</p>
<p>
    Anfragen an den Support liest nur unser Team. Fragen zu deinem Konto oder zu Zahlungen sehen darin nur die Administratoren.
    Geschlossene Anfragen löschen wir nach {{ App\Game\ModerationManager::KEEP_DAYS }} Tagen (Art. 6 Abs. 1 Buchst. b und f
    DSGVO, unser Interesse ist ein Austausch unter den Spielern und schnelle Hilfe).
</p>

@if (config('game.watch.is_enabled'))
    <h2 id="anticheat">Schutz vor Schummeln</h2>
    <p>
        Damit das Spiel für alle fair bleibt, sucht der Server nach Zeichen für Schummeln: zum Beispiel Klicks im genau gleichen Abstand,
        mehr Aktionen, als ein Mensch schafft, viele verbotene Anfragen, einseitige Geschenke oder mehrere Konten einer Person.
    </p>
    <p>
        Um mehrere Konten zu erkennen, bilden wir aus deiner IP-Adresse und den Angaben deines Browsers eine Prüfsumme mit einem geheimen
        Schlüssel. Die IP-Adresse selbst speichern wir dabei nicht. Die Prüfsummen und Hinweise löschen wir nach {{ App\Game\WatchManager::KEEP_DAYS }} Tagen, abgeschlossene
        Fälle nach {{ App\Game\WatchManager::KEEP_CASES }} Tagen. Die Hinweise sehen nur die Administratoren.
    </p>
    <p>
        Das System vergibt nur Punkte und benachrichtigt die Administratoren. Es sperrt niemanden. Ob jemand geschummelt hat, prüft und
        entscheidet immer ein Mensch, und du kannst uns deine Sicht schreiben. Grundlage ist unser berechtigtes Interesse an einem
        fairen und sicheren Spiel (Art. 6 Abs. 1 Buchst. f DSGVO). Du kannst dem widersprechen.
    </p>
@endif

<h2>Meldungen und Sperren</h2>
<p>
    Wird ein Spieler gemeldet, speichern wir die Meldung mit Grund, beiden Spielern und einer Kopie des gemeldeten Textes.
    Wer gemeldet hat, erfährt der andere nicht. Erledigte Meldungen löschen wir nach
    {{ App\Game\ModerationManager::KEEP_DAYS }} Tagen (Art. 6 Abs. 1 Buchst. c und f DSGVO, unser Interesse ist ein faires
    Miteinander). Meldungen bearbeitet unser Team. Spiel-Admins sehen dafür Benutzernamen, Stufe, letzte Anmeldung und Spielzeit,
    aber keine E-Mail-Adressen. Was sie entscheiden, wird mit ihrem Namen festgehalten.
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
    Alle Schritte stehen auf der Seite <a href="{{ route('deletion') }}">{{ __('messages.legal.deletion') }}</a>.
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
