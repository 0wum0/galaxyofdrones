@php
    use App\Game\NewsManager;

    $translations = Illuminate\Support\Arr::only(__('messages.contract'), ['failed', 'created', 'delivered', 'withdrawn', 'unknown_user']);
    $types = [
        'delivery' => 'contract-delivery',
        'scout' => 'contract-scout',
        'bounty' => 'contract-bounty',
    ];
@endphp
<contract url="{{ route('api_contract') }}"
          deliver-url="{{ route('api_contract_deliver', '__contract__') }}"
          destroy-url="{{ route('api_contract_destroy', '__contract__') }}"
          user-url="{{ route('api_user_show', '__user__') }}"
          :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="contract modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.contract.singular') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <template v-if="isLoaded">
                    <div class="modal-body">
                        <ul class="nav nav-tabs nav-fill">
                            @foreach (['open', 'create', 'own'] as $tab)
                                <li class="nav-item">
                                    <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="selectTab('{{ $tab }}')">
                                        {{ __("messages.contract.tab_{$tab}") }}
                                        @if ($tab === 'own')
                                            (@{{ data.own_count }})
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-contract') }}')">
                        <p>{{ __('messages.contract.banner') }}</p>
                    </div>
                    <div class="modal-body separator">
                        <p v-if="!data.is_enabled" class="highlight-warning mb-0">{{ __('messages.contract.disabled') }}</p>
                        @foreach (['open', 'create', 'own'] as $tab)
                            <p v-else-if="isSelectedTab('{{ $tab }}')" class="mb-0">{{ __("messages.contract.help_{$tab}") }}</p>
                        @endforeach
                        <p class="highlight-warning mb-0 mt-2"><i class="fas fa-bolt"></i> @{{ format(data.energy) }}</p>
                    </div>
                    <div v-if="notice || error('contract')" class="modal-body separator">
                        <p v-if="notice" class="highlight-success mb-0" role="status">@{{ notice }}</p>
                        <p v-else class="highlight-danger mb-0" role="alert">@{{ error('contract') }}</p>
                    </div>

                    <form v-if="isSelectedTab('create')" class="modal-body separator" method="post" @submit.prevent="create()">
                        <div class="contract-types">
                            @foreach ($types as $type => $image)
                                <button type="button" class="contract-type" :class="{active: form.type === '{{ $type }}'}" @click="selectType('{{ $type }}')">
                                    <img src="{{ NewsManager::image($image) }}" alt="">
                                    <strong>{{ __("messages.contract.types.{$type}") }}</strong>
                                </button>
                            @endforeach
                        </div>
                        @foreach ($types as $type => $image)
                            <p v-if="form.type === '{{ $type }}'">{{ __("messages.contract.help_{$type}") }}</p>
                        @endforeach

                        <template v-if="form.type === 'delivery'">
                            <div class="form-group">
                                <label for="contract-item">{{ __('messages.market.filter') }}</label>
                                <select id="contract-item" class="form-control" v-model="form.key" @change="suggest()" required>
                                    <option v-for="item in data.items" :key="item.key" :value="item.key">@{{ item.name }}</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="contract-quantity">{{ __('messages.market.quantity') }}</label>
                                <input id="contract-quantity" class="form-control" type="number" min="1" step="1" required
                                       v-model.number="form.quantity"
                                       @input="suggest()">
                                <small v-if="error('quantity')" class="highlight-danger" role="alert">@{{ error('quantity') }}</small>
                            </div>
                        </template>
                        <template v-else>
                            <div class="form-group">
                                <label for="contract-username">{{ __('messages.contract.target') }}</label>
                                <div class="input-group">
                                    <input id="contract-username" class="form-control" type="text" required autocomplete="off"
                                           v-model.trim="form.username"
                                           @keydown.enter.prevent="form.type === 'scout' && findPlanets()">
                                    <div v-if="form.type === 'scout'" class="input-group-append">
                                        <button type="button" class="btn btn-primary" @click="findPlanets()">{{ __('messages.contract.find_planets') }}</button>
                                    </div>
                                </div>
                                <small v-if="error('username')" class="highlight-danger" role="alert">@{{ error('username') }}</small>
                            </div>
                            <div v-if="form.type === 'scout' && planets.length" class="form-group">
                                <label for="contract-planet">{{ __('validation.attributes.planet') }}</label>
                                <select id="contract-planet" class="form-control" v-model="form.planet_id" required>
                                    <option v-for="planet in planets" :key="planet.id" :value="planet.id">@{{ planet.name }}</option>
                                </select>
                                <small v-if="error('planet_id')" class="highlight-danger" role="alert">@{{ error('planet_id') }}</small>
                            </div>
                        </template>

                        <div class="form-group">
                            <label for="contract-reward">{{ __('messages.contract.reward') }}</label>
                            <input id="contract-reward" class="form-control" type="number" step="1" required
                                   :min="minReward"
                                   :max="maxReward"
                                   v-model.number="form.reward"
                                   @input="isRewardEdited = true">
                            <small v-if="error('reward')" class="highlight-danger" role="alert">@{{ error('reward') }}</small>
                            <small v-else-if="maxReward">{{ __('messages.market.allowed') }}: @{{ format(minReward) }} – @{{ format(maxReward) }}</small>
                            <small v-else>{{ __('messages.contract.minimum') }}: @{{ format(minReward) }}</small>
                        </div>
                        <button type="submit" class="btn btn-success btn-block"
                                :disabled="isSubmitted || !data.is_enabled || (form.type === 'scout' && !form.planet_id) || (form.type === 'bounty' && !data.is_bounty_enabled)">
                            {{ __('messages.contract.create') }}
                        </button>
                    </form>

                    <template v-else>
                        <div v-if="isSelectedTab('open')" class="modal-body separator">
                            <label for="contract-filter">{{ __('messages.contract.filter') }}</label>
                            <select id="contract-filter" class="form-control" v-model="type">
                                <option value="">{{ __('messages.contract.all') }}</option>
                                <option value="delivery">{{ __('messages.contract.types.delivery') }}</option>
                                <option value="scout">{{ __('messages.contract.types.scout') }}</option>
                                <option value="escort">{{ __('messages.contract.types.escort') }}</option>
                            </select>
                        </div>
                        <div v-if="!contracts.length" class="modal-body separator text-center">
                            <template v-if="isSelectedTab('open')">{{ __('messages.contract.empty') }}</template>
                            <template v-else>{{ __('messages.contract.own_empty') }}</template>
                        </div>
                        <article v-for="item in contracts" :key="item.id" class="modal-body separator tile contract-item">
                            <img v-if="item.type === 'scout'" class="art" src="{{ NewsManager::image('contract-scout') }}" alt="" loading="lazy">
                            <img v-else-if="item.type === 'escort'" class="art" src="{{ NewsManager::image('contract-escort') }}" alt="" loading="lazy">
                            <img v-else class="art" src="{{ NewsManager::image('contract-delivery') }}" alt="" loading="lazy">
                            <div class="contract-text">
                                <h5 v-if="item.type === 'scout'">{{ __('messages.contract.types.scout') }}: @{{ item.planet.name }}</h5>
                                <template v-else-if="item.type === 'escort'">
                                    <h5>{{ __('messages.contract.types.escort') }}</h5>
                                    <div v-if="item.convoy">@{{ item.convoy.start }} <i class="fas fa-arrow-right"></i> @{{ item.convoy.end }}</div>
                                    <div>{{ __('messages.contract.escort_ships') }}: @{{ format(item.quantity) }}</div>
                                </template>
                                <h5 v-else>
                                    <span class="item item-sm" :class="item.item | item(item.item.kind)"></span>
                                    @{{ format(item.remaining) }} @{{ item.item.name }}
                                </h5>
                                <div v-if="item.type === 'scout' && item.planet.username">
                                    {{ __('messages.owner') }}:
                                    <a href="#" @click.prevent="openUser(item.planet.username)">@{{ item.planet.username }}</a>
                                </div>
                                <div v-if="item.delivered">{{ __('messages.contract.already') }}: @{{ format(item.delivered) }} / @{{ format(item.quantity) }}</div>
                                <div class="highlight-warning">
                                    {{ __('messages.contract.reward_label') }}: <i class="fas fa-bolt"></i> @{{ format(item.is_own ? item.reward : item.income) }}
                                </div>
                                <small v-if="!item.is_own"><i class="fas fa-user"></i> @{{ item.username }}</small>
                                <small>{{ __('messages.market.expires') }} @{{ item.expires_at | fromNow }}</small>
                            </div>
                            <button v-if="item.is_own" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" @click="withdraw(item)">
                                {{ __('messages.market.withdraw') }}
                            </button>
                            <button v-else-if="item.type === 'scout'" type="button" class="btn btn-sm btn-success" @click="openPlanet(item)">
                                {{ __('messages.contract.show_planet') }}
                            </button>
                            <button v-else-if="item.type === 'escort'" type="button" class="btn btn-sm btn-success" @click="openConvoy(item)">
                                {{ __('messages.contract.show_convoy') }}
                            </button>
                            <form v-else-if="item.item && available(item)" class="contract-deliver" @submit.prevent="deliver(item)">
                                <input class="form-control form-control-sm" type="number" min="1" step="1" required
                                       aria-label="{{ __('messages.market.quantity') }}"
                                       :max="available(item)"
                                       :value="quantityOf(item)"
                                       @input="$set(quantities, item.id, Number($event.target.value))">
                                <button type="submit" class="btn btn-sm btn-success" :disabled="isSubmitted || !data.is_enabled">
                                    {{ __('messages.contract.deliver') }}
                                </button>
                            </form>
                            <small v-else class="contract-missing">{{ __('messages.contract.missing') }}</small>
                        </article>

                        @include('partials.pager')
                    </template>
                </template>
            </div>
        </div>
    </div>
</contract>
