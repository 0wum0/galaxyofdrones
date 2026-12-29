{{-- A ring with its legend: $title and $items (label => count). --}}
@php
    $total = array_sum($items);
    $offset = 0;
@endphp
<section class="panel donut" data-donut>
    <h2>{{ $title }}</h2>
    @if ($total)
        <div class="donut-body">
            <div class="donut-ring">
                <svg viewBox="0 0 120 120" aria-hidden="true">
                    @foreach (array_values($items) as $index => $count)
                        @if ($count)
                            @php $part = $count / $total * 100; @endphp
                            <circle class="color-{{ $index + 1 }}" cx="60" cy="60" r="48" pathLength="100" data-index="{{ $index }}"
                                    style="--part: {{ round($part >= 100 ? 100 : max(.5, $part - .8), 2) }}; stroke-dashoffset: -{{ round($offset, 2) }}"/>
                            @php $offset += $part; @endphp
                        @endif
                    @endforeach
                </svg>
                <span class="donut-center"><strong data-total="{{ number_format($total, 0, ',', '.') }}">{{ number_format($total, 0, ',', '.') }}</strong><small>Spieler</small></span>
            </div>
            <ul class="donut-legend">
                @foreach ($items as $label => $count)
                    <li data-index="{{ $loop->index }}" data-value="{{ number_format($count, 0, ',', '.') }}">
                        <i class="color-{{ $loop->iteration }}"></i> <span>{{ $label }}</span>
                        <strong>{{ number_format($count, 0, ',', '.') }}</strong> <small>{{ round($count / $total * 100) }} %</small>
                    </li>
                @endforeach
            </ul>
        </div>
    @else
        <p class="empty">Dafür gibt es noch keine Daten. Sie kommen, sobald jemand spielt.</p>
    @endif
</section>
