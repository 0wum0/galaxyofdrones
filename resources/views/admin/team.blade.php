@extends('admin.layout')

@section('subtitle', 'Team')

@php
    $roles = App\Http\Controllers\Admin\TeamController::ROLES;
    $actions = App\Http\Controllers\Admin\TeamController::ACTIONS;
    $time = fn ($time) => $time?->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
@endphp

@section('content')
    @include('admin.hero', ['title' => 'Team', 'image' => 'banner-support', 'text' => 'Wer dir hilft und was das Team gemacht hat.'])

    <div class="panel intro">
        <img src="{{ App\Game\NewsManager::image('forum-team') }}" alt="">
        <p>Hier bestimmst du, wer dir im Spiel hilft. Das Team arbeitet im Forum und im Support-Fenster des Spiels. Ein Spiel-Admin sieht zusätzlich einen kleinen Teil dieses Admin-Panels. Alles andere kannst nur du ändern.</p>
    </div>

    <form class="panel" method="post" action="{{ route('admin_team_store') }}">
        @csrf
        <h2>Jemanden ins Team holen</h2>
        <div class="fields">
            <div class="field">
                <label for="username" class="required">Spielername</label>
                <input class="form-control" id="username" name="username" value="{{ old('username') }}" maxlength="255" autocomplete="off" required>
            </div>
            <div class="field">
                <label for="role" class="required">Rolle</label>
                <select class="form-control" id="role" name="role" required>
                    @foreach ($roles as $value => $label)
                        <option value="{{ $value }}" @selected(old('role') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="buttons"><button class="btn btn-primary"><i class="fas fa-user-plus"></i> Hinzufügen</button></div>
    </form>

    <section class="panel">
        <h2>Mitglieder</h2>
        @if ($members->isEmpty())
            <p class="empty">Noch ist niemand außer dir im Team.</p>
        @else
            <div class="scroll">
                <table class="list">
                    <tr><th>Spieler</th><th>Rolle</th><th>Zuletzt im Spiel</th><th></th></tr>
                    @foreach ($members as $member)
                        <tr>
                            <td><a href="{{ route('admin_edit', ['spieler', $member->id]) }}">{{ $member->username }}</a></td>
                            <td>{{ $roles[$member->role] }}</td>
                            <td class="nowrap">{{ $time($member->last_login) ?? '–' }}</td>
                            <td>
                                <form method="post" action="{{ route('admin_team_destroy', $member) }}" data-confirm="{{ $member->username }} aus dem Team nehmen?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-primary">Entfernen</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    </section>

    <section class="panel">
        <h2>Wer darf was?</h2>
        <div class="scroll">
            <table class="list">
                <tr><th>Im Spiel</th><th>Moderator/in</th><th>Spiel-Admin</th></tr>
                @foreach ([
                    'Im Forum Beiträge ändern und löschen, Themen anheften, schließen und verschieben' => [true, true],
                    'In News, Team und Regeln schreiben' => [true, true],
                    'Spielern im Forum eine Schreibpause geben' => [true, true],
                    'Meldungen entscheiden: verwarnen oder bis 3 Tage sperren' => [true, true],
                    'Fragen im Support beantworten' => [true, true],
                    'Fragen zu Konto und Zahlung lesen und beantworten' => [false, true],
                    'Spieler länger oder dauerhaft sperren' => [false, true],
                    'Im Admin-Panel: Übersicht, Konten, Meldungen und Anti-Cheat' => [false, true],
                    'Andere Teammitglieder sperren' => [false, false],
                    'E-Mail-Adressen sehen, Spieler, Planeten, Shop, Einstellungen und Team ändern' => [false, false],
                ] as $text => $allowed)
                    <tr>
                        <td>{{ $text }}</td>
                        @foreach ($allowed as $isAllowed)
                            <td>{{ $isAllowed ? 'Ja' : 'Nein' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    </section>

    <form class="panel" method="post" action="{{ route('admin_team_welcome') }}">
        @csrf
        <h2>Willkommensnachricht</h2>
        <p>Jeder neue Spieler bekommt zum Start eine Nachricht, die das Spiel erklärt. Schick sie dir selbst, um sie anzusehen.</p>
        <div class="buttons"><button class="btn btn-primary"><i class="fas fa-envelope-open-text"></i> An mich schicken</button></div>
    </form>

    <section class="panel">
        <h2>Protokoll</h2>
        <p class="muted">Was das Team getan hat. Einträge werden nach {{ App\Game\ModerationManager::KEEP_DAYS }} Tagen gelöscht.</p>
        @if ($logs->isEmpty())
            <p class="empty">Noch nichts.</p>
        @else
            <div class="scroll">
                <table class="list">
                    <tr><th>Zeit</th><th>Wer</th><th>Was</th><th>Einzelheiten</th></tr>
                    @foreach ($logs as $log)
                        <tr>
                            <td class="nowrap">{{ $time($log->created_at) }}</td>
                            <td>{{ $log->user?->username ?? '–' }}</td>
                            <td>{{ $actions[$log->action] ?? $log->action }}</td>
                            <td>{{ mb_strimwidth((string) $log->text, 0, 300, '…') }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    </section>
@endsection
