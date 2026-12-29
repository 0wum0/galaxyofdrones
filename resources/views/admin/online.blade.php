{{-- Who is playing now. --}}
<h2><i class="online-dot {{ $online->isEmpty() ? 'is-empty' : '' }}"></i> {{ $online->count() }} gerade online</h2>
@forelse ($online as $item)
    <a class="online" href="{{ App\Admin\Menu::player($item['id'], $item['username']) }}">
        <img src="{{ $item['avatar'] }}" alt="">
        <span>
            <strong>{{ $item['username'] }}</strong>
            <small>Stufe {{ $item['level'] }}{{ $item['alliance'] ? " · [{$item['alliance']}]" : '' }}{{ $item['is_season'] ? ' · Saison' : '' }}</small>
        </span>
        <span class="online-time" title="Heute gespielt">
            @php $icon = ['mobile' => 'fa-mobile-alt', 'tablet' => 'fa-tablet-alt', 'desktop' => 'fa-desktop'][$item['device']] ?? 'fa-gamepad'; @endphp
            <i class="fas {{ $icon }}"></i> {{ App\Game\PresenceManager::text($item['today']) }}
            <small>heute</small>
        </span>
    </a>
@empty
    <p class="empty">Gerade spielt niemand. Die Liste aktualisiert sich von selbst.</p>
@endforelse
