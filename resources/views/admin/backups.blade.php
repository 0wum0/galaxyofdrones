@extends('admin.layout')

@section('subtitle', 'Datensicherung')

@php
    $types = App\Http\Controllers\Admin\BackupController::TYPES;
    $time = fn ($time) => $time->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
@endphp

@section('content')
    @include('admin.hero', ['title' => 'Datensicherung', 'image' => 'banner-works', 'text' => 'Damit nie etwas verloren geht.'])

    @if ($job)
        <p class="notice"><i class="fas fa-hourglass-half"></i> Eine Wiederherstellung ist angefordert und beginnt innerhalb einer Minute.</p>
    @elseif ($result)
        <p @class(['notice', 'notice-success' => $result['is_restored'], 'notice-danger' => ! $result['is_restored']])>
            @if ($result['is_restored'])
                <i class="fas fa-check-circle"></i> Zuletzt wiederhergestellt: {{ $time(Carbon\Carbon::createFromTimestamp($result['time'])) }}.
            @else
                <i class="fas fa-exclamation-triangle"></i> Die Wiederherstellung am {{ $time(Carbon\Carbon::createFromTimestamp($result['time'])) }} hat nicht geklappt. Der Stand davor ist wieder da. Der Grund steht unter „Werkzeuge“ im Fehlerprotokoll.
            @endif
        </p>
    @endif

    <div class="panel intro">
        <img src="{{ App\Game\NewsManager::image('backup') }}" alt="">
        <div>
            <p>
                Gesichert wird die ganze Datenbank: Spieler, Planeten, Nachrichten und auch die laufende Saison.
                @if (config('game.backup.is_enabled'))
                    Das passiert jeden Tag ab {{ config('game.backup.hour') }} Uhr von selbst. Nach {{ config('game.backup.keep_days') }} Tagen werden alte Sicherungen gelöscht, die neueste bleibt immer.
                @else
                    Die tägliche Sicherung ist gerade ausgeschaltet.
                @endif
                <a href="{{ route('admin_settings') }}#sicherung">Ändern</a>
            </p>
            <p>
                Die Dateien liegen auf demselben Server wie das Spiel. <strong>Lade deshalb ab und zu eine auf deinen Computer herunter.</strong>
                Sie enthält E-Mail-Adressen und Nachrichten der Spieler, gib sie also nicht weiter.
            </p>
            <form method="post" action="{{ route('admin_backups_store') }}">
                @csrf
                <button class="btn btn-primary"><i class="fas fa-save"></i> Jetzt sichern</button>
                <small class="muted">Das dauert ein paar Sekunden.</small>
            </form>
        </div>
    </div>

    @forelse ($backups as $backup)
        <section class="panel">
            <h2>{{ $time($backup['time']) }} Uhr</h2>
            <p class="muted">{{ $types[$backup['type']] }}, {{ number_format($backup['size'] / 1048576, 1, ',', '.') }} MB</p>
            <div class="buttons">
                <a class="btn btn-outline-primary" href="{{ route('admin_backups_show', $backup['name']) }}"><i class="fas fa-download"></i> Herunterladen</a>
                <form method="post" action="{{ route('admin_backups_destroy', $backup['name']) }}" data-confirm="Diese Sicherung löschen?">
                    @csrf
                    @method('delete')
                    <button class="btn btn-outline-danger"><i class="fas fa-trash"></i> Löschen</button>
                </form>
            </div>
            @unless ($job)
                <details>
                    <summary>Wiederherstellen</summary>
                    <form method="post" action="{{ route('admin_backups_restore', $backup['name']) }}" data-confirm="Das ganze Spiel auf den Stand vom {{ $time($backup['time']) }} Uhr zurücksetzen?">
                        @csrf
                        <p>Das ganze Spiel springt auf diesen Stand zurück. Alles, was danach passiert ist, geht verloren, auch neue Konten. Vorher wird der jetzige Stand gesichert.</p>
                        <div class="field">
                            <label for="password-{{ $loop->index }}" class="required">Dein Passwort</label>
                            <input class="form-control" type="password" id="password-{{ $loop->index }}" name="password" autocomplete="current-password" required>
                        </div>
                        <div class="buttons"><button class="btn btn-danger"><i class="fas fa-history"></i> Wiederherstellen</button></div>
                    </form>
                </details>
            @endunless
        </section>
    @empty
        <section class="panel"><p class="empty">Es gibt noch keine Sicherung.</p></section>
    @endforelse
@endsection
