@php
    use App\Game\NewsManager;
    use App\Models\Movement;

    $translations = Illuminate\Support\Arr::only(__('messages.fleet'), ['sent', 'failed', 'hired']);
@endphp
<fleet url="{{ route('api_fleet_show', '__fleet__') }}"
       store-url="{{ route('api_fleet_store', '__fleet__') }}"
       contract-url="{{ route('api_contract_store') }}"
       :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="fleet-modal modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <template v-if="!data || isGone">{{ __('messages.fleet.singular') }}</template>
                        <template v-else-if="data.status !== 'own'">{{ __('messages.fleet.title') }} @{{ data.user.username }}</template>
                        <template v-else>{{ __('messages.fleet.title_own') }}</template>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div v-if="isGone" class="modal-body">
                    <div class="fairness-notice mb-0">
                        <img class="art" src="{{ NewsManager::image('fleet-late') }}" alt="">
                        <p role="status">{{ __('messages.fleet.gone') }}</p>
                    </div>
                </div>
                <template v-else-if="data">
                    <div v-if="data.status === 'hostile'" class="art-banner" style="background-image: url('{{ NewsManager::image('banner-intercept') }}')">
                        <p>{{ __('messages.fleet.banner_hostile') }}</p>
                    </div>
                    <div v-else class="art-banner" style="background-image: url('{{ NewsManager::image('banner-convoy') }}')">
                        <p>{{ __('messages.fleet.banner') }}</p>
                    </div>
                    <div class="modal-body separator">
                        <div class="row">
                            <div class="col-md-4 text-center">
                                <div class="fleet-portrait" :class="data.status">
                                    <span class="fleet-ship" :class="[$options.filters.item(data.unit_id, 'unit'), data.skin && `skin-${data.skin}`]"></span>
                                </div>
                                @foreach (['own', 'ally', 'neutral', 'hostile'] as $status)
                                    <span v-if="data.status === '{{ $status }}'" class="fleet-badge {{ $status }}">{{ __("messages.fleet.status_{$status}") }}</span>
                                @endforeach
                            </div>
                            <div class="col-md-8">
                                <div class="fleet-arrival">
                                    <strong><i class="far fa-clock"></i> @{{ remaining | timer }}</strong>
                                    <small>{{ __('messages.fleet.arrives_at') }} @{{ arrivesAt }}</small>
                                </div>
                                <dl class="fleet-facts">
                                    <dt>{{ __('messages.fleet.order') }}</dt>
                                    <dd>
                                        @foreach (__('messages.movement.types') as $type => $name)
                                            <template v-if="data.type === {{ $type }}">{{ $name }}</template>
                                        @endforeach
                                    </dd>
                                    <dt>{{ __('messages.owner') }}</dt>
                                    <dd>
                                        <a href="#" @click.prevent="openUser(data.user.username)"><template v-if="data.user.alliance">[@{{ data.user.alliance }}] </template>@{{ data.user.username }}</a>
                                    </dd>
                                    <template v-if="data.target">
                                        <dt>{{ __('messages.fleet.target') }}</dt>
                                        <dd><a href="#" @click.prevent="openFleet(data.target.id)">{{ __('messages.fleet.title') }} @{{ data.target.username }}</a></dd>
                                    </template>
                                    <template v-else-if="data.guarded">
                                        <dt>{{ __('messages.fleet.route') }}</dt>
                                        <dd>
                                            @{{ data.start.name }}
                                            <i class="fas fa-arrow-right"></i>
                                            @{{ data.guarded.name }}
                                            <small v-if="data.guarded.username">(@{{ data.guarded.username }})</small>
                                            <small>{{ __('messages.station.fleet_text') }}</small>
                                        </dd>
                                    </template>
                                    <template v-else-if="data.structure">
                                        <dt>{{ __('messages.fleet.route') }}</dt>
                                        <dd>
                                            @{{ data.start.name }}
                                            <i class="fas fa-arrow-right"></i>
                                            @{{ data.structure }}
                                        </dd>
                                    </template>
                                    <template v-else-if="data.is_salvage">
                                        <dt>{{ __('messages.fleet.route') }}</dt>
                                        <dd>
                                            @{{ data.start.name }}
                                            <i class="fas fa-arrow-right"></i>
                                            {{ __('messages.discovery.wreck') }}
                                        </dd>
                                    </template>
                                    <template v-else>
                                        <dt>{{ __('messages.fleet.route') }}</dt>
                                        <dd>
                                            @{{ data.start.name }}
                                            <i class="fas fa-arrow-right"></i>
                                            @{{ data.end.name }}
                                            <small v-if="data.end.username">(@{{ data.end.username }})</small>
                                            <small v-if="data.has_passage" class="highlight-success">{{ __('messages.discovery.through') }}</small>
                                        </dd>
                                    </template>
                                    <dt>{{ __('messages.fleet.ships') }}</dt>
                                    <dd>
                                        <template v-if="data.status !== 'own' && data.status !== 'ally'">{{ __('messages.fleet.about') }}</template>
                                        @{{ data.quantity | number(0) }}
                                        <small v-if="data.is_convoy && data.has_escort">· {{ __('messages.fleet.has_escort') }}</small>
                                        <small v-else-if="data.is_convoy">· {{ __('messages.fleet.no_escort') }}</small>
                                        <small v-if="data.partner_count" class="highlight-warning">· +@{{ data.partner_count }} {{ __('messages.fleet.partner_count') }}</small>
                                    </dd>
                                </dl>
                                <div class="fleet-items">
                                    <span v-for="unit in data.units"
                                          :key="`unit-${unit.id}`"
                                          class="item item-sm"
                                          :class="unit | item('unit')"
                                          v-popover="{placement: 'top', trigger: 'hover', content: unit.name}">
                                        <template v-if="unit.quantity !== null">@{{ unit.quantity | number }}</template>
                                        <template v-else>?</template>
                                    </span>
                                    <span v-for="resource in data.resources"
                                          :key="`resource-${resource.id}`"
                                          class="item item-sm"
                                          :class="resource | item('resource')"
                                          v-popover="{placement: 'top', trigger: 'hover', content: resource.name}">
                                        <template v-if="resource.quantity !== null">@{{ resource.quantity | number }}</template>
                                        <template v-else>?</template>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    @foreach (['partners' => 'partners', 'interceptors' => 'group', 'escorts' => 'escorts'] as $key => $title)
                        <div v-if="data.{{ $key }}.length" class="modal-body separator">
                            <div class="fairness-notice mb-0">
                                <img class="art" src="{{ NewsManager::image(['escorts' => 'fleet-escort', 'partners' => 'fleet-join'][$key] ?? 'fleet-group') }}" alt="">
                                <div class="fleet-group">
                                    <h6>{{ __("messages.fleet.{$title}") }}</h6>
                                    @if ($key === 'partners')
                                        <p>{{ __('messages.fleet.partners_help') }}</p>
                                    @endif
                                    @if ($key === 'interceptors')
                                        <p>{{ __('messages.fleet.group_help') }}</p>
                                    @endif
                                    <p v-for="fleet in data.{{ $key }}" :key="fleet.id">
                                        <strong>@{{ fleet.username }}</strong>:
                                        <span v-for="(unit, index) in fleet.units" :key="unit.id"><template v-if="index">, </template>@{{ unit.quantity | number }} @{{ unit.name }}</span>
                                        <span v-if="fleet.is_joined" class="highlight-success">{{ __('messages.fleet.joined') }}</span>
                                        <span v-else class="fleet-time"><i class="far fa-clock"></i> @{{ fleetSeconds(fleet) | timer }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                    <div v-if="notice || error" class="modal-body separator">
                        <p v-if="notice" class="highlight-success mb-0" role="status">@{{ notice }}</p>
                        <p v-if="error" class="highlight-danger mb-0" role="alert">@{{ error }}</p>
                    </div>
                    <div v-if="data.reason && !data.contract" class="modal-body separator">
                        @foreach (['disabled', 'foreign', 'no_cargo', 'newcomer', 'weaker', 'vacation', 'truce', 'friend', 'enemy'] as $reason)
                            <p v-if="data.reason === '{{ $reason }}'" class="mb-0">{{ __("messages.fleet.reason_{$reason}") }}</p>
                        @endforeach
                    </div>
                    <div v-if="data.contract && data.status !== 'own'" class="modal-body separator">
                        <div class="fairness-notice mb-0">
                            <img class="art" src="{{ NewsManager::image('contract-escort') }}" alt="">
                            <div>
                                <h5>{{ __('messages.fleet.contract') }}</h5>
                                <p>
                                    <span class="highlight-warning"><i class="fas fa-bolt"></i> @{{ format(data.contract.reward) }}</span>
                                    · {{ __('messages.fleet.hire_ships') }}: @{{ format(data.contract.quantity) }}
                                </p>
                                <p>{{ __('messages.fleet.contract_help') }}</p>
                                <button v-if="data.action !== 'escort'" type="button" class="btn btn-sm" :class="isMercenary ? 'btn-primary' : 'btn-success'" @click="isMercenary = !isMercenary">
                                    <template v-if="isMercenary">{{ __('messages.fleet.contract_back') }}</template>
                                    <template v-else>{{ __('messages.fleet.contract_button') }}</template>
                                </button>
                            </div>
                        </div>
                    </div>
                    <form v-if="data.can_hire" class="modal-body separator" @submit.prevent="hire()">
                        <div class="fairness-notice">
                            <img class="art" src="{{ NewsManager::image('contract-escort') }}" alt="">
                            <div>
                                <h5>{{ __('messages.fleet.hire') }}</h5>
                                <p>{{ __('messages.fleet.hire_help') }}</p>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-6">
                                <label for="fleet-hire-ships">{{ __('messages.fleet.hire_ships') }}</label>
                                <input id="fleet-hire-ships" v-model.number="hireForm.quantity" class="form-control" type="number" min="1" max="1000000" required>
                            </div>
                            <div class="form-group col-6">
                                <label for="fleet-hire-reward">{{ __('messages.contract.reward') }}</label>
                                <input id="fleet-hire-reward" v-model.number="hireForm.reward" class="form-control" type="number"
                                       min="{{ config('game.contract.escort_min') }}" max="{{ config('game.contract.escort_max') }}" required>
                            </div>
                        </div>
                        <button class="btn btn-block btn-success" type="submit" :disabled="isSubmitted">{{ __('messages.fleet.hire_button') }}</button>
                    </form>
                    <div v-if="action" class="modal-body separator">
                        @foreach (['join' => 'fleet-join', 'defend' => 'fleet-group', 'raid' => 'fleet-raid', 'escort' => 'fleet-escort'] as $action => $image)
                            <div v-if="action === '{{ $action }}' && canReach" class="fairness-notice">
                                <img class="art" src="{{ NewsManager::image($image) }}" alt="">
                                <div>
                                    <h5>{{ __("messages.fleet.{$action}") }}</h5>
                                    <p>{{ __("messages.fleet.{$action}_help", ['share' => config('game.convoy.loot_share')]) }}</p>
                                </div>
                            </div>
                        @endforeach
                        <p v-if="data.ends_protection && canReach" class="highlight-warning">{{ __('messages.fairness.ends_protection') }}</p>
                        <p v-if="!data.planets.length" class="highlight-warning mb-0">{{ __('messages.fleet.no_fleet') }}</p>
                        <div v-else-if="!canReach" class="fairness-notice mb-0 fleet-too-late">
                            <img class="art" src="{{ NewsManager::image('fleet-late') }}" alt="">
                            <div>
                                @foreach (['join', 'defend', 'raid', 'escort'] as $action)
                                    <h5 v-if="action === '{{ $action }}'" class="highlight-danger">{{ __("messages.fleet.late_{$action}") }}</h5>
                                @endforeach
                                <p>{{ __('messages.fleet.late_help') }}</p>
                            </div>
                        </div>
                        <template v-else>
                            <h6 class="mt-3">{{ __('messages.fleet.from') }}</h6>
                            <div class="fleet-planets">
                                <button v-for="item in data.planets"
                                        :key="item.id"
                                        type="button"
                                        class="fleet-planet"
                                        :class="{active: item.id === planetId, late: planetSeconds(item) === null}"
                                        :aria-pressed="item.id === planetId"
                                        @click="selectPlanet(item.id)">
                                    <span class="item item-sm" :class="item.resource_id | item('planet')"></span>
                                    <span>
                                        <strong>@{{ item.name }}</strong>
                                        <small v-if="planetSeconds(item) === null">{{ __('messages.fleet.late_short') }}</small>
                                        <small v-else><template v-if="action === 'join'">{{ __('messages.fleet.arrives_in') }}</template><template v-else>{{ __('messages.fleet.meets_in') }}</template> @{{ planetSeconds(item) | timer }}</small>
                                    </span>
                                </button>
                            </div>
                            <form v-if="planet" class="fleet-form" @submit.prevent="send()">
                                <div v-for="unit in planet.units" :key="unit.id" class="fleet-unit">
                                    <span class="item item-sm" :class="unit | item('unit')"></span>
                                    <label :for="`fleet-unit-${unit.id}`">
                                        @{{ unit.name }}
                                        <small v-if="unit.seconds === null" class="highlight-danger">{{ __('messages.fleet.late_short') }}</small>
                                        <small v-else><i class="far fa-clock"></i> @{{ unitSeconds(unit) | timer }}</small>
                                    </label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <button type="button" class="btn btn-primary" :disabled="unit.seconds === null" title="{{ __('messages.fleet.all') }}" @click="setTotal(unit)">
                                                <i class="fas fa-clipboard-check"></i>
                                            </button>
                                        </div>
                                        <input :id="`fleet-unit-${unit.id}`"
                                               v-model.number="quantity[unit.id]"
                                               class="form-control"
                                               type="number"
                                               min="0"
                                               :max="unit.quantity"
                                               :placeholder="unit.quantity | bracket"
                                               :disabled="unit.seconds === null">
                                    </div>
                                </div>
                                @includeWhen(config('game.commander.is_enabled'), 'partials.commander-picker', ['model' => 'commanderId'])
                                <p v-if="hasQuantity && ownSeconds !== null" class="fleet-summary">
                                    <i class="far fa-clock"></i> {{ __('messages.fleet.meets_in') }} <strong>@{{ groupSeconds | timer }}</strong>
                                    <template v-if="action !== 'escort'">· {{ __('messages.fleet.attack') }} <strong>@{{ attack | number }}</strong></template>
                                    <template v-if="action === 'raid' || action === 'join'">· {{ __('messages.fleet.capacity') }} <strong>@{{ capacity | number }}</strong></template>
                                    <br v-if="action !== 'join' && groupSeconds > ownSeconds">
                                    <small v-if="action === 'join' && ownSeconds > remaining" class="highlight-warning"><br>{{ __('messages.fleet.join_wait') }} @{{ ownSeconds - remaining | timer }}.</small>
                                    <small v-else-if="action !== 'join' && groupSeconds > ownSeconds">{{ __('messages.fleet.waits') }}</small>
                                </p>
                                @foreach (['join' => 'danger', 'defend' => 'success', 'raid' => 'danger', 'escort' => 'success'] as $action => $color)
                                    <button v-if="action === '{{ $action }}'" class="btn btn-block btn-{{ $color }}" type="submit" :disabled="!canSend">{{ __("messages.fleet.{$action}_button") }}</button>
                                @endforeach
                            </form>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</fleet>
