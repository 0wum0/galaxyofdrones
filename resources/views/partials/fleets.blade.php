@php
    use App\Game\NewsManager;

    $translations = [
        'types' => __('messages.movement.types'),
        'return' => __('messages.fleets.return'),
        'failed' => __('messages.fleets.failed'),
        'called' => __('messages.station.called'),
        'recalled' => __('messages.fleets.recalled'),
        'sent' => __('messages.fleet.sent'),
    ];
@endphp
<fleets url="{{ route('api_fleet') }}"
        call-url="{{ str_replace('/0/', '/__id__/', route('api_fleet_call', 0)) }}"
        guard-url="{{ str_replace('/0', '/__id__', route('api_fleet_hangars', 0)) }}"
        :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="fleets modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.fleets.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-fleets') }}')">
                    <p>{{ __('messages.fleets.banner') }}</p>
                </div>
                <div v-if="success || failure" class="modal-body">
                    <p v-if="success" class="highlight-success mb-0" role="status">@{{ success }}</p>
                    <p v-if="failure" class="highlight-danger mb-0" role="alert">@{{ failure }}</p>
                </div>
                <div v-if="guard" class="modal-body separator">
                    <button type="button" class="btn btn-sm btn-primary mb-3" @click="guard = undefined"><i class="fas fa-arrow-left"></i> {{ __('messages.station.back') }}</button>
                    <div class="fairness-notice">
                        <img class="art" src="{{ NewsManager::image('fleet-escort') }}" alt="">
                        <div>
                            <h5>{{ __('messages.station.guard_title') }}: @{{ guard.name }} <small v-if="guard.username">(@{{ guard.username }})</small></h5>
                            <p>{{ __('messages.station.guard_help') }}</p>
                        </div>
                    </div>
                    <p v-if="!guard.planets.length" class="highlight-warning mb-0">{{ __('messages.fleet.no_fleet') }}</p>
                    <template v-else>
                        <h6>{{ __('messages.fleet.from') }}</h6>
                        <div class="fleet-planets">
                            <button v-for="item in guard.planets" :key="item.id" type="button" class="fleet-planet" :class="{active: item.id === guard.planetId}"
                                    :aria-pressed="`${item.id === guard.planetId}`" @click="selectHangar(item.id)">
                                <span class="item item-sm" :class="item.resource_id | item('planet')"></span>
                                <span><strong>@{{ item.name }}</strong></span>
                            </button>
                        </div>
                        <form class="fleet-form" @submit.prevent="sendGuard()">
                            <div v-for="unit in hangar.units" :key="unit.id" class="fleet-unit">
                                <span class="item item-sm" :class="unit | item('unit')"></span>
                                <label :for="`guard-unit-${unit.id}`">@{{ unit.name }}
                                    <small><i class="fas fa-shield-alt"></i> @{{ unit.defense | number(0) }} · <i class="far fa-clock"></i> @{{ unit.seconds | timer }}</small>
                                </label>
                                <div class="input-group">
                                    <div class="input-group-prepend">
                                        <button type="button" class="btn btn-primary" title="{{ __('messages.fleet.all') }}" @click="$set(guard.quantity, unit.id, unit.quantity)"><i class="fas fa-clipboard-check"></i></button>
                                    </div>
                                    <input :id="`guard-unit-${unit.id}`" v-model.number="guard.quantity[unit.id]" class="form-control" type="number" min="0" :max="unit.quantity" :placeholder="unit.quantity">
                                </div>
                            </div>
                            @includeWhen(config('game.commander.is_enabled'), 'partials.commander-picker', ['model' => 'guard.commanderId'])
                            <button class="btn btn-block btn-success" type="submit" :disabled="!canGuard">
                                {{ __('messages.station.station') }} <template v-if="guardSeconds"><i class="far fa-clock"></i> @{{ guardSeconds | timer }}</template>
                            </button>
                        </form>
                    </template>
                </div>
                <template v-else-if="data">
                    @foreach (['threats' => 'fa-exclamation-triangle', 'own' => 'fa-space-shuttle', 'friends' => 'fa-user-friends'] as $key => $icon)
                        <div class="modal-body separator">
                            <h5><i class="fas {{ $icon }}"></i> {{ __("messages.fleets.{$key}") }} <small v-if="data.{{ $key }}.length">(@{{ data.{!! $key !!}.length }})</small></h5>
                            <p v-if="!data.{{ $key }}.length" class="fleets-empty {{ $key === 'threats' ? 'highlight-success' : '' }}">{{ __("messages.fleets.no_{$key}") }}</p>
                            <div v-for="fleet in data.{{ $key }}" :key="fleet.id" class="fleets-row" :class="fleet.status">
                                <span class="fleets-ship"><span class="fleet-ship" :class="[$options.filters.item(fleet.unit_id, 'unit'), fleet.skin && `skin-${fleet.skin}`]"></span></span>
                                <div class="fleets-text">
                                    <strong>
                                        @if ($key !== 'own') @{{ fleet.username }}: @endif
                                        @{{ name(fleet) }}
                                    </strong>
                                    <span v-if="fleet.is_mine" class="badge badge-danger">{{ __('messages.fleets.on_you') }}</span>
                                    <span v-if="fleet.partners" class="badge badge-warning"><i class="fas fa-users"></i> {{ __('messages.fleets.group') }} +@{{ fleet.partners }}</span>
                                    <small>
                                        @{{ fleet.from }} <i class="fas fa-arrow-right"></i> @{{ fleet.to }}
                                        <template v-if="fleet.to_user">(@{{ fleet.to_user }})</template>
                                    </small>
                                    <small v-if="fleet.commander" class="fleet-commander"><img :src="fleet.commander.image" alt=""> @{{ fleet.commander.name }}</small>
                                    <small>
                                        <template v-if="fleet.units.length"><span v-for="(unit, index) in fleet.units" :key="unit.id"><template v-if="index">, </template>@{{ unit.quantity | number(0) }} @{{ unit.name }}</span></template>
                                        <template v-else>{{ __('messages.fleet.about') }} @{{ fleet.quantity | number(0) }} {{ __('messages.fleet.ships') }}</template>
                                    </small>
                                </div>
                                <strong class="fleets-time">
                                    <template v-if="fleet.is_joined"><i class="fas fa-shield-alt"></i> {{ __('messages.fleets.guarding') }}</template>
                                    <template v-else><i class="far fa-clock"></i> @{{ left(fleet) | timer }}</template>
                                </strong>
                                <div class="fleets-progress"><span :style="{width: `${progress(fleet)}%`}"></span></div>
                                <div class="fleets-actions">
                                    <button v-if="!fleet.is_joined && fleet.action" type="button" class="btn btn-sm" :class="fleet.action === 'join' ? 'btn-danger' : 'btn-success'" @click="openFleet(fleet)">
                                        @foreach (['join', 'defend', 'escort'] as $action)
                                            <template v-if="fleet.action === '{{ $action }}'">{{ __("messages.fleets.{$action}") }}</template>
                                        @endforeach
                                    </button>
                                    <button v-else-if="!fleet.is_joined" type="button" class="btn btn-sm btn-primary" @click="openFleet(fleet)">{{ __('messages.fleets.show') }}</button>
                                    @if ($key === 'threats')
                                        <button v-if="fleet.is_mine" type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="call(fleet)"><i class="fas fa-bullhorn"></i> {{ __('messages.fleets.call') }}</button>
                                        <button v-if="fleet.guard" type="button" class="btn btn-sm btn-success" @click="startGuard(fleet.guard)"><i class="fas fa-shield-alt"></i> {{ __('messages.fleets.guard') }}</button>
                                    @endif
                                    @if ($key === 'own')
                                        <button v-if="fleet.is_joined && fleet.type === {{ App\Models\Movement::TYPE_STATION }}" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" @click="recall(fleet)">{{ __('messages.fleets.recall') }}</button>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-outline-primary" @click="showPlanet(fleet)"><i class="fas fa-map-marker-alt"></i> {{ __('messages.fleets.map') }}</button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                    <div class="modal-body separator"><p class="fleets-empty">{{ __('messages.fleets.help') }}</p></div>
                </template>
            </div>
        </div>
    </div>
</fleets>
