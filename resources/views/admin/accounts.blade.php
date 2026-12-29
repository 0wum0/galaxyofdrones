@extends('admin.layout')

@section('subtitle', 'Konten')

@php
    $actions = App\Http\Controllers\Admin\AccountController::ACTIONS;
    $time = fn ($time) => $time?->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
@endphp

@section('content')
    @include('admin.hero', ['title' => 'Konten', 'image' => 'banner-invite', 'text' => 'Spieler finden, verwarnen, sperren und wieder entsperren. Jede Entscheidung steht im Protokoll.'])

    <form class="panel filters" method="get">
        <input class="form-control" type="search" name="q" value="{{ $search }}" placeholder="Spielername" aria-label="Spielername">
        <label class="account-check"><input type="checkbox" name="gesperrt" value="1" @checked($isBlocked)> nur gesperrte</label>
        <button class="btn btn-primary"><i class="fas fa-search"></i> Suchen</button>
    </form>

    @forelse ($users as $user)
        <details class="panel account" @if ($search !== '' && $users->count() === 1) open @endif>
            <summary>
                <img src="{{ $user->avatar() }}" alt="" loading="lazy">
                <span>
                    <strong>{{ $user->username }}</strong>
                    <small>Stufe {{ $user->level }}{{ $user->alliance ? " · [{$user->alliance->tag}]" : '' }} · zuletzt {{ $time($user->last_login) ?? 'noch nie' }}</small>
                </span>
                @if (! $user->is_enabled)
                    <span class="account-state is-blocked"><i class="fas fa-ban"></i> {{ $user->banned_until ? 'bis '.$time($user->banned_until) : 'gesperrt' }}</span>
                @elseif ($user->role || $user->id === App\Models\User::ADMIN_ID)
                    <span class="account-state"><i class="fas fa-user-shield"></i> Team</span>
                @endif
            </summary>
            @if ($user->ban_reason) <p>Grund: {{ $user->ban_reason }}</p> @endif
            @if (auth()->user()->canModerate($user))
                <form method="post" action="{{ route('admin_accounts_update', $user) }}">
                    @csrf
                    <div class="fields">
                        <div class="field">
                            <label for="action-{{ $user->id }}" class="required">Entscheidung</label>
                            <select class="form-control" id="action-{{ $user->id }}" name="action" required>
                                <option value="" disabled selected>Bitte wählen</option>
                                @foreach ($actions as $value => $label)
                                    @continue($user->is_enabled === ($value === 'release'))
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="note-{{ $user->id }}">Begründung</label>
                            <input class="form-control" id="note-{{ $user->id }}" name="note" maxlength="255" @required($user->is_enabled)>
                            <small>Liest der Spieler bei einer Verwarnung oder Sperre.</small>
                        </div>
                    </div>
                    <div class="buttons"><button class="btn btn-primary"><i class="fas fa-gavel"></i> Entscheiden</button></div>
                </form>
            @else
                <p class="muted">Über {{ $user->is(auth()->user()) ? 'dein eigenes Konto' : 'das Team' }} entscheidet nur der Betreiber.</p>
            @endif
        </details>
    @empty
        <section class="panel"><p class="empty">Kein Konto gefunden.</p></section>
    @endforelse

    @if ($users->hasPages())
        <nav class="pager" aria-label="Seiten">
            @if ($users->previousPageUrl()) <a class="btn btn-sm btn-outline-primary" href="{{ $users->previousPageUrl() }}">Zurück</a> @endif
            <span>Seite {{ $users->currentPage() }} von {{ $users->lastPage() }}</span>
            @if ($users->nextPageUrl()) <a class="btn btn-sm btn-outline-primary" href="{{ $users->nextPageUrl() }}">Weiter</a> @endif
        </nav>
    @endif
@endsection
