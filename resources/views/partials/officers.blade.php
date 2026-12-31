@php
    use App\Game\NewsManager;
    use App\Game\OfficerManager;

    $translations = [
        'failed' => __('messages.officer.failed'),
        'confirm' => __('messages.officer.confirm', ['count' => '__count__']),
        'yes' => __('messages.officer.hire'),
        'cancel' => __('messages.cancel'),
        'have' => __('messages.officer.set.have', ['count' => '__count__']),
        'about' => __('messages.officer.set.about', ['count' => '__count__']),
        'buying' => __('messages.officer.set.buying', ['count' => '__count__']),
        'selling' => __('messages.officer.set.selling', ['count' => '__count__']),
    ];
@endphp
<officers url="{{ route('api_officer') }}"
          :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="officers modal fade" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.officer.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-officers') }}')">
                    <p>{{ __('messages.officer.banner') }}</p>
                </div>
                <div v-if="isFailed && !state" class="modal-body"><p class="highlight-danger mb-0" role="alert">{{ __('messages.officer.failed') }}</p></div>
                <template v-if="state">
                    <div class="modal-body officer-tiles" role="tablist" aria-label="{{ __('messages.officer.choose') }}">
                        @foreach (OfficerManager::TYPES as $type => $values)
                            <button type="button" role="tab" :aria-selected="selected === '{{ $type }}' ? 'true' : 'false'"
                                    :class="{'is-selected': selected === '{{ $type }}', 'is-active': isActive('{{ $type }}')}" @click="choose('{{ $type }}')">
                                <img src="{{ NewsManager::image($values['image']) }}" alt="">
                                <i v-if="isActive('{{ $type }}')" class="fas fa-check"></i>
                                <span>{{ __("messages.officer.types.{$type}.name") }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="modal-body separator officer-list">
                        <p v-if="error" class="highlight-danger mb-0 officer-error" role="alert">@{{ error }}</p>
                        <article v-if="officer" :key="officer.type" :class="[`is-${officer.type}`, {'is-active': officer.is_active}]">
                            <img :src="officer.image" alt="">
                            <div>
                                @foreach (OfficerManager::TYPES as $type => $values)
                                    <template v-if="officer.type === '{{ $type }}'">
                                        <h5><i class="fas {{ $values['icon'] }}"></i> {{ __("messages.officer.types.{$type}.name") }}</h5>
                                        <p>{{ __("messages.officer.types.{$type}.text") }}</p>
                                        <p v-if="officer.is_active" class="officer-total">{{ __("messages.officer.types.{$type}.total") }} <strong>@{{ officer.total | number(0) }}</strong></p>
                                    </template>
                                @endforeach
                                <p v-if="officer.is_active" class="highlight-success officer-until"><i class="fas fa-check"></i> {{ __('messages.officer.works') }} @{{ officer.expires_at | fromNow }}</p>
                                <button v-if="officer.can_try" type="button" class="btn btn-warning officer-try" :disabled="isSubmitted" @click="hireFree(officer)"><i class="fas fa-gift"></i> {{ __('messages.officer.try') }}</button>
                                <p class="officer-label">
                                    <template v-if="officer.is_active">{{ __('messages.officer.extend') }}</template>
                                    <template v-else>{{ __('messages.officer.how_long') }}</template>
                                </p>
                                <div class="officer-offers">
                                    <button v-for="offer in state.offers" :key="offer.days" type="button" class="btn btn-sm" :class="state.solarion >= offer.price ? 'btn-primary' : 'btn-secondary'" :disabled="isSubmitted" @click="hire(officer, offer)">
                                        @foreach (array_keys(OfficerManager::PRICES) as $days)
                                            <span v-if="offer.days === {{ $days }}">{{ __("messages.officer.days.{$days}") }}</span>
                                        @endforeach
                                        <strong><i class="far fa-sun"></i> @{{ offer.price }}</strong>
                                    </button>
                                </div>
                            </div>
                        </article>
                        <section v-if="officer && officer.is_active" class="officer-settings">
                            <h5>{{ __('messages.officer.set.title') }}</h5>
                            <template v-if="isSharing">
                                <label :for="`officer-${officer.type}`">{{ __('messages.officer.share') }} <strong>@{{ percent(officer) }} %</strong></label>
                                <input :id="`officer-${officer.type}`" class="custom-range" type="range" min="0" max="100" step="5" :value="percent(officer)" :disabled="isSubmitted" @input="slide(officer, $event)" @change="update(officer, $event)">
                            </template>
                            <template v-if="officer.type === 'build' || officer.type === 'research'">
                                <p>{{ __('messages.officer.set.order') }}</p>
                                <p v-if="!officer.options.length" class="highlight-success">{{ __('messages.officer.set.done') }}</p>
                                <ol class="officer-order">
                                    <li v-for="(option, i) in officer.options" :key="option.key" :class="{'is-off': !option.is_on}">
                                        <div class="custom-control custom-checkbox">
                                            <input :id="`officer-option-${option.key}`" type="checkbox" class="custom-control-input" :checked="option.is_on" @change="toggle(option)">
                                            <label class="custom-control-label" :for="`officer-option-${option.key}`">@{{ option.name }}</label>
                                        </div>
                                        <button type="button" :disabled="!i" title="{{ __('messages.officer.set.first') }}" aria-label="{{ __('messages.officer.set.first') }}" @click="move(i, 0)"><i class="fas fa-angle-double-up"></i></button>
                                        <button type="button" :disabled="!i" title="{{ __('messages.officer.set.up') }}" aria-label="{{ __('messages.officer.set.up') }}" @click="move(i, i - 1)"><i class="fas fa-angle-up"></i></button>
                                        <button type="button" :disabled="i === officer.options.length - 1" title="{{ __('messages.officer.set.down') }}" aria-label="{{ __('messages.officer.set.down') }}" @click="move(i, i + 1)"><i class="fas fa-angle-down"></i></button>
                                    </li>
                                </ol>
                            </template>
                            <template v-if="officer.type === 'yard'">
                                <p>{{ __('messages.officer.set.targets') }}</p>
                                <div class="officer-targets">
                                    <label v-for="unit in officer.options" :key="unit.key">
                                        <span class="item item-sm" :class="Number(unit.key) | item('unit')"></span>
                                        <span>@{{ unit.name }}<small>@{{ text('have', unit.count) }}</small></span>
                                        <input type="number" inputmode="numeric" min="0" class="form-control form-control-sm" :value="officer.settings.targets[unit.key] || 0" @change="target(unit, $event)">
                                    </label>
                                </div>
                            </template>
                            @foreach ([
                                'guard' => ['rescue' => __('messages.officer.set.rescue'), 'shield' => __('messages.officer.set.shield', ['count' => config('game.shield.solarion_count')])],
                                'mission' => ['missions' => __('messages.officer.set.missions'), 'expeditions' => __('messages.officer.set.expeditions')],
                                'supply' => ['missions' => __('messages.officer.set.supply'), 'relief' => __('messages.officer.set.relief')],
                            ] as $type => $switches)
                                <template v-if="officer.type === '{{ $type }}'">
                                    @foreach ($switches as $key => $label)
                                        <div class="custom-control custom-checkbox officer-switch">
                                            <input id="officer-{{ $type }}-{{ $key }}" type="checkbox" class="custom-control-input" :checked="officer.settings.{{ $key }}" @change="set('{{ $key }}', $event.target.checked)">
                                            <label class="custom-control-label" for="officer-{{ $type }}-{{ $key }}">{{ $label }}</label>
                                        </div>
                                    @endforeach
                                </template>
                            @endforeach
                            <label v-if="officer.type === 'guard' && officer.settings.shield" class="officer-number">
                                {{ __('messages.officer.set.shields') }}
                                <input type="number" inputmode="numeric" min="1" max="10" class="form-control form-control-sm" :value="officer.settings.shields" @change="setNumber('shields', $event)">
                            </label>
                            <template v-if="officer.type === 'market'">
                                <p v-if="!officer.settings.rules.length">{{ __('messages.officer.set.none') }}</p>
                                <ul v-else class="officer-orders">
                                    <li v-for="(rule, i) in officer.settings.rules" :key="rule.item">
                                        <span class="item item-sm" :class="ruleId(rule) | item(ruleKind(rule))"></span>
                                        <span>
                                            <strong><template v-if="rule.side === 'buy'">{{ __('messages.officer.set.buy') }}</template><template v-else>{{ __('messages.officer.set.sell') }}</template>: @{{ ruleName(rule) }}</strong>
                                            <small>@{{ rule.percent }} %, @{{ text(rule.side === 'buy' ? 'buying' : 'selling', rule.quantity) }}</small>
                                        </span>
                                        <button type="button" title="{{ __('messages.officer.set.remove') }}" aria-label="{{ __('messages.officer.set.remove') }}" @click="removeRule(i)"><i class="fas fa-trash"></i></button>
                                    </li>
                                </ul>
                                <form v-if="officer.settings.rules.length < {{ App\Game\OfficerSettings::MAX_RULES }}" class="officer-draft" @submit.prevent="addRule()">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn" :class="draft.side === 'buy' ? 'btn-primary' : 'btn-secondary'" @click="draft.side = 'buy'">{{ __('messages.officer.set.buy') }}</button>
                                        <button type="button" class="btn" :class="draft.side === 'sell' ? 'btn-primary' : 'btn-secondary'" @click="draft.side = 'sell'">{{ __('messages.officer.set.sell') }}</button>
                                    </div>
                                    <select v-model="draft.item" class="form-control form-control-sm" aria-label="{{ __('messages.officer.set.item') }}">
                                        <option value="" disabled>{{ __('messages.officer.set.item') }}</option>
                                        <option v-for="item in freeItems" :key="item.key" :value="item.key">@{{ item.name }}</option>
                                    </select>
                                    <label for="officer-price">{{ __('messages.officer.set.price') }} <strong>@{{ draft.percent }} %</strong></label>
                                    <input id="officer-price" v-model.number="draft.percent" class="custom-range" type="range" :min="state.market.min" :max="state.market.max" step="5">
                                    <small>{{ __('messages.officer.set.usual') }} <template v-if="draftItem">@{{ text('about', draftItem.value * 10 * draft.percent) }}</template></small>
                                    <label class="officer-number">
                                        <template v-if="draft.side === 'buy'">{{ __('messages.officer.set.until') }}</template><template v-else>{{ __('messages.officer.set.rest') }}</template>
                                        <input v-model.number="draft.quantity" type="number" inputmode="numeric" min="0" class="form-control form-control-sm">
                                    </label>
                                    <button type="submit" class="btn btn-sm btn-warning" :disabled="!canAdd"><i class="fas fa-plus"></i> {{ __('messages.officer.set.add') }}</button>
                                </form>
                            </template>
                            <label v-if="officer.settings.keep !== undefined" class="officer-number">
                                {{ __('messages.officer.set.keep') }}
                                <input type="number" inputmode="numeric" min="0" class="form-control form-control-sm" :value="officer.settings.keep" @change="setNumber('keep', $event)">
                            </label>
                        </section>
                        <section v-if="officer" class="officer-settings">
                            <h5>{{ __('messages.officer.rules') }}</h5>
                            @foreach (array_keys(OfficerManager::TYPES) as $type)
                                <ul v-if="officer.type === '{{ $type }}'" class="officer-rules mb-0">
                                    {{-- The guard does not wait for the next round. --}}
                                    @foreach (array_merge(__("messages.officer.types.{$type}.rules"), array_slice(__('messages.officer.rule_list', ['minutes' => config('game.officer.interval')]), $type === OfficerManager::GUARD ? 1 : 0)) as $rule)
                                        <li>{{ $rule }}</li>
                                    @endforeach
                                </ul>
                            @endforeach
                        </section>
                    </div>
                    <div class="modal-body separator officer-solarion">
                        <span><i class="far fa-sun highlight-warning"></i> {{ __('messages.shop.balance') }} <strong>@{{ state.solarion | number(0) }}</strong></span>
                        <button type="button" class="btn btn-sm btn-warning" @click="openShop()"><i class="fas fa-store"></i> {{ __('messages.skin.get') }}</button>
                    </div>
                    <div v-if="isSharing" class="modal-body separator">
                        <h5>{{ __('messages.officer.planets') }}</h5>
                        <div class="officer-planets">
                            <div v-for="planet in state.planets" :key="planet.id">
                                <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                                <div>
                                    <strong>@{{ planet.name }}</strong>
                                    <small v-if="officer.type === 'energy'" :class="planet.energy ? 'highlight-success' : 'is-missing'">
                                        <i class="fas" :class="planet.energy ? 'fa-check' : 'fa-times'"></i> {{ __('messages.officer.types.energy.name') }}<template v-if="!planet.energy">: {{ __('messages.officer.no_producer') }}</template>
                                    </small>
                                    <small v-else :class="planet.cargo && planet.has_freighters ? 'highlight-success' : 'is-missing'">
                                        <i class="fas" :class="planet.cargo && planet.has_freighters ? 'fa-check' : 'fa-times'"></i> {{ __('messages.officer.types.cargo.name') }}<template v-if="!planet.cargo">: {{ __('messages.officer.no_trader') }}</template><template v-else-if="!planet.has_freighters">: {{ __('messages.officer.no_freighter') }}</template>
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</officers>
