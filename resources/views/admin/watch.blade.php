@extends('admin.layout')

@section('subtitle', 'Anti-Cheat')

@php
    $rules = App\Http\Controllers\Admin\WatchController::RULES;
    $actions = App\Http\Controllers\Admin\WatchController::ACTIONS;
    $levels = trans('messages.watch.levels', [], 'de');
    $time = fn ($time) => $time?->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
@endphp

@section('content')
    @include('admin.hero', ['title' => 'Anti-Cheat', 'image' => 'banner-watch', 'text' => 'Das System beobachtet jeden Spieler und sammelt Hinweise. Bei einem Verdacht bekommst du sofort eine Nachricht im Spiel. Gesperrt wird nie von selbst, das entscheidest du.'])

    @if (! config('game.watch.is_enabled'))
        <p class="notice notice-danger"><i class="fas fa-exclamation-triangle"></i> Der Anti-Cheat ist ausgeschaltet. @if (App\Admin\Menu::isOwner()) Einschalten kannst du ihn unter <a href="{{ route('admin_settings') }}#anticheat">Einstellungen</a>. @endif</p>
    @endif

    <div class="tiles">
        @foreach ($stats as [$title, $value, $icon, $hint])
            <div class="tile">
                <span class="tile-title"><i class="fas {{ $icon }}"></i> {{ $title }}</span>
                <strong data-count>{{ $value }}</strong>
                <small>{{ $hint }}</small>
            </div>
        @endforeach
    </div>

    <div class="title">
        <h2 class="part"><i class="fas fa-user-secret"></i> Auffällige Spieler</h2>
        <form method="post" action="{{ route('admin_watch_run') }}">
            @csrf
            <button class="btn btn-sm btn-outline-primary"><i class="fas fa-sync"></i> Jetzt prüfen</button>
        </form>
    </div>

    @forelse ($cases as $case)
        @php
            $user = $case->user;
            $level = $manager->level($case->score);
            $played = $days[$user->id] ?? collect();
        @endphp
        <form class="panel case is-{{ $level }}" method="post" action="{{ route('admin_watch_update', $case) }}">
            @csrf
            <div class="case-head">
                <img src="{{ $user->avatar() }}" alt="">
                <div>
                    <h2><a href="{{ App\Admin\Menu::player($user->id, $user->username) }}">{{ $user->username }}</a></h2>
                    <p class="muted">
                        Stufe {{ $user->level }}, dabei seit {{ $time($user->created_at) }}@if (! $user->is_enabled), <strong>schon gesperrt</strong>@endif<br>
                        Heute {{ App\Game\PresenceManager::text($played->first()?->day === app(App\Game\StatisticManager::class)->today()->toDateString() ? $played->first()->seconds : 0) }} gespielt,
                        insgesamt {{ App\Game\PresenceManager::text($user->play_seconds) }}
                    </p>
                </div>
                <div class="case-score">
                    <strong>{{ $case->score }}</strong>
                    <span><i class="fas {{ $level === 'watched' ? 'fa-eye' : 'fa-exclamation-triangle' }}"></i> {{ $levels[$level] }}</span>
                    <div class="meter" aria-hidden="true"><i style="width: {{ min(100, $case->score) }}%"></i></div>
                </div>
            </div>
            <ul class="signs">
                @foreach ($case->signals->whereNull('closed_at')->sortByDesc('updated_at') as $signal)
                    <li>
                        <i class="fas {{ $rules[$signal->rule][0] ?? 'fa-search' }}"></i>
                        <span><strong>{{ $rules[$signal->rule][1] ?? $signal->rule }}</strong> {{ $manager->describe($signal) }}
                            <small>{{ $time($signal->updated_at) }}{{ $signal->count > 1 ? ", {$signal->count}-mal" : '' }}{{ $signal->is_season ? ', in der Saison' : '' }}</small></span>
                        <b>+{{ round($manager->points($signal)) }}</b>
                    </li>
                @endforeach
            </ul>
            @if (! auth()->user()->canModerate($user))
                <p class="muted">{{ $user->is(auth()->user()) ? 'Das bist du selbst.' : 'Über das Team entscheidet nur der Betreiber.' }}</p>
            @else
                <div class="fields">
                    <div class="field">
                        <label for="action-{{ $case->id }}" class="required">Entscheidung</label>
                        <select class="form-control" id="action-{{ $case->id }}" name="action" required>
                            <option value="" disabled selected>Bitte wählen</option>
                            @foreach ($actions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="note-{{ $case->id }}">Begründung</label>
                        <input class="form-control" id="note-{{ $case->id }}" name="note" maxlength="255">
                        <small>Liest der Spieler bei einer Verwarnung oder Sperre. Leer = „Schummeln“.</small>
                    </div>
                </div>
                <div class="buttons"><button class="btn btn-primary"><i class="fas fa-gavel"></i> Entscheiden</button></div>
            @endif
        </form>
    @empty
        <section class="panel all-clear">
            <i class="fas fa-shield-alt"></i>
            <p>Alles sauber: Gerade ist niemand auffällig. Geprüft wird bei jedem Klick und zusätzlich alle 5 Minuten.</p>
        </section>
    @endforelse

    <h2 class="part"><i class="fas fa-search"></i> Worauf geachtet wird</h2>
    <div class="rules">
        @foreach ($rules as $key => [$icon, $title, $text])
            <div class="rule">
                <i class="fas {{ $icon }}"></i>
                <div><strong>{{ $title }}</strong> <span>{{ App\Game\WatchManager::RULES[$key] }} Punkte</span><p>{{ $text }}</p></div>
            </div>
        @endforeach
    </div>
    <p class="muted">Ab {{ config('game.watch.limit') }} Punkten bekommst du eine Nachricht. Punkte verschwinden in {{ App\Game\WatchManager::DECAY_DAYS }} Tagen von selbst. Haben zwei auffällige Konten dasselbe Gerät benutzt, zählt es stärker. Jeder Hinweis kann falsch sein: Frage im Zweifel erst nach.</p>

    <div class="columns">
        @if ($rulesFound)
            <section class="panel">
                <h2>Häufigste Hinweise</h2>
                <p class="muted">In den letzten {{ App\Game\WatchManager::KEEP_DAYS }} Tagen</p>
                @include('admin.bars', ['items' => $rulesFound, 'total' => null])
            </section>
        @endif
        <section class="panel">
            <h2>Letzte Hinweise</h2>
            @forelse ($signals as $signal)
                <p class="sign">
                    <a href="{{ App\Admin\Menu::player($signal->user_id, $signal->user?->username) }}">{{ $signal->user?->username }}</a>: {{ $manager->describe($signal) }}
                    <small>{{ $time($signal->updated_at) }}{{ $signal->closed_at ? ', erledigt' : '' }}</small>
                </p>
            @empty
                <p class="empty">Noch keine.</p>
            @endforelse
        </section>
        <section class="panel">
            <h2>Entschieden</h2>
            @forelse ($closed as $case)
                <p class="sign">
                    <a href="{{ App\Admin\Menu::player($case->user_id, $case->user?->username) }}">{{ $case->user?->username }}</a>: {{ $actions[$case->action] ?? $case->action }}
                    @if ($case->note) – {{ $case->note }} @endif
                    <small>{{ $time($case->decided_at) }}{{ isset($members[$case->decided_by]) ? ", von {$members[$case->decided_by]}" : '' }}</small>
                </p>
            @empty
                <p class="empty">Noch nichts.</p>
            @endforelse
        </section>
    </div>
@endsection
