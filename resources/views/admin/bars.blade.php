{{-- Bars with their numbers: $items, and $total if the share is shown. --}}
@php $max = max(1, $total ?? max($items ?: [0])); @endphp
<table class="bars">
    @foreach ($items as $label => $count)
        <tr>
            <th scope="row">{{ $label }}</th>
            <td class="bars-bar" aria-hidden="true"><span style="width: {{ round(min(1, $count / $max) * 100, 1) }}%"></span></td>
            <td class="number">
                {{ number_format($count, 0, ',', '.') }}
                @isset($total) <small>{{ round($count / $max * 100) }} %</small> @endisset
            </td>
        </tr>
    @endforeach
</table>
