{{-- A line with an area: $title, $subtitle, $days (label => value) and $format. --}}
@php
    $labels = array_keys($days);
    $values = array_values($days);
    // The highest line has a round number.
    $max = max(1, ...$values);
    $step = 10 ** max(0, strlen((string) (int) $max) - 1);
    $top = max(4, (int) (ceil($max / $step * 2) / 2 * $step));
    $width = 1000 / max(1, count($values) - 1);
    $points = array_map(fn ($value, $i) => round($i * $width, 1).','.round(200 - $value / $top * 190, 1), $values, array_keys($values));
@endphp
<figure class="area" data-area="{{ json_encode(array_map(fn ($label, $value) => [$label, $format($value), round((200 - $value / $top * 190) / 2, 2)], $labels, $values)) }}">
    <figcaption>{{ $subtitle }}, letzte {{ count($days) }} Tage</figcaption>
    <div class="area-plot" role="img" aria-label="{{ $title }}: zuletzt {{ $format(end($values)) }}, höchstens {{ $format($max) }} am Tag">
        @foreach ([1, .5, 0] as $part)
            <span class="area-line" style="top: {{ 100 - $part * 95 }}%">@if ($part) <small>{{ $format($top * $part) }}</small> @endif</span>
        @endforeach
        <svg viewBox="0 0 1000 200" preserveAspectRatio="none" aria-hidden="true">
            <polygon points="0,200 {{ implode(' ', $points) }} 1000,200"/>
            <polyline points="{{ implode(' ', $points) }}"/>
        </svg>
        <span class="area-cursor" hidden></span>
        <span class="area-dot" hidden></span>
        <span class="tip" hidden></span>
    </div>
    <div class="chart-axis"><span>{{ $labels[0] }}</span><span>{{ $labels[intdiv(count($labels), 2)] }}</span><span>{{ end($labels) }}</span></div>
    <details>
        <summary>Als Tabelle</summary>
        <table class="list">
            <tr><th>Tag</th><th class="number">{{ $title }}</th></tr>
            @foreach (array_reverse($days, true) as $day => $value)
                <tr><td>{{ $day }}</td><td class="number">{{ $format($value) }}</td></tr>
            @endforeach
        </table>
    </details>
</figure>
