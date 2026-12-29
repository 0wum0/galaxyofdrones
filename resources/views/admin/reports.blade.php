@extends('admin.layout')

@section('subtitle', 'Meldungen')

@php
    $types = App\Http\Controllers\Admin\ReportController::TYPES;
    $reasons = App\Http\Controllers\Admin\ReportController::REASONS;
    $actions = App\Http\Controllers\Admin\ReportController::ACTIONS;
    $time = fn ($time) => $time?->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
@endphp

@section('content')
    @include('admin.hero', ['title' => 'Meldungen', 'image' => 'banner-council', 'text' => 'Was Spieler dir melden. Du entscheidest, was passiert.'])

    <div class="panel intro">
        <img src="{{ App\Game\NewsManager::image('report') }}" alt="">
        <p>Spieler können ein Profil, eine private Nachricht, eine Nachricht im Allianz-Chat oder einen Beitrag im Forum melden. Hier siehst du die Meldung mit einer Kopie des Textes und entscheidest, was passiert. Der gemeldete Spieler erfährt nie, wer ihn gemeldet hat.</p>
    </div>

    @forelse ($open as $reports)
        @php $user = $reports->first()->user; @endphp
        <form class="panel" method="post" action="{{ route('admin_reports_update', $user) }}">
            @csrf
            <h2>
                <a href="{{ App\Admin\Menu::player($user->id, $user->username) }}">{{ $user->username }}</a>
                @unless ($user->is_enabled) <span class="muted">(schon gesperrt)</span> @endunless
            </h2>
            <p class="muted">
                {{ $reports->count() === 1 ? '1 offene Meldung' : $reports->count().' offene Meldungen' }},
                bisher {{ ($measures[$user->id] ?? 0) == 1 ? '1 Maßnahme' : ($measures[$user->id] ?? 0).' Maßnahmen' }}
            </p>
            @foreach ($reports as $report)
                <input type="hidden" name="ids[]" value="{{ $report->id }}">
                <div class="report">
                    <strong>{{ $reasons[$report->reason] ?? $report->reason }}</strong>
                    <small>{{ $types[$report->type] ?? $report->type }}{{ $report->is_season ? ' (Saison)' : '' }}, {{ $time($report->created_at) }}, gemeldet von {{ $report->reporter?->username ?? 'gelöschtem Spieler' }}</small>
                    @if ($report->content) <blockquote>{!! nl2br(e($report->content)) !!}</blockquote> @endif
                    @if ($report->text) <p>Anmerkung: {!! nl2br(e($report->text)) !!}</p> @endif
                </div>
            @endforeach
            @if (App\Admin\Menu::isOwner() || auth()->user()->canModerate($user))
            <div class="fields">
                <div class="field">
                    <label for="action-{{ $user->id }}" class="required">Entscheidung</label>
                    <select class="form-control" id="action-{{ $user->id }}" name="action" required>
                        <option value="" disabled selected>Bitte wählen</option>
                        @foreach ($actions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="note-{{ $user->id }}">Begründung</label>
                    <input class="form-control" id="note-{{ $user->id }}" name="note" maxlength="255">
                    <small>Liest der Spieler bei einer Verwarnung oder Sperre. Leer = der gemeldete Grund.</small>
                </div>
            </div>
            <div class="buttons"><button class="btn btn-primary"><i class="fas fa-gavel"></i> Entscheiden</button></div>
            @else
                <p class="muted">{{ $user->is(auth()->user()) ? 'Die Meldung betrifft dich selbst.' : 'Die Meldung betrifft das Team.' }} Darüber entscheidet nur der Betreiber.</p>
            @endif
        </form>
    @empty
        <section class="panel"><p class="empty">Gerade ist nichts gemeldet.</p></section>
    @endforelse

    <section class="panel">
        <h2>Gesperrte Spieler</h2>
        @if ($blocked->isEmpty())
            <p class="empty">Zurzeit ist niemand gesperrt.</p>
        @else
            <div class="scroll">
                <table class="list">
                    <tr><th>Spieler</th><th>Bis</th><th>Grund</th><th></th></tr>
                    @foreach ($blocked as $user)
                        <tr>
                            <td><a href="{{ App\Admin\Menu::player($user->id, $user->username) }}">{{ $user->username }}</a></td>
                            <td class="nowrap">{{ $time($user->banned_until) ?? 'dauerhaft' }}</td>
                            <td>{{ $user->ban_reason }}</td>
                            <td>
                                @if (auth()->user()->canModerate($user))
                                <form method="post" action="{{ route('admin_reports_release', $user) }}" data-confirm="{{ $user->username }} wieder entsperren?">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary">Entsperren</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    </section>

    <section class="panel">
        <h2>Erledigt</h2>
        <p class="muted">Erledigte Meldungen werden nach {{ App\Game\ModerationManager::KEEP_DAYS }} Tagen gelöscht.</p>
        @if ($closed->isEmpty())
            <p class="empty">Noch nichts.</p>
        @else
            <div class="scroll">
                <table class="list">
                    <tr><th>Zeit</th><th>Spieler</th><th>Grund</th><th>Text</th><th>Entscheidung</th><th>Von</th></tr>
                    @foreach ($closed as $report)
                        <tr>
                            <td class="nowrap">{{ $time($report->closed_at) }}</td>
                            <td><a href="{{ App\Admin\Menu::player($report->user_id, $report->user->username) }}">{{ $report->user->username }}</a></td>
                            <td>{{ $reasons[$report->reason] ?? $report->reason }}</td>
                            <td>{{ mb_strimwidth((string) $report->content, 0, 80, '…') }}</td>
                            <td>{{ $actions[$report->action] ?? $report->action }}</td>
                            <td>{{ $report->closer?->username }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    </section>
@endsection
