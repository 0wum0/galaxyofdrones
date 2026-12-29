{{-- One bar for every day: $title and $days. The sum of players would count somebody twice, so $average can replace it. --}}
@php
    $max = max($days);
    $total = array_sum($days);
    $labels = array_keys($days);
@endphp
<section class="panel">
    <h2>{{ $title }}</h2>
    <p class="muted">
        @isset($subtitle)
            {{ $subtitle }}
        @else
        Letzte {{ count($days) }} Tage,
        @if (isset($average))
            im Schnitt {{ number_format($average, 1, ',', '.') }}
        @else
            zusammen {{ number_format($total, 0, ',', '.') }}
        @endif
        @endisset
    </p>
    @if ($total)
        <div class="chart" role="img" aria-label="{{ $title }}: höchstens {{ $max }} {{ $unit ?? 'an einem Tag' }}">
            <span class="chart-max">{{ number_format($max, $decimals ?? 0, ',', '.') }}</span>
            <div class="chart-bars">
                @foreach ($days as $day => $count)
                    <div class="chart-bar" data-tip="{{ $day }} {{ number_format($count, $decimals ?? 0, ',', '.') }}">
                        <span style="height: {{ round($count / $max * 100, 1) }}%"></span>
                    </div>
                @endforeach
            </div>
            <div class="chart-axis"><span>{{ $labels[0] }}</span><span>{{ $labels[intdiv(count($labels), 2)] }}</span><span>{{ end($labels) }}</span></div>
        </div>
        <details>
            <summary>Als Tabelle</summary>
            <table class="list">
                <tr><th>{{ $head ?? 'Tag' }}</th><th class="number">Anzahl</th></tr>
                @foreach (array_filter($days) as $day => $count)
                    <tr><td>{{ $day }}</td><td class="number">{{ number_format($count, $decimals ?? 0, ',', '.') }}</td></tr>
                @endforeach
            </table>
        </details>
    @else
        <p class="empty">In diesem Zeitraum gab es noch keine.</p>
    @endif
</section>
