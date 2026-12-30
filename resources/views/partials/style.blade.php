@php
    use App\Game\DecorManager;
    use App\Game\FocusManager;
    use App\Game\NewsManager;

    $tabs = array_keys(array_filter(['focus' => FocusManager::isEnabled(), 'decor' => DecorManager::isEnabled()]));

    $translations = [
        'failed' => __('messages.focus.failed'),
        'focus' => __('messages.focus.confirm', ['name' => '__name__', 'count' => '__count__', 'days' => config('game.focus.days')]),
        'decor' => __('messages.decor.confirm', ['name' => '__name__', 'price' => '__price__']),
        'energy' => __('messages.decor.energy'),
        'solarion' => __('messages.solarion.name'),
        'choose' => __('messages.focus.choose'),
        'buy' => __('messages.decor.buy'),
        'cancel' => __('messages.cancel'),
    ];
@endphp
<planet-style url="{{ str_replace('/style', '', route('api_planet_style', '__planet__')) }}"
              :tabs='@json($tabs)'
              :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="planet-style modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.decor.title') }}<template v-if="state">: @{{ state.planet.name }}</template></h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div v-if="tab === 'focus'" class="art-banner" style="background-image: url('{{ NewsManager::image('banner-planet') }}')">
                    <p>{{ __('messages.decor.banner') }}</p>
                </div>
                <div v-if="isFailed && !state" class="modal-body"><p class="highlight-danger mb-0" role="alert">{{ __('messages.focus.failed') }}</p></div>
                <template v-if="state">
                    @if (count($tabs) > 1)
                        <div class="modal-body skins-head">
                            <ul class="nav nav-tabs nav-fill">
                                @foreach (['focus' => 'fa-bullseye', 'decor' => 'fa-flag'] as $tab => $icon)
                                    <li class="nav-item">
                                        <a class="nav-link" :class="{active: tab === '{{ $tab }}'}" href="#" @click.prevent="tab = '{{ $tab }}'"><i class="fas {{ $icon }}"></i> {{ __("messages.{$tab}.tab") }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div v-if="tab === 'focus' && state.focus" class="modal-body separator">
                        <p>{{ __('messages.focus.help') }}</p>
                        <div class="focus-list">
                            <article v-for="type in state.focus.types" :key="type.type" :class="[`is-${type.type}`, {active: type.type === state.focus.type}]">
                                <img :src="type.image" alt="" loading="lazy">
                                <div>
                                    <h5><i class="fas" :class="type.icon"></i> @{{ type.name }}</h5>
                                    <ul>
                                        <li v-for="effect in type.effects">@{{ effect }}</li>
                                    </ul>
                                    <p v-if="type.type === state.focus.type" class="highlight-success mb-0"><i class="fas fa-check"></i> {{ __('messages.focus.active') }}</p>
                                    <button v-else type="button" class="btn btn-sm btn-success" :disabled="isSubmitted || waiting > 0 || state.focus.energy < state.focus.cost" @click="chooseFocus(type)">
                                        {{ __('messages.focus.choose') }}: @{{ state.focus.cost | number(0) }} <i class="fas fa-bolt"></i>
                                    </button>
                                </div>
                            </article>
                        </div>
                        <p v-if="waiting" class="highlight-warning mt-3 mb-0"><i class="fas fa-clock"></i> {{ __('messages.focus.wait') }}: @{{ waiting | timer }}</p>
                        <p v-else-if="state.focus.energy < state.focus.cost" class="highlight-warning mt-3 mb-0">{{ __('messages.focus.poor') }}</p>
                        <p class="mt-2 mb-0"><small>{{ __('messages.focus.price') }}</small></p>
                    </div>
                    <template v-if="tab === 'decor' && state.decor">
                        <div class="modal-body separator">
                            <postcard class="is-large" :resource="state.planet.resource_id" :decor="preview"></postcard>
                            <div class="decor-action">
                                <strong v-if="shown">@{{ shown.name }}</strong>
                                <strong v-else>{{ __('messages.decor.none') }}</strong>
                                <span v-if="shown && shown.is_active" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.decor.placed') }}</span>
                                <button v-else-if="shown && shown.is_owned" type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="place()">{{ __('messages.decor.place') }}</button>
                                <button v-else-if="!shown && active" type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="place()">{{ __('messages.decor.remove') }}</button>
                                <template v-else-if="shown">
                                    <button v-if="canPay" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" @click="buy(shown)">
                                        {{ __('messages.decor.buy') }}: @{{ shown.price | number(0) }} <i v-if="shown.currency === 'energy'" class="fas fa-bolt"></i><template v-else>{{ __('messages.solarion.name') }}</template>
                                    </button>
                                    <button v-else-if="shown.currency === 'solarion'" type="button" class="btn btn-sm btn-warning" @click="openShop()"><i class="fas fa-store"></i> {{ __('messages.skin.get') }}</button>
                                    <span v-else class="highlight-warning">{{ __('messages.focus.poor') }}</span>
                                </template>
                            </div>
                        </div>
                        <div class="modal-body separator">
                            <div class="decor-slots" role="group">
                                @foreach (['monument' => 'fa-monument', 'light' => 'fa-lightbulb', 'flag' => 'fa-flag'] as $slot => $icon)
                                    <button type="button" class="btn btn-sm" :class="slot === '{{ $slot }}' ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="`${slot === '{{ $slot }}'}`" @click="selectSlot('{{ $slot }}')">
                                        <i class="fas {{ $icon }}"></i> {{ __("messages.decor.slots.{$slot}") }}
                                    </button>
                                @endforeach
                            </div>
                            <div class="skins-list decor-list">
                                <button v-if="slot !== 'monument'" type="button" :class="{active: !shown}" :aria-pressed="`${!shown}`" @click="select(null)">
                                    <span class="skins-thumb"><i class="fas fa-ban fa-2x"></i></span>
                                    <strong>{{ __('messages.decor.none') }}</strong>
                                </button>
                                <button v-for="item in items" :key="`${slot}-${item.type}`" type="button" :class="{active: shown && shown.type === item.type}" :aria-pressed="`${!!shown && shown.type === item.type}`" @click="select(item.type)">
                                    <postcard class="is-thumb" :class="`is-${slot}`" :resource="state.planet.resource_id" :decor="{[slot]: item.type}"></postcard>
                                    <strong>@{{ item.name }}</strong>
                                    <small v-if="item.is_epic" class="decor-epic"><i class="fas fa-gem"></i> {{ __('messages.decor.epic') }}</small>
                                    <small v-if="item.is_active" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.focus.active') }}</small>
                                    <small v-else-if="item.is_owned">{{ __('messages.decor.owned') }}</small>
                                    <small v-else class="highlight-warning"><template v-if="item.currency === 'energy'">@{{ item.price | compact }} <i class="fas fa-bolt"></i></template><template v-else>@{{ item.price }} {{ __('messages.solarion.name') }}</template></small>
                                </button>
                            </div>
                            <p class="mt-3 mb-0"><small>{{ __('messages.decor.help') }} @if (App\Support\Universe::isSeason()) {{ __('messages.decor.main') }} @endif</small></p>
                        </div>
                    </template>
                    <div v-if="error" class="modal-body separator"><p class="highlight-danger mb-0" role="alert">@{{ error }}</p></div>
                </template>
            </div>
        </div>
    </div>
</planet-style>
