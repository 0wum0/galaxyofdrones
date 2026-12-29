@extends('admin.layout')

@section('subtitle', 'Übersicht')

@section('content')
    @include('admin.hero', ['title' => 'Hallo '.auth()->user()->username, 'image' => 'banner-admin', 'text' => 'Dein Bereich als Spiel-Admin: Hier hältst du das Spiel fair und freundlich.'])

    <section class="todos" aria-label="Zu erledigen">
        @foreach ([
            ['admin_watch', 'Anti-Cheat', 'watch', $todos['admin_watch']],
            ['admin_reports', 'Meldungen', 'report', $todos['admin_reports']],
            ['admin_accounts', 'Konten', 'forum-team', null],
        ] as [$name, $title, $image, $count])
            <a href="{{ route($name) }}" @class(['todo', 'is-open' => $count])>
                <img src="{{ App\Game\NewsManager::image($image) }}" alt="">
                <span>
                    <strong>{{ $title }}</strong>
                    <small>
                        <i class="fas {{ $count === null ? 'fa-search' : ($count ? 'fa-exclamation-circle' : 'fa-check-circle') }}"></i>
                        {{ $count === null ? 'Spieler finden und verwarnen' : ($count ? $count.($count === 1 ? ' wartet' : ' warten').' auf dich' : 'Alles erledigt') }}
                    </small>
                </span>
            </a>
        @endforeach
    </section>

    <div class="wide-columns">
        <section class="panel online-list" data-online="{{ route('admin_online') }}">
            @include('admin.online')
        </section>
        <section class="panel">
            <h2><i class="fas fa-user-shield"></i> Das darfst du</h2>
            <ul>
                <li>Meldungen und auffällige Spieler prüfen und entscheiden</li>
                <li>Spieler verwarnen, sperren und wieder entsperren</li>
                <li>Im Spiel: Forum pflegen und Fragen im Support beantworten</li>
            </ul>
            <p class="muted">Einstellungen, Planeten, Rohstoffe, Shop und das Team ändert nur der Betreiber. Alles, was du entscheidest, steht mit deinem Namen im Protokoll. Frag im Zweifel erst nach, bevor du sperrst.</p>
        </section>
    </div>
@endsection
