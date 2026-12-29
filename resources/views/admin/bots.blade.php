@extends('admin.layout')

@section('subtitle', 'Bots')

@section('content')
    @php
        $controller = App\Http\Controllers\Admin\BotController::class;
        $number = fn ($value) => number_format($value, 0, ',', '.');
    @endphp

    @include('admin.hero', ['title' => 'Bots', 'image' => 'banner-swarm', 'text' => 'Mitspieler, die der Computer steuert.'])
    <div class="title">
        @if ($bots->total())
            <form method="post" action="{{ route('admin_bots_run') }}">
                @csrf
                <button class="btn btn-outline-primary"><i class="fas fa-play"></i> Alle jetzt spielen lassen</button>
            </form>
        @endif
    </div>
    <p class="muted">
        Bots sind Mitspieler, die der Computer steuert. Sie bauen, forschen, erfüllen Missionen, besiedeln Planeten und greifen an – nach denselben Regeln wie alle anderen.
        Regeln für alle Bots stehen unter <a href="{{ route('admin_settings') }}#bots">Einstellungen</a>.
    </p>
    @unless (config('game.bot.is_enabled'))
        <p class="notice notice-danger"><i class="fas fa-pause"></i> Alle Bots stehen still, weil sie in den Einstellungen ausgeschaltet sind.</p>
    @endunless

    <form class="panel" method="post" action="{{ route('admin_bots_store') }}">
        @csrf
        <h2>Bots erstellen</h2>
        <div class="columns">
            <div class="field">
                <label for="count">Anzahl</label>
                <input class="form-control" type="number" id="count" name="count" min="1" max="{{ $controller::MAX_COUNT }}" value="{{ old('count', 5) }}" required>
                <small class="muted">Höchstens {{ $controller::MAX_COUNT }} auf einmal. Freie Startplaneten: {{ $number($free) }}</small>
            </div>
            <div class="field">
                <label for="level">Startpunkt</label>
                <select class="form-control" id="level" name="level">
                    @foreach ($controller::LEVELS as $value => $label)
                        <option value="{{ $value }}" @selected(old('level', 3) == $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @foreach (['skill' => ['Können', $controller::SKILLS], 'behavior' => ['Verhalten', $controller::BEHAVIORS]] as $name => [$title, $options])
                <div class="field">
                    <label for="{{ $name }}">{{ $title }}</label>
                    <select class="form-control" id="{{ $name }}" name="{{ $name }}">
                        <option value="0">Gemischt</option>
                        @foreach ($options as $value => $label)
                            <option value="{{ $value }}" @selected(old($name) == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <div class="buttons"><button class="btn btn-success"><i class="fas fa-robot"></i> Erstellen</button></div>
    </form>

    @if ($bots->total())
        <form method="post" action="{{ route('admin_bots_update', 'aendern') }}">
            @csrf
            <div class="panel scroll">
                <table class="list">
                    <thead>
                        <tr>
                            <th><input type="checkbox" data-check-all aria-label="Alle auswählen"></th>
                            <th>Name</th><th>Können</th><th>Verhalten</th><th>Stufe</th><th>Planeten</th><th>Flotten</th><th>Nächster Zug</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($bots as $bot)
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="{{ $bot->id }}" aria-label="{{ $bot->username }} auswählen"></td>
                                <td><a href="{{ route('admin_edit', ['spieler', $bot->id]) }}">{{ $bot->username }}</a></td>
                                <td>{{ $controller::SKILLS[$bot->bot_skill] ?? '–' }}</td>
                                <td>{{ $controller::BEHAVIORS[$bot->bot_behavior] ?? '–' }}</td>
                                <td>{{ $number($bot->level) }}</td>
                                <td>{{ $number($bot->planets_count) }}</td>
                                <td>{{ $number($bot->movements_count) }}</td>
                                <td class="nowrap">
                                    @if ($bot->is_enabled)
                                        {{ $bot->bot_next_at?->isFuture() ? $bot->bot_next_at->locale('de')->diffForHumans() : 'gleich' }}
                                    @else
                                        pausiert
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="panel">
                <h2>Ausgewählte Bots</h2>
                <div class="filters">
                    @foreach (['skill' => ['Können', $controller::SKILLS], 'behavior' => ['Verhalten', $controller::BEHAVIORS]] as $name => [$title, $options])
                        <label>{{ $title }}
                            <select class="form-control" name="{{ $name }}">
                                <option value="">Nicht ändern</option>
                                @foreach ($options as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    <div class="filters-buttons"><button class="btn btn-primary">Ändern</button></div>
                </div>
                <div class="buttons">
                    <button class="btn btn-outline-primary" formaction="{{ route('admin_bots_update', 'pausieren') }}"><i class="fas fa-pause"></i> Pausieren</button>
                    <button class="btn btn-outline-primary" formaction="{{ route('admin_bots_update', 'fortsetzen') }}"><i class="fas fa-play"></i> Fortsetzen</button>
                    <button class="btn btn-danger" formaction="{{ route('admin_bots_update', 'loeschen') }}"
                            data-confirm="Die ausgewählten Bots mit allen Planeten endgültig löschen?"><i class="fas fa-trash"></i> Löschen</button>
                </div>
            </div>
        </form>
        @if ($bots->hasPages())
            <div class="pager">
                @if ($bots->previousPageUrl())
                    <a class="btn btn-sm btn-outline-primary" href="{{ $bots->previousPageUrl() }}">Zurück</a>
                @endif
                <span>Seite {{ $bots->currentPage() }} von {{ $bots->lastPage() }}</span>
                @if ($bots->hasMorePages())
                    <a class="btn btn-sm btn-outline-primary" href="{{ $bots->nextPageUrl() }}">Weiter</a>
                @endif
            </div>
        @endif
    @else
        <p class="empty">Noch keine Bots vorhanden.</p>
    @endif
@endsection
