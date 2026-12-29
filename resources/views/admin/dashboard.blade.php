@extends('admin.layout')

@section('subtitle', 'Übersicht')

@php
    $places = ['admin_watch' => ['Anti-Cheat', 'watch'], 'admin_reports' => ['Meldungen', 'report'], 'admin_team' => ['Support', 'banner-support']];
@endphp

@section('content')
    @include('admin.hero', ['title' => 'Kommandozentrale', 'image' => 'banner-admin', 'text' => 'Alles Wichtige auf einen Blick: wer spielt, wie lange, und wo du gebraucht wirst.'])

    @if (! config('game.statistic.is_enabled'))
        <p class="notice"><i class="fas fa-exclamation-triangle"></i> Spielzeit und Online-Liste werden gerade nicht gemessen. Einschalten kannst du das unter <a href="{{ route('admin_settings') }}#teilen">Einstellungen</a>.</p>
    @endif

    @unless ($hasTwoFactor)
        <p class="notice"><i class="fas fa-user-shield"></i> Schütze dein Admin-Konto mit einem zweiten Code: im Spiel oben rechts auf das Zahnrad, dann „Profil“ und „Zwei-Faktor-Anmeldung“.</p>
    @endunless

    <section class="todos" aria-label="Zu erledigen">
        @foreach ($places as $name => [$title, $image])
            <a href="{{ route($name) }}" @class(['todo', 'is-open' => $todos[$name]])>
                <img src="{{ App\Game\NewsManager::image($image) }}" alt="">
                <span>
                    <strong>{{ $title }}</strong>
                    <small>
                        <i class="fas {{ $todos[$name] ? 'fa-exclamation-circle' : 'fa-check-circle' }}"></i>
                        {{ $todos[$name] ? $todos[$name].($todos[$name] === 1 ? ' wartet' : ' warten').' auf dich' : 'Alles erledigt' }}
                    </small>
                </span>
            </a>
        @endforeach
    </section>

    <div class="tiles">
        @foreach ($stats as [$title, $value, $icon, $hint, $days, $url])
            <a class="tile" href="{{ $url }}">
                <span class="tile-title"><i class="fas {{ $icon }}"></i> {{ $title }}</span>
                <strong @if (is_numeric($value)) data-count @endif>{{ $value }}</strong>
                <small>{{ $hint }}</small>
                @if ($days && max($days))
                    @php $values = array_values(array_slice($days, -14)); $max = max(1, ...$values); @endphp
                    <svg class="spark" viewBox="0 0 130 24" preserveAspectRatio="none" aria-hidden="true">
                        <polyline points="{{ implode(' ', array_map(fn ($value, $i) => ($i * 10).','.round(22 - $value / $max * 20, 1), $values, array_keys($values))) }}"/>
                    </svg>
                @endif
            </a>
        @endforeach
    </div>

    <div class="wide-columns">
        <section class="panel" data-tabs>
            <h2>So entwickelt sich dein Spiel</h2>
            @foreach ($charts as [$title, $subtitle, $days, $format])
                <div data-tab="{{ $title }}">@include('admin.area')</div>
            @endforeach
        </section>
        <section class="panel online-list" data-online="{{ route('admin_online') }}">
            @include('admin.online')
        </section>
    </div>

    <h2 class="part"><i class="fas fa-users"></i> Deine Spieler</h2>
    <div class="columns donuts">
        @foreach ($donuts as [$title, $items])
            @include('admin.donut')
        @endforeach
    </div>

    <div class="columns" id="spielzeit">
        <section class="panel" data-tabs>
            <h2><i class="fas fa-crown"></i> Meiste Spielstunden</h2>
            @foreach ($rankings as $title => $ranking)
                <div data-tab="{{ $title }}">
                    @if ($ranking->isEmpty())
                        <p class="empty">Die Spielzeit wird ab jetzt gemessen. Hier stehen bald die fleißigsten Spieler.</p>
                    @else
                        <ol class="ranking">
                            @foreach ($ranking as $item)
                                <li>
                                    <a href="{{ route('admin_edit', ['spieler', $item['user']->id]) }}">
                                        <img src="{{ $item['user']->avatar() }}" alt="">
                                        <span>
                                            <span class="ranking-name"><strong>{{ $item['user']->username }}</strong> <b>{{ App\Game\PresenceManager::text($item['seconds']) }}</b></span>
                                            <span class="ranking-bar"><i style="width: {{ round($item['seconds'] / $ranking[0]['seconds'] * 100, 1) }}%"></i></span>
                                            <small>{{ $item['days'] === 1 ? '1 Tag' : "{$item['days']} Tage" }} gespielt{{ $item['days'] ? ', im Schnitt '.App\Game\PresenceManager::text($item['seconds'] / $item['days']) : '' }}</small>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            @endforeach
        </section>

        <div class="stack">
            @include('admin.chart', [
            'title' => 'Zu welcher Uhrzeit wird gespielt?', 'days' => $hours, 'head' => 'Uhrzeit',
            'subtitle' => 'Spieler je Stunde, Schnitt der letzten '.App\Game\InsightManager::DAYS.' Tage', 'unit' => 'in einer Stunde', 'decimals' => 1,
        ])
        <section class="panel">
            <h2><i class="fas fa-heartbeat"></i> Zustand</h2>
            <table class="list">
                @foreach ($status as [$title, $isGood, $value])
                    <tr>
                        <th scope="row">{{ $title }}</th>
                        <td>
                            <i class="fas {{ $isGood ? 'fa-check-circle text-success' : 'fa-exclamation-triangle text-warning' }}"></i>
                            <span class="sr-only">{{ $isGood ? 'In Ordnung:' : 'Achtung:' }}</span>
                            {{ $value }}
                        </td>
                    </tr>
                @endforeach
            </table>
        </section>
        </div>
    </div>

    <h2 class="part"><i class="fas fa-globe-americas"></i> In der Galaxie</h2>
    <div class="tiles is-small">
        @foreach ($galaxy as [$title, $value, $icon, $key, $hint])
            <a class="tile" href="{{ $key === 'bots' ? route('admin_bots') : route('admin_index', $key) }}">
                <span class="tile-title"><i class="fas {{ $icon }}"></i> {{ $title }}</span>
                <strong>{{ number_format($value, 0, ',', '.') }}</strong>
                <small>{{ $hint }}</small>
            </a>
        @endforeach
    </div>

    <div class="columns">
        <section class="panel">
            <h2><i class="fas fa-user-plus"></i> Neue Spieler</h2>
            <table class="list">
                @foreach ($newUsers as $user)
                    <tr>
                        <td><a class="player" href="{{ route('admin_edit', ['spieler', $user->id]) }}"><img src="{{ $user->avatar() }}" alt=""> {{ $user->username }}</a></td>
                        <td class="number">{{ $user->created_at?->locale('de')->diffForHumans() }}</td>
                    </tr>
                @endforeach
            </table>
        </section>

        <section class="panel">
            <h2><i class="fas fa-trophy"></i> Beste Spieler</h2>
            <table class="list">
                <tr><th>Spieler</th><th class="number">Stufe</th><th class="number">Planeten</th></tr>
                @foreach ($topUsers as $user)
                    <tr>
                        <td><a class="player" href="{{ route('admin_edit', ['spieler', $user->id]) }}"><img src="{{ $user->avatar() }}" alt=""> {{ $user->username }}</a></td>
                        <td class="number">{{ $user->level }}</td>
                        <td class="number">{{ $user->planets_count }}</td>
                    </tr>
                @endforeach
            </table>
        </section>
    </div>
@endsection
