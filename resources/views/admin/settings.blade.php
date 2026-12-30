@extends('admin.layout')

@section('subtitle', 'Einstellungen')

@section('content')
    @include('admin.hero', ['title' => 'Einstellungen', 'image' => 'banner-lexicon', 'text' => 'Jeder Bereich hat seinen eigenen Speichern-Knopf.'])

    <nav class="jumps" aria-label="Bereiche">
        <a href="#texte"><i class="fas fa-font"></i> Texte</a>
        @foreach ($groups as $key => $group)
            <a href="#{{ $key }}"><i class="fas {{ App\Http\Controllers\Admin\SettingController::ICONS[$key] ?? 'fa-sliders-h' }}"></i> {{ $group['title'] }}</a>
        @endforeach
    </nav>

    <form class="panel" id="texte" method="post" action="{{ route('admin_settings_texts') }}">
        @csrf
        <h2>Texte</h2>
        <div class="fields">
            @foreach (App\Http\Controllers\Admin\SettingController::SETTINGS as $key => $label)
                @foreach (['de' => 'Deutsch', 'en' => 'Englisch'] as $locale => $language)
                    <div class="field">
                        <label for="{{ $key }}-{{ $locale }}" @class(['required' => $key === 'title' && $locale === 'en'])>{{ $label }} ({{ $language }})</label>
                        <input class="form-control" id="{{ $key }}-{{ $locale }}" name="{{ $key }}[{{ $locale }}]"
                               value="{{ old("{$key}.{$locale}", $settings[$key]->value[$locale] ?? '') }}" @required($key === 'title' && $locale === 'en')>
                    </div>
                @endforeach
            @endforeach
        </div>
        <div class="buttons"><button class="btn btn-success"><i class="fas fa-save"></i> Speichern</button></div>
    </form>

    @foreach ($groups as $key => $group)
        <form class="panel" id="{{ $key }}" method="post" action="{{ route('admin_settings_update', $key) }}">
            @csrf
            <h2><i class="fas {{ App\Http\Controllers\Admin\SettingController::ICONS[$key] ?? 'fa-sliders-h' }}"></i> {{ $group['title'] }}</h2>
            @if ($group['note'] ?? null)
                <p class="muted"><i class="fas fa-exclamation-triangle"></i> Letzte Meldung: {{ $group['note'] }}</p>
            @endif
            @if ($key === 'rechtliches')
                <div class="intro">
                    <img src="{{ App\Game\NewsManager::image('legal') }}" alt="">
                    <div>
                        <p>In Deutschland braucht eine öffentliche Website meist ein Impressum und eine Datenschutzerklärung. Trage hier deine Angaben ein, die Seiten schreiben sich daraus selbst. Name, Straße, Ort, Land und E-Mail sind nötig: Erst wenn alles da ist, sehen andere die Seiten und die Links dazu.</p>
                        <p>Vorschau: <a href="{{ route('imprint') }}" target="_blank">Impressum</a>, <a href="{{ route('privacy') }}" target="_blank">Datenschutz</a>. <strong>Die Texte sind eine sorgfältige Vorlage, aber keine Rechtsberatung.</strong> Lass sie im Zweifel prüfen.</p>
                    </div>
                </div>
            @endif
            @if ($key === 'werbung')
                <div class="intro">
                    <img src="{{ App\Game\NewsManager::image('solarion-ad') }}" alt="">
                    <div>
                        <p>So geht es: <strong>1.</strong> Konto bei <a href="https://adsense.google.com" target="_blank" rel="noopener">Google AdSense</a> anlegen. Google nimmt nur eine Hauptadresse wie <em>beispiel.de</em> an, keine Unteradresse wie <em>spiel.beispiel.de</em>. <strong>2.</strong> Läuft das Spiel unter einer Unteradresse, kommt die ads.txt auf die Hauptadresse. Sonst zeigt das Spiel sie von selbst unter <a href="{{ route('ads_txt') }}" target="_blank">/ads.txt</a>. <strong>3.</strong> Deine Nummer unten eintragen und speichern. <strong>4.</strong> In AdSense die Prüfung beantragen. Das kann bis zu 4 Wochen dauern. Unter „Datenschutz und Mitteilungen“ muss die Abfrage für Europa an sein. <strong>5.</strong> Danach die <a href="https://adsense.google.com/start/h5-games-ads/" target="_blank" rel="noopener">Werbung für Spiele</a> extra beantragen. <strong>6.</strong> Erst nach der Zusage hier einschalten.</p>
                        <p><strong>In den Apps</strong> läuft die Werbung über <a href="https://admob.google.com" target="_blank" rel="noopener">Google AdMob</a>: <strong>1.</strong> Dort ein Konto anlegen und unter „Apps“ die App hinzufügen. <strong>2.</strong> Einen Anzeigenblock der Art „Mit Prämie“ anlegen. <strong>3.</strong> Unter „Datenschutz und Mitteilungen“ die Abfrage für Europa erstellen und veröffentlichen, sonst kommt dort keine Werbung. <strong>4.</strong> Beide Nummern unten eintragen und die Test-Werbung ausschalten. Für das iPhone legst du in AdMob eine zweite App mit eigenem Anzeigenblock an. Die Datei <a href="{{ route('app_ads_txt') }}" target="_blank">/app-ads.txt</a> zeigt das Spiel danach von selbst.</p>
                        <p>Ob eine Werbung wirklich lief, meldet im Browser nur das Gerät des Spielers. Deshalb gibt es eine Grenze am Tag.</p>
                    </div>
                </div>
            @endif
            @if ($key === 'googleplay')
                @include('admin.play-help')
            @endif
            @if ($key === 'appstore')
                @include('admin.apple-help')
            @endif
            @if ($key === 'shop')
                <div class="intro">
                    <img src="{{ App\Game\NewsManager::image('shop-crate') }}" alt="">
                    <div>
                        <p>So geht es: <strong>1.</strong> Impressum oben ausfüllen. <strong>2.</strong> Umsatzsteuer wählen. <strong>3.</strong> Schlüssel von <a href="https://dashboard.stripe.com" target="_blank" rel="noopener">Stripe</a> oder <a href="https://developer.paypal.com" target="_blank" rel="noopener">PayPal</a> eintragen. Apple Pay und Google Pay zeigt Stripe auf passenden Geräten von selbst. <strong>4.</strong> Shop öffnen.</p>
                        <p>Vorschau: <a href="{{ route('terms') }}" target="_blank">AGB</a>, <a href="{{ route('withdrawal') }}" target="_blank">Widerruf</a>. <strong>Auch diese Texte sind nur eine Vorlage.</strong> Lass sie vor dem ersten Verkauf prüfen und melde das Gewerbe an, falls nötig.</p>
                    </div>
                </div>
            @endif
            @if ($key === 'schlachtberichte')
                @include('admin.story-help')
            @endif
            <div class="fields">
                @foreach ($group['fields'] as $field)
                    @php
                        $value = config($field->name);
                        $value = $field->type === 'password' ? '' : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);
                        $name = App\Http\Controllers\Admin\SettingController::inputName($field->name);
                    @endphp
                    @include('admin.field', ['value' => $field->type === 'password' ? '' : old($name, $value), 'isDisabled' => false])
                @endforeach
            </div>
            <div class="buttons"><button class="btn btn-success"><i class="fas fa-save"></i> Speichern</button></div>
        </form>

        @if ($key === 'mail')
            <form class="panel" method="post" action="{{ route('admin_settings_mail') }}">
                @csrf
                <h2>Test-E-Mail</h2>
                <p class="muted">Speichere zuerst die Einstellungen oben. Verschickt wird mit den gespeicherten Werten.</p>
                <div class="fields">
                    <div class="field">
                        <label for="to" class="required">Empfänger</label>
                        <input class="form-control" type="email" id="to" name="to" value="{{ old('to', auth()->user()->email) }}" required>
                    </div>
                </div>
                <div class="buttons"><button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Test-E-Mail senden</button></div>
            </form>
        @endif
    @endforeach
@endsection
