{{-- The parameters "type" and "id" are expressions of the component. --}}
@if (config('game.speedup.is_enabled'))
    @php
        $seconds = (int) config('game.speedup.seconds');
        $time = $seconds % 3600
            ? __('messages.speedup.minutes', ['count' => round($seconds / 60)])
            : __('messages.speedup.hours', ['count' => $seconds / 3600]);
    @endphp
    <button type="button" class="btn btn-success btn-speedup" :disabled="remaining < 1 || isSkipping" @click="speedup({{ $type }}, {{ $id }})">
        <i class="fas" :class="isSkipping ? 'fa-spinner fa-spin' : 'fa-forward'"></i>
        <span>{{ __('messages.speedup.button', ['time' => $time]) }}</span>
        <span class="speedup-cost"><img src="{{ App\Game\NewsManager::image('solarion') }}" alt="{{ __('messages.solarion.name') }}"> {{ config('game.speedup.cost') }}</span>
    </button>
@endif
