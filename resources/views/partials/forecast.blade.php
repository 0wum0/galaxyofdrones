@php
    use App\Game\NewsManager;

    $results = ['win' => ['log-victory', 'success'], 'close' => ['fleet-late', 'warning'], 'lose' => ['log-defeat', 'danger']];
@endphp
<div v-if="forecast && !selected.enemy" class="modal-body separator forecast" aria-live="polite">
    <div v-if="!forecast.report" class="fairness-notice mb-0">
        <img class="art" src="{{ NewsManager::image('log-scout') }}" alt="">
        <div>
            <strong>{{ __('messages.forecast.unknown') }}</strong>
            <p>{{ __('messages.forecast.unknown_help') }}</p>
            <button type="button" class="btn btn-sm btn-primary" @click="scoutFirst()">
                <i class="fas fa-binoculars"></i>
                {{ __('messages.forecast.scout') }}
            </button>
        </div>
    </div>
    <template v-else>
        <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-forecast') }}')">
            <p>{{ __('messages.forecast.title') }}</p>
        </div>
        <p v-if="!forecast.result" class="mb-2">{{ __('messages.forecast.choose') }}</p>
        @foreach ($results as $result => [$image, $color])
            <div v-if="forecast.result === '{{ $result }}'" class="fairness-notice">
                <img class="art" src="{{ NewsManager::image($image) }}" alt="">
                <div>
                    <strong class="highlight-{{ $color }}">{{ __("messages.forecast.{$result}") }}</strong>
                    <p>{{ __("messages.forecast.{$result}_help") }}</p>
                </div>
            </div>
        @endforeach
        <dl class="forecast-values">
            <div v-if="forecast.result">
                <dt>{{ __('messages.forecast.attack') }}</dt>
                <dd>@{{ forecast.attack | number }}</dd>
            </div>
            <div>
                <dt>{{ __('messages.forecast.defense') }}</dt>
                <dd>@{{ range(forecast.defense) }}</dd>
            </div>
            <template v-if="forecast.result">
                <div>
                    <dt>{{ __('messages.forecast.losses') }}</dt>
                    <dd class="highlight-danger">@{{ range(forecast.losses) }} {{ __('messages.forecast.of') }} @{{ forecast.quantity | number }}</dd>
                </div>
                <div v-if="forecast.enemy_quantity">
                    <dt>{{ __('messages.forecast.enemy_losses') }}</dt>
                    <dd>@{{ range(forecast.enemy_losses) }} {{ __('messages.forecast.of') }} @{{ forecast.enemy_quantity | number }}</dd>
                </div>
                <div v-if="forecast.result !== 'lose' && forecast.loot">
                    <dt>{{ __('messages.forecast.loot') }}</dt>
                    <dd class="highlight-success">@{{ forecast.loot | number }}</dd>
                </div>
                <div v-if="forecast.result !== 'lose' && forecast.levels">
                    <dt>{{ __('messages.forecast.levels') }}</dt>
                    <dd>@{{ forecast.levels | number }}</dd>
                </div>
            </template>
        </dl>
        <div v-if="forecast.result && forecast.units.length > 1" class="forecast-units">
            <span v-for="unit in forecast.units" :key="unit.id">
                <span class="item item-sm" :class="unit | item('unit')"></span>
                <span>@{{ unit.name }}<br><small>{{ __('messages.forecast.losses') }}: @{{ range(unit.losses) }}</small></span>
            </span>
        </div>
        <small class="d-block">
            <template v-if="forecast.report.is_scout">{{ __('messages.forecast.source_scout') }}</template>
            <template v-else>{{ __('messages.forecast.source_battle') }}</template>
            @{{ forecast.report.created_at | fromNow }}.
            {{ __('messages.forecast.hint') }}
        </small>
    </template>
</div>
