{{-- It disappears by itself after some weeks. --}}
@if (request()->getHost() === config('game.moved.host') && now()->lt(config('game.moved.until')))
    <aside class="moved">
        <div class="moved-image" style="background-image: url('{{ App\Game\NewsManager::image('banner-move') }}')">
            <h2>{{ __('messages.moved.title') }}</h2>
        </div>
        <div class="moved-text">
            <p>{{ __('messages.moved.text', ['host' => config('game.moved.host')]) }}</p>
            <ul>
                <li><i class="fas fa-mobile-alt"></i> <span>{{ __('messages.moved.app') }}</span></li>
                <li><i class="fas fa-bell"></i> <span>{{ __('messages.moved.push') }}</span></li>
            </ul>
        </div>
    </aside>
@endif
