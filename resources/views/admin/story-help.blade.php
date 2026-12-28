@php
    $guides = [
        'groq' => [
            'badge' => 'Kostenlos · am einfachsten',
            'about' => 'Groq ist eine Firma mit sehr schnellen Computern. Sie lässt dich jeden Tag eine bestimmte Menge kostenlos benutzen. Fang am besten hiermit an.',
            'cost' => 'Nichts. Du brauchst keine Kreditkarte. Es reicht für etwa 100 Berichte am Tag.',
            'url' => 'https://console.groq.com/keys',
            'steps' => [
                'Tippe auf den blauen Knopf hier unten. Die Seite von Groq öffnet sich.',
                'Melde dich an, zum Beispiel mit deinem Google-Konto oder deiner E-Mail-Adresse.',
                'Tippe auf „Create API Key“ (das heißt: Schlüssel erstellen). Gib ihm irgendeinen Namen, zum Beispiel „Spiel“.',
                'Jetzt siehst du den Schlüssel. Er beginnt mit „gsk_“. Kopiere ihn sofort, denn Groq zeigt ihn nur dieses eine Mal.',
                'Komm hierher zurück und füge ihn unten bei „Groq: API-Schlüssel“ ein.',
            ],
        ],
        'cloudflare' => [
            'badge' => 'Kostenlos',
            'about' => 'Cloudflare ist eine große Internet-Firma. Auch sie schenkt dir jeden Tag eine bestimmte Menge. Hier musst du zwei Dinge kopieren: den Schlüssel und die Konto-ID.',
            'cost' => 'Nichts, solange du im kostenlosen Tarif („Free“) bleibst. Es reicht für ungefähr 90 Berichte am Tag.',
            'url' => 'https://dash.cloudflare.com/?to=/:account/ai/workers-ai',
            'steps' => [
                'Tippe auf den blauen Knopf hier unten und melde dich bei Cloudflare an. Neu dort? Dann lege zuerst ein kostenloses Konto an.',
                'Öffne im Menü „Workers AI“ und tippe auf „Use REST API“.',
                'Tippe auf „Create a Workers AI API Token“ und danach auf „Create API Token“. Es ist schon alles richtig ausgefüllt.',
                'Tippe auf „Copy API Token“. Das ist dein Schlüssel. Füge ihn unten bei „Cloudflare: API-Schlüssel“ ein.',
                'Auf derselben Seite steht die „Account ID“, eine lange Reihe aus Zahlen und Buchstaben. Kopiere sie und füge sie unten bei „Cloudflare: Konto-ID“ ein.',
            ],
        ],
        'openrouter' => [
            'badge' => 'Kostenlos',
            'about' => 'OpenRouter ist ein Vermittler: ein Schlüssel für viele verschiedene KIs. Das Spiel benutzt dort nur die kostenlosen.',
            'cost' => 'Nichts. Du brauchst keine Kreditkarte. Es reicht für etwa 50 Berichte am Tag.',
            'url' => 'https://openrouter.ai/settings/keys',
            'steps' => [
                'Tippe auf den blauen Knopf hier unten und melde dich bei OpenRouter an.',
                'Erstelle auf der Seite „API Keys“ einen neuen Schlüssel und gib ihm irgendeinen Namen, zum Beispiel „Spiel“.',
                'Kopiere den Schlüssel sofort. Er beginnt mit „sk-or-v1-“.',
                'Komm hierher zurück und füge ihn unten bei „OpenRouter: API-Schlüssel“ ein.',
            ],
            'hint' => 'Manche kostenlosen KIs dürfen aus den Texten lernen. In deinem Konto bei OpenRouter kannst du das unter „Privacy“ verbieten. Dann stehen aber weniger kostenlose KIs zur Verfügung.',
        ],
        'anthropic' => [
            'badge' => 'Kostet Geld · nicht nötig',
            'about' => 'Anthropic macht die KI „Claude“. Sie schreibt sehr gut, ist aber nicht kostenlos. Das Spiel fragt sie nur, wenn keine der kostenlosen KIs antwortet.',
            'cost' => 'Du lädst vorher Guthaben auf und jeder Bericht kostet einen kleinen Betrag. Willst du nichts bezahlen, lass das Feld einfach leer.',
            'url' => 'https://platform.claude.com/settings/keys',
            'steps' => [
                'Tippe auf den blauen Knopf hier unten und melde dich an.',
                'Lade in den Einstellungen unter „Billing“ Guthaben auf.',
                'Erstelle unter „API Keys“ einen Schlüssel und kopiere ihn sofort. Er beginnt mit „sk-ant-“.',
                'Komm hierher zurück und füge ihn unten bei „Anthropic: API-Schlüssel“ ein.',
            ],
        ],
    ];
@endphp
<div class="guide">
    <div class="guide-intro">
        <img src="{{ App\Game\NewsManager::image('log-story') }}" alt="">
        <div>
            <h3>Was macht das?</h3>
            <p>Nach einer Schlacht schreibt eine KI eine kleine Geschichte dazu ins Logbuch der Spieler. Eine KI ist ein Computerprogramm im Internet, das Texte schreiben kann.</p>
            <h3>Was brauche ich dafür?</h3>
            <p>Nur einen <strong>API-Schlüssel</strong>. Das ist eine Art Passwort, mit dem dein Spiel die KI benutzen darf. <strong>Eine einzige KI reicht völlig.</strong> Trägst du mehrere ein, hilft die nächste, sobald die erste für heute genug geschrieben hat.</p>
            <h3>In 3 Schritten</h3>
            <ol>
                <li>Such dir unten eine KI aus, tippe darauf und folge der Anleitung.</li>
                <li>Setze den Haken bei „Eine Sprach-KI erzählt die Schlachten im Logbuch“.</li>
                <li>Tippe ganz unten auf „Speichern“. Das Spiel prüft sofort, ob der Schlüssel stimmt.</li>
            </ol>
        </div>
    </div>

    @foreach ($guides as $provider => $guide)
        @php($values = App\Support\LanguageModel::PROVIDERS[$provider])
        <details>
            <summary>
                <strong>{{ $values['title'] }}</strong>
                <span @class(['guide-badge', 'paid' => $provider === 'anthropic'])>{{ $guide['badge'] }}</span>
                @if (config($values['key']))
                    <span class="guide-ready"><i class="fas fa-check"></i> Schlüssel gespeichert</span>
                @endif
            </summary>
            <p>{{ $guide['about'] }}</p>
            <p><strong>Was kostet das?</strong> {{ $guide['cost'] }}</p>
            <ol>
                @foreach ($guide['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
            @isset($guide['hint'])
                <p class="muted">{{ $guide['hint'] }}</p>
            @endisset
            <a class="btn btn-primary" href="{{ $guide['url'] }}" target="_blank" rel="noopener noreferrer">
                <i class="fas fa-external-link-alt"></i> {{ $values['title'] }} öffnen
            </a>
        </details>
    @endforeach

    <details>
        <summary><strong>Häufige Fragen und Hilfe bei Fehlern</strong></summary>
        <dl>
            <dt>Was bedeutet „Modell“?</dt>
            <dd>Jede Firma hat mehrere KIs, das sind die Modelle. Lass einfach stehen, was schon ausgewählt ist. Mit „Nicht benutzen“ schaltest du eine Firma aus.</dd>
            <dt>„Der API-Schlüssel ist ungültig“</dt>
            <dd>Meist fehlt beim Kopieren ein Stück. Kopiere den Schlüssel noch einmal ganz, ohne Leerzeichen davor oder dahinter. Geht das nicht mehr, erstelle einfach einen neuen.</dd>
            <dt>„Das Limit des API-Kontos ist erreicht“</dt>
            <dd>Die kostenlose Menge ist gerade aufgebraucht. Du musst nichts tun: Das Spiel fragt die nächste KI und versucht es später wieder.</dd>
            <dt>Das Schlüsselfeld ist nach dem Speichern leer?</dt>
            <dd>Das ist richtig so. Der Schlüssel ist gespeichert, wird aber zur Sicherheit nie wieder angezeigt. Oben beim Namen der KI steht dann „Schlüssel gespeichert“.</dd>
            <dt>Ich sehe keine Geschichte im Logbuch.</dt>
            <dd>Die KI schreibt nur über neue Schlachten von echten Spielern, nicht über Spähflüge. Warte nach der Schlacht ein paar Minuten.</dd>
            <dt>Darf ich den Schlüssel weitergeben?</dt>
            <dd>Nein, behandle ihn wie ein Passwort. Hat ihn jemand gesehen, lösche ihn auf der Seite der Firma und erstelle einen neuen.</dd>
        </dl>
    </details>
</div>
