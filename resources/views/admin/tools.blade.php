@extends('admin.layout')

@section('subtitle', 'Werkzeuge')

@section('content')
    @include('admin.hero', ['title' => 'Werkzeuge', 'image' => 'banner-workshop', 'text' => 'Geschenke, Nachrichten an alle und Hilfen für den Betrieb.'])

    <a class="hero hero-link" href="{{ route('admin_announcements') }}" style="background-image: url('{{ App\Game\NewsManager::image('banner-update') }}')">
        <div>
            <h2>„Was ist neu“-Fenster und schöne Rundnachricht</h2>
            <p>Mit Bildern, Knöpfen und in allen Sprachen. <strong>Jetzt schreiben <i class="fas fa-angle-right"></i></strong></p>
        </div>
    </a>

    <div class="columns">
        <form class="panel" method="post" action="{{ route('admin_tools_message') }}" data-confirm="Diese Nachricht an alle Spieler schicken?">
            @csrf
            <h2>Nachricht an alle Spieler</h2>
            <p class="help">Empfänger: <strong>{{ $recipientCount }} Spieler</strong>@if ($botCount) ({{ $botCount }} Bots lesen keine Nachrichten)@endif. Du bekommst eine Kopie in dein Postfach.</p>
            <div class="field">
                <label for="message" class="required">Nachricht</label>
                <textarea class="form-control" id="message" name="message" rows="5" required>{{ old('message') }}</textarea>
            </div>
            <div class="buttons"><button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Senden</button></div>
        </form>

        <form class="panel" method="post" action="{{ route('admin_tools_gift') }}" data-confirm="Allen Spielern dieses Geschenk geben?">
            @csrf
            <h2>Geschenk für alle Spieler</h2>
            <div class="field">
                <label for="energy">Energie</label>
                <input class="form-control" type="number" min="0" id="energy" name="energy" value="{{ old('energy') }}" placeholder="0">
            </div>
            <div class="field">
                <label for="solarion">Solarion</label>
                <input class="form-control" type="number" min="0" id="solarion" name="solarion" value="{{ old('solarion') }}" placeholder="0">
            </div>
            <div class="buttons"><button class="btn btn-primary"><i class="fas fa-gift"></i> Verschenken</button></div>
        </form>
    </div>

    <section class="panel">
        <h2>Aktionen</h2>
        <ul class="tools">
            @foreach ($tools as $key => [$title, $text, $icon])
                <li>
                    <div>
                        <strong><i class="fas {{ $icon }}"></i> {{ $title }}</strong>
                        <small>{{ $text }}</small>
                    </div>
                    <form method="post" action="{{ route('admin_tools_run', $key) }}">
                        @csrf
                        <button class="btn btn-outline-primary">Ausführen<span class="sr-only">: {{ $title }}</span></button>
                    </form>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="panel">
        <h2>Fehlerprotokoll</h2>
        @if ($log)
            <div class="scroll">
                <table class="list">
                    <tr><th>Zeit</th><th>Art</th><th>Meldung</th></tr>
                    @foreach ($log as $entry)
                        <tr><td class="nowrap">{{ $entry['time'] }}</td><td>{{ $entry['level'] }}</td><td class="log">{{ $entry['message'] }}</td></tr>
                    @endforeach
                </table>
            </div>
        @else
            <p class="empty">Keine Fehler protokolliert.</p>
        @endif
    </section>
@endsection
