@php
    use App\Game\NewsManager;

    $translations = Illuminate\Support\Arr::only(__('messages.discovery'), ['sent', 'failed']) + __('messages.siege.sent');
    $bonuses = [
        'nebula' => config('game.discovery.nebula_penalty'),
        'asteroids' => config('game.discovery.sector_bonus'),
        'pulsar' => config('game.discovery.sector_bonus'),
    ];
@endphp
<discovery list-url="{{ route('api_discovery') }}"
           url="{{ route('api_discovery_show', ['__kind__', '__discovery__']) }}"
           store-url="{{ route('api_discovery_store', '__wreck__') }}"
           works-url="{{ route('api_discovery_works_store', '__structure__') }}"
           :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="discovery-modal modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <template v-if="!data">{{ __('messages.discovery.title') }}</template>
                        <template v-else-if="data.kind === 'wormhole'">{{ __('messages.discovery.wormhole') }}</template>
                        <template v-else-if="data.kind === 'works'">@{{ data.name }}</template>
                        <template v-else-if="data.kind === 'core'">{{ __('messages.discovery.core') }}</template>
                        <template v-else-if="data.is_asteroid">{{ __('messages.discovery.asteroid') }}</template>
                        <template v-else-if="data.is_secret">{{ __('messages.discovery.secret') }}</template>
                        <template v-else-if="data.kind === 'wreck'">{{ __('messages.discovery.wreck') }}</template>
                        @foreach ($bonuses as $type => $bonus)
                            <template v-else-if="data.type === '{{ $type }}'">{{ __("messages.discovery.sectors.{$type}.name") }}</template>
                        @endforeach
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div v-if="isGone" class="modal-body">
                    <div class="fairness-notice mb-0">
                        <img class="art" src="{{ NewsManager::image('discovery-map') }}" alt="">
                        <p role="status">{{ __('messages.discovery.gone') }}</p>
                    </div>
                </div>
                <template v-else-if="list">
                    <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-discovery') }}')">
                        <p>{{ __('messages.discovery.banner') }}</p>
                    </div>
                    <div v-if="isEmpty" class="modal-body">
                        <p class="mb-0">{{ __('messages.discovery.empty') }}</p>
                    </div>
                    @foreach (['works' => 'list_works', 'wrecks' => 'list_wrecks', 'wormholes' => 'list_wormholes', 'sectors' => 'list_sectors'] as $key => $title)
                        <div v-if="list.{{ $key }}.length" class="modal-body separator">
                            <h5>{{ __("messages.discovery.{$title}") }}</h5>
                            <div class="discovery-list">
                                <button v-for="item in list.{{ $key }}" :key="item.id" type="button" class="discovery-item" @click="select(item)">
                                    @if ($key === 'works')
                                        <img class="art" :src="item.image" alt="">
                                    @elseif ($key === 'sectors')
                                        @foreach ($bonuses as $type => $bonus)
                                            <img v-if="item.type === '{{ $type }}'" class="art" src="{{ NewsManager::image("discovery-{$type}") }}" alt="">
                                        @endforeach
                                    @else
                                        @if ($key === 'wrecks')
                                            <img v-if="item.is_asteroid" class="art" src="{{ NewsManager::image('discovery-asteroid') }}" alt="">
                                            <img v-else class="art" src="{{ NewsManager::image('discovery-wreck') }}" alt="">
                                        @else
                                            <img class="art" src="{{ NewsManager::image('discovery-wormhole') }}" alt="">
                                        @endif
                                    @endif
                                    <span>
                                        @if ($key === 'sectors')
                                            @foreach ($bonuses as $type => $bonus)
                                                <strong v-if="item.type === '{{ $type }}'">{{ __("messages.discovery.sectors.{$type}.name") }}</strong>
                                            @endforeach
                                        @elseif ($key === 'works')
                                            <strong :class="{'highlight-success': item.is_own}">@{{ item.name }} [@{{ item.alliance.tag }}]</strong>
                                        @elseif ($key === 'wrecks')
                                            <strong v-if="item.is_asteroid">{{ __('messages.discovery.asteroid') }}</strong>
                                            <strong v-else-if="item.is_secret">{{ __('messages.discovery.secret') }}</strong>
                                            <strong v-else>{{ __('messages.discovery.wreck') }}</strong>
                                        @else
                                            <strong>{{ __('messages.discovery.wormhole') }}</strong>
                                        @endif
                                        <small>{{ __('messages.discovery.distance') }} @{{ item.distance | number(0) }}</small>
                                        @if ($key === 'works')
                                            <small>{{ __('messages.siege.health') }} @{{ item.health }} %</small>
                                        @elseif ($key !== 'sectors')
                                            <small><i class="far fa-clock"></i> @{{ item.remaining | timer }}</small>
                                        @endif
                                        @if ($key === 'wrecks')
                                            <small v-if="item.has_blackbox" class="highlight-warning">{{ __('messages.discovery.has_blackbox') }}</small>
                                        @endif
                                    </span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </template>
                <template v-else-if="data">
                    <div v-if="data.kind === 'wreck'" class="art-banner" style="background-image: url('{{ NewsManager::image('banner-wreck') }}')">
                        <p v-if="data.is_asteroid">{{ __('messages.discovery.asteroid_banner') }}</p>
                        <p v-else>{{ __('messages.discovery.wreck_banner') }}</p>
                    </div>
                    <div v-else class="art-banner" style="background-image: url('{{ NewsManager::image('banner-discovery') }}')">
                        <p>{{ __('messages.discovery.banner') }}</p>
                    </div>
                    <div class="modal-body separator">
                        @foreach ($bonuses as $type => $bonus)
                            <div v-if="data.type === '{{ $type }}'" class="fairness-notice">
                                <img class="art" src="{{ NewsManager::image("discovery-{$type}") }}" alt="">
                                <div>
                                    <p>{{ __("messages.discovery.sectors.{$type}.description") }}</p>
                                    <p class="{{ $type === 'nebula' ? 'highlight-warning' : 'highlight-success' }}">{{ __("messages.discovery.sectors.{$type}.effect", ['value' => $bonus]) }}</p>
                                </div>
                            </div>
                        @endforeach
                        <div v-if="data.kind === 'wormhole'" class="fairness-notice">
                            <img class="art" src="{{ NewsManager::image('discovery-wormhole') }}" alt="">
                            <div>
                                <p>{{ __('messages.discovery.wormhole_help') }}</p>
                            </div>
                        </div>
                        <div v-if="isWorks" class="fairness-notice">
                            <img class="art" :src="data.image" alt="">
                            <div>
                                <p v-if="data.is_own">{{ __('messages.siege.help_own') }}</p>
                                <p v-else>{{ __('messages.siege.help_foreign', ['share' => config('game.megastructure.loot_share')]) }}</p>
                                <div class="progress">
                                    <div class="progress-bar" :class="data.health > 50 ? 'bg-success' : 'bg-danger'" :style="{width: `${data.health}%`}"></div>
                                </div>
                                <small>{{ __('messages.siege.health') }} @{{ data.health }} %</small>
                            </div>
                        </div>
                        <div v-if="data.kind === 'core'" class="fairness-notice">
                            <img class="art" src="{{ NewsManager::image('law-truce') }}" alt="">
                            <div>
                                <h5>{{ __('messages.council.laws.truce.name') }}</h5>
                                <p>{{ __('messages.council.laws.truce.description') }}</p>
                            </div>
                        </div>
                        <div v-if="data.is_asteroid" class="fairness-notice">
                            <img class="art" src="{{ NewsManager::image('discovery-asteroid') }}" alt="">
                            <div>
                                <p>{{ __('messages.discovery.asteroid_help') }}</p>
                            </div>
                        </div>
                        <div v-else-if="data.kind === 'wreck'" class="fairness-notice">
                            <img v-if="data.has_blackbox" class="art" src="{{ NewsManager::image('discovery-blackbox') }}" alt="">
                            <img v-else class="art" src="{{ NewsManager::image('discovery-wreck') }}" alt="">
                            <div>
                                <p>{{ __('messages.discovery.wreck_help') }}</p>
                                <p v-if="data.has_blackbox" class="highlight-warning">{{ __('messages.discovery.blackbox_help') }}</p>
                            </div>
                        </div>
                        <dl class="fleet-facts">
                            <dt>{{ __('messages.discovery.position') }}</dt>
                            <dd>@{{ data.x }} / @{{ data.y }}</dd>
                            <dt>{{ __('messages.discovery.distance') }}</dt>
                            <dd>@{{ data.distance | number(0) }}</dd>
                            <template v-if="data.kind === 'wormhole'">
                                <dt>{{ __('messages.discovery.exit') }}</dt>
                                <dd>@{{ data.end.x }} / @{{ data.end.y }}</dd>
                                <dt>{{ __('messages.discovery.saves') }}</dt>
                                <dd>@{{ data.length | number(0) }}</dd>
                            </template>
                            <template v-if="isWorks">
                                <dt>{{ __('messages.alliance.singular') }}</dt>
                                <dd>[@{{ data.alliance.tag }}] @{{ data.alliance.name }}</dd>
                                <dt>{{ __('validation.attributes.level') }}</dt>
                                <dd>@{{ data.level }}</dd>
                                <dt>{{ __('messages.siege.defense') }}</dt>
                                <dd>@{{ data.defense | number(0) }} <small v-if="!data.is_own">{{ __('messages.siege.plus_guards') }}</small></dd>
                                <template v-if="remaining > 0">
                                    <dt>{{ __('messages.siege.protected') }}</dt>
                                    <dd class="highlight-success"><i class="far fa-clock"></i> @{{ remaining | timer }}</dd>
                                </template>
                            </template>
                            <template v-else-if="data.kind !== 'sector' && data.kind !== 'core'">
                                <dt>{{ __('messages.discovery.closes') }}</dt>
                                <dd><i class="far fa-clock"></i> @{{ remaining | timer }}</dd>
                            </template>
                        </dl>
                        <div class="discovery-actions">
                            <button type="button" class="btn btn-primary" @click="move(data)">{{ __('messages.discovery.show_map') }}</button>
                            <button v-if="data.kind === 'wormhole'" type="button" class="btn btn-primary" @click="move(data.end)">{{ __('messages.discovery.show_exit') }}</button>
                            <button type="button" class="btn btn-primary" @click="back()">{{ __('messages.discovery.all') }}</button>
                        </div>
                    </div>
                    <div v-if="data.kind === 'sector'" class="modal-body separator">
                        <h5>{{ __('messages.discovery.planets') }}</h5>
                        <p v-if="!data.planets.length" class="mb-0">{{ __('messages.discovery.no_planets') }}</p>
                        <div v-else class="fleet-planets mb-0">
                            <button v-for="planet in data.planets" :key="planet.id" type="button" class="fleet-planet" @click="move(planet)">
                                <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                                <span>
                                    <strong>@{{ planet.name }}</strong>
                                    <small v-if="planet.username">@{{ planet.username }}</small>
                                    <small v-else class="highlight-success">{{ __('messages.free') }}</small>
                                </span>
                            </button>
                        </div>
                    </div>
                    <template v-if="isWorks">
                        <div v-if="data.sieges.length" class="modal-body separator">
                            <div class="fairness-notice mb-0">
                                <img class="art" src="{{ NewsManager::image('megastructure-siege') }}" alt="">
                                <div>
                                    <h5 class="highlight-danger">{{ __('messages.siege.under_attack') }}</h5>
                                    <p v-for="fleet in data.sieges" :key="fleet.id">
                                        <a href="#" @click.prevent="openFleet(fleet.id)">@{{ fleet.username }}</a>
                                        · <i class="far fa-clock"></i> @{{ fleet.remaining | timer }}
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div v-if="data.is_own" class="modal-body separator">
                            <div class="fairness-notice mb-0">
                                <img class="art" src="{{ NewsManager::image('megastructure-guard') }}" alt="">
                                <div>
                                    <h5>{{ __('messages.siege.guards') }}</h5>
                                    <p v-if="!data.guards.length" class="highlight-warning">{{ __('messages.siege.no_guards') }}</p>
                                    <p v-for="fleet in data.guards" :key="fleet.id" :class="{'highlight-success': fleet.is_own}">
                                        <strong>@{{ fleet.username }}</strong>:
                                        <span v-for="(unit, index) in fleet.units" :key="unit.id"><template v-if="index">, </template>@{{ unit.quantity | number }} @{{ unit.name }}</span>
                                        <small v-if="!fleet.is_joined"><i class="far fa-clock"></i> @{{ fleet.remaining | timer }}</small>
                                    </p>
                                    <button v-if="ownGuards.length" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" @click="recall()">{{ __('messages.siege.recall') }}</button>
                                </div>
                            </div>
                        </div>
                        <div v-if="data.reason" class="modal-body separator">
                            <div class="fairness-notice mb-0">
                                <img class="art" src="{{ NewsManager::image('megastructure-shield') }}" alt="">
                                @foreach (['protected', 'newcomer_own', 'newcomer', 'weaker', 'vacation', 'truce'] as $reason)
                                    <p v-if="data.reason === '{{ $reason }}'">{{ __("messages.siege.reason_{$reason}") }}</p>
                                @endforeach
                            </div>
                        </div>
                    </template>
                    <template v-if="data.kind === 'wreck' || data.action">
                        <div v-if="!isWorks" class="modal-body separator">
                            <h5>{{ __('messages.discovery.contents') }}</h5>
                            <div class="fleet-items">
                                <span v-for="resource in data.resources"
                                      :key="resource.id"
                                      class="item item-sm"
                                      :class="resource | item('resource')"
                                      v-popover="{placement: 'top', trigger: 'hover', content: resource.name}">
                                    @{{ resource.quantity | number }}
                                </span>
                            </div>
                            <p v-for="fleet in data.fleets" :key="fleet.id" class="mt-2 mb-0" :class="fleet.is_own ? 'highlight-success' : 'highlight-warning'">
                                <i class="fas fa-rocket"></i>
                                <template v-if="fleet.is_own">{{ __('messages.discovery.fleet_own') }}</template>
                                <template v-else>{{ __('messages.discovery.fleet_other') }} @{{ fleet.username }}</template>
                                · @{{ Math.max(0, fleet.remaining - (data.remaining - remaining)) | timer }}
                            </p>
                        </div>
                        <div v-if="notice || error" class="modal-body separator">
                            <p v-if="notice" class="highlight-success mb-0" role="status">@{{ notice }}</p>
                            <p v-if="error" class="highlight-danger mb-0" role="alert">@{{ error }}</p>
                        </div>
                        <div class="modal-body">
                            <h5 v-if="data.action === 'guard'">{{ __('messages.siege.guard') }}</h5>
                            <h5 v-else-if="data.action === 'siege'">{{ __('messages.siege.siege') }}</h5>
                            <h5 v-else-if="data.is_asteroid">{{ __('messages.discovery.mine') }}</h5>
                            <h5 v-else>{{ __('messages.discovery.salvage') }}</h5>
                            <p v-if="!data.hangars.length && data.is_asteroid" class="highlight-warning mb-0">{{ __('messages.discovery.no_drill') }}</p>
                            <p v-else-if="!data.hangars.length && isWorks" class="highlight-warning mb-0">{{ __('messages.fleet.no_fleet') }}</p>
                            <p v-else-if="!data.hangars.length" class="highlight-warning mb-0">{{ __('messages.discovery.no_fleet') }}</p>
                            <template v-else>
                                <div class="fleet-planets">
                                    <button v-for="item in data.hangars"
                                            :key="item.id"
                                            type="button"
                                            class="fleet-planet"
                                            :class="{active: item.id === planetId}"
                                            :aria-pressed="item.id === planetId"
                                            @click="selectPlanet(item.id)">
                                        <span class="item item-sm" :class="item.resource_id | item('planet')"></span>
                                        <span>
                                            <strong>@{{ item.name }}</strong>
                                            <small>{{ __('messages.discovery.from') }} @{{ fastest(item) | timer }}</small>
                                        </span>
                                    </button>
                                </div>
                                <form v-if="planet" class="fleet-form" @submit.prevent="send()">
                                    <div v-for="unit in planet.units" :key="unit.id" class="fleet-unit">
                                        <span class="item item-sm" :class="unit | item('unit')"></span>
                                        <label :for="`discovery-unit-${unit.id}`">
                                            @{{ unit.name }}
                                            <small><i class="far fa-clock"></i> @{{ unit.seconds | timer }} <template v-if="!isWorks">· {{ __('messages.fleet.capacity') }} @{{ unit.capacity | number }}</template></small>
                                        </label>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <button v-if="isWorks" type="button" class="btn btn-primary" title="{{ __('messages.fleet.all') }}" @click="$set(quantity, unit.id, unit.quantity)">
                                                    <i class="fas fa-clipboard-check"></i>
                                                </button>
                                                <button v-else type="button" class="btn btn-primary" title="{{ __('messages.discovery.needed') }}" @click="setNeeded(unit)">
                                                    <i class="fas fa-clipboard-check"></i>
                                                </button>
                                            </div>
                                            <input :id="`discovery-unit-${unit.id}`"
                                                   v-model.number="quantity[unit.id]"
                                                   class="form-control"
                                                   type="number"
                                                   min="0"
                                                   :max="unit.quantity"
                                                   :placeholder="unit.quantity | bracket">
                                        </div>
                                    </div>
                                    <p v-if="isLate" class="highlight-danger">{{ __('messages.discovery.too_late') }}</p>
                                    <p v-else-if="selectedUnits.length" class="fleet-summary">
                                        <i class="far fa-clock"></i> {{ __('messages.fleet.meets_in') }} <strong>@{{ seconds | timer }}</strong>
                                        <template v-if="isWorks">· {{ __('messages.siege.strength') }} <strong>@{{ strength | number }}</strong></template>
                                        <template v-else>· {{ __('messages.fleet.capacity') }} <strong>@{{ capacity | number }} / @{{ data.total | number }}</strong></template>
                                    </p>
                                    <button class="btn btn-block btn-success" type="submit" :disabled="!canSend">
                                        <template v-if="data.action === 'guard'">{{ __('messages.siege.guard_button') }}</template>
                                        <template v-else-if="data.action === 'siege'">{{ __('messages.siege.siege_button') }}</template>
                                        <template v-else-if="data.is_asteroid">{{ __('messages.discovery.mine_button') }}</template>
                                        <template v-else>{{ __('messages.discovery.salvage_button') }}</template>
                                    </button>
                                </form>
                            </template>
                        </div>
                    </template>
                </template>
            </div>
        </div>
    </div>
</discovery>
