@extends('admin.layout')

@section('subtitle', 'Auswertung')

@section('content')
    @include('admin.hero', ['title' => 'Auswertung', 'image' => 'banner-fame', 'text' => 'Wie viele spielen, ob sie wiederkommen und was sie im Spiel machen.'])

    <div class="panel intro">
        <img src="{{ App\Game\NewsManager::image('statistics') }}" alt="">
        <div>
            <p>Hier siehst du, wie viele Leute spielen, ob sie wiederkommen und was sie im Spiel machen. Bots zählen nicht mit.</p>
            @if (! config('game.statistic.is_enabled'))
                <p class="text-warning"><i class="fas fa-exclamation-triangle"></i> Die Spieltage werden gerade nicht gespeichert. Einschalten kannst du das unter „Einstellungen“.</p>
            @elseif (! $since)
                <p class="muted">Die Spieltage werden ab jetzt gezählt. Die ersten Zahlen siehst du, sobald jemand spielt.</p>
            @elseif ($isShort)
                <p class="muted">Die Spieltage werden erst seit dem {{ $since->format('d.m.Y') }} gezählt. Davor stehen die Balken auf null.</p>
            @endif
        </div>
    </div>

    <nav class="periods" aria-label="Zeitraum">
        @foreach (App\Http\Controllers\Admin\StatisticController::PERIODS as $period)
            <a class="btn {{ $period === $days ? 'btn-primary' : 'btn-outline-primary' }}"
               href="{{ route('admin_statistics', ['tage' => $period]) }}"
               @if ($period === $days) aria-current="true" @endif>{{ $period }} Tage</a>
        @endforeach
    </nav>

    <div class="tiles">
        @foreach ($stats as [$title, $value, $icon, $hint])
            <div class="tile">
                <span class="tile-title"><i class="fas {{ $icon }}"></i> {{ $title }}</span>
                <strong>{{ number_format($value, 0, ',', '.') }}</strong>
                <small>{{ $hint }}</small>
            </div>
        @endforeach
    </div>

    <div class="columns">
        @foreach ($charts as $title => $chart)
            @include('admin.chart', ['days' => $chart, 'average' => $loop->first ? $average : null])
        @endforeach

        <section class="panel">
            <h2>Kommen neue Spieler wieder?</h2>
            <p class="muted">Von den neuen Spielern der letzten {{ $days }} Tage waren so viele nach dieser Zeit noch einmal da.</p>
            @if (array_sum(array_column($returning, 'total')))
                <table class="bars">
                    @foreach ($returning as $day => $item)
                        <tr>
                            <th scope="row">Nach {{ $day }} {{ $day === 1 ? 'Tag' : 'Tagen' }}</th>
                            @if ($item['total'])
                                <td class="bars-bar" aria-hidden="true"><span style="width: {{ round($item['count'] / $item['total'] * 100, 1) }}%"></span></td>
                                <td class="number">{{ round($item['count'] / $item['total'] * 100) }} % <small>{{ $item['count'] }} von {{ $item['total'] }}</small></td>
                            @else
                                <td class="muted" colspan="2">noch niemand so lange dabei</td>
                            @endif
                        </tr>
                    @endforeach
                </table>
            @else
                <p class="empty">Dafür gibt es noch zu wenig Daten. Gezählt werden Spieler, die sich seit dem Start der Auswertung angemeldet haben.</p>
            @endif
        </section>

        <section class="panel">
            <h2>Einladungen und geteilte Schlachten</h2>
            <p class="muted">In den letzten {{ $days }} Tagen</p>
            <table class="list">
                @foreach ($invitations as $title => $count)
                    <tr><th scope="row">{{ $title }}</th><td class="number">{{ number_format($count, 0, ',', '.') }}</td></tr>
                @endforeach
            </table>
        </section>
    </div>

    <h2>Alle Spieler zusammen</h2>
    <p class="muted">Diese Zahlen hängen nicht vom Zeitraum ab.</p>

    <div class="columns">
        <section class="panel">
            <h2>Wie weit kommen die Spieler?</h2>
            <p class="muted">Ein großer Sprung zeigt, wo viele aufhören.</p>
            @include('admin.bars', ['items' => $progress, 'total' => reset($progress)])
        </section>

        <section class="panel">
            <h2>Was wird gespielt?</h2>
            <p class="muted">So viele der {{ number_format($started, 0, ',', '.') }} Spieler mit Planet haben das schon einmal gemacht.</p>
            @include('admin.bars', ['items' => $usage, 'total' => $started])
        </section>

        <section class="panel">
            <h2>Einführung Schritt für Schritt</h2>
            <p class="muted">So viele der neuen Spieler aus den letzten {{ $days }} Tagen haben den Schritt geschafft. Wo der Balken kürzer wird, hören Spieler auf.</p>
            @if (reset($steps))
                @include('admin.bars', ['items' => $steps, 'total' => reset($steps)])
            @else
                <p class="empty">In diesem Zeitraum hat noch niemand angefangen.</p>
            @endif
        </section>

        <section class="panel">
            <h2>An welcher Stelle hören Spieler auf?</h2>
            <p class="muted">Spieler, die seit 7 Tagen nicht da waren. Der längste Balken zeigt, wo sich eine Verbesserung am meisten lohnt.</p>
            @if ($stages === null)
                <p class="empty">Das zeigt die Auswertung, sobald die Spieltage seit einer Woche gezählt werden.</p>
            @elseif ($stages)
                @include('admin.bars', ['items' => $stages, 'total' => array_sum($stages)])
            @else
                <p class="empty">Bisher niemand.</p>
            @endif
        </section>
        <section class="panel">
            <h2>Wo hören Spieler in der Einführung auf?</h2>
            <p class="muted">Spieler, die seit 7 Tagen nicht da waren, und der Schritt, an dem sie stehen.</p>
            @if ($lost === null)
                <p class="empty">Das zeigt die Auswertung, sobald die Spieltage seit einer Woche gezählt werden.</p>
            @elseif ($lost)
                @include('admin.bars', ['items' => $lost, 'total' => null])
            @else
                <p class="empty">Bisher niemand.</p>
            @endif
        </section>
    </div>
@endsection
