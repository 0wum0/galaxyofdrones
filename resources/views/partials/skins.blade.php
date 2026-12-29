@php
    use App\Game\NewsManager;

    $translations = [
        'failed' => __('messages.skin.failed'),
        'confirm' => __('messages.skin.confirm', ['name' => '__name__', 'count' => '__count__']),
        'yes' => __('messages.skin.buy'),
        'cancel' => __('messages.cancel'),
    ];
@endphp
<skins url="{{ route('api_skin') }}"
       :translations='@json($translations, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div class="skins modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.skin.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-skins') }}')">
                    <p>{{ __('messages.skin.banner') }}</p>
                </div>
                <div v-if="isFailed && !state" class="modal-body"><p class="highlight-danger mb-0" role="alert">{{ __('messages.skin.failed') }}</p></div>
                <template v-if="state">
                    <div class="modal-body skins-head">
                        <ul class="nav nav-tabs nav-fill">
                            @foreach (['drone' => 'fa-space-shuttle', 'planet' => 'fa-globe-americas', 'card' => 'fa-id-card', 'frame' => 'fa-portrait', 'title' => 'fa-medal'] as $slot => $icon)
                                <li class="nav-item">
                                    <a class="nav-link" :class="{active: slot === '{{ $slot }}'}" href="#" @click.prevent="selectSlot('{{ $slot }}')">
                                        <i class="fas {{ $icon }}"></i> {{ __("messages.skin.slots.{$slot}") }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="modal-body separator skins-preview">
                        <div class="skins-stage" :class="`is-${slot}`" :style="slot === 'card' && shown ? {backgroundImage: `url('${shown.image}')`} : {}">
                            <template v-if="slot === 'drone'">
                                <span v-for="id in [9, 5, 14]" :key="id" class="fleet-ship" :class="[`unit-${id}`, shown && `skin-${shown.type}`]"></span>
                            </template>
                            <span v-else-if="slot === 'planet'" class="skins-planet">
                                <span class="item planet-3"></span>
                                <i v-if="shown" class="planet-skin" :class="`planet-skin-${shown.type}`"></i>
                            </span>
                            <span v-else-if="slot === 'frame'" class="avatar-frame" :class="shown && `frame-${shown.type}`"><img src="{{ NewsManager::image('avatar-pilot') }}" alt=""></span>
                            <span v-else-if="slot === 'title' && shown" class="skin-title"><i class="fas fa-medal"></i> @{{ shown.name }}</span>
                        </div>
                        <div>
                            <h4 v-if="shown">@{{ shown.name }}</h4>
                            <h4 v-else>{{ __('messages.skin.normal') }}</h4>
                            @foreach (['drone', 'planet', 'card', 'frame', 'title'] as $slot)
                                <p v-if="slot === '{{ $slot }}'">{{ __("messages.skin.help.{$slot}") }}</p>
                            @endforeach
                            <p v-if="shown ? shown.is_active : !active" class="highlight-success mb-0"><i class="fas fa-check"></i> {{ __('messages.skin.active') }}</p>
                            <button v-else-if="!shown || shown.is_owned" type="button" class="btn btn-success" :disabled="isSubmitted" @click="wear()">
                                <i class="fas fa-paint-roller"></i> {{ __('messages.skin.wear') }}
                            </button>
                            <p v-else-if="shown.achievement" class="mb-0"><i class="fas fa-medal highlight-warning"></i> {{ __('messages.skin.earn') }}: <strong>@{{ shown.achievement }}</strong></p>
                            <button v-else-if="shown.is_pass" type="button" class="btn btn-warning" @click="openPass()">
                                <i class="fas fa-ticket-alt"></i> {{ __('messages.pass.open') }}
                            </button>
                            <template v-else>
                                <button v-if="state.solarion >= shown.price" type="button" class="btn btn-primary" :disabled="isSubmitted" @click="buy(shown)">
                                    {{ __('messages.skin.buy') }}: @{{ shown.price }} {{ __('messages.solarion.name') }}
                                </button>
                                <button v-else type="button" class="btn btn-warning" @click="openShop()">
                                    <i class="fas fa-store"></i> {{ __('messages.skin.get') }}
                                </button>
                                <small class="d-block mt-1">{{ __('messages.skin.have') }}: @{{ state.solarion | number(0) }} / @{{ shown.price }} {{ __('messages.solarion.name') }}</small>
                            </template>
                            <p v-if="error" class="highlight-danger mt-2 mb-0" role="alert">@{{ error }}</p>
                        </div>
                    </div>
                    <div class="modal-body separator skins-list" :class="`is-${slot}`">
                        <button type="button" :class="{active: !shown}" :aria-pressed="`${!shown}`" @click="select(null)">
                            <span class="skins-thumb">
                                <span v-if="slot === 'drone'" class="fleet-ship unit-5"></span>
                                <span v-else-if="slot === 'planet'" class="skins-planet"><span class="item item-sm planet-3"></span></span>
                                <img v-else-if="slot === 'card'" src="{{ NewsManager::image('banner-fame') }}" alt="" loading="lazy">
                                <span v-else-if="slot === 'frame'" class="avatar-frame"><img src="{{ NewsManager::image('avatar-pilot') }}" alt=""></span>
                                <span v-else>–</span>
                            </span>
                            <strong>{{ __('messages.skin.normal') }}</strong>
                            <small v-if="!active" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.skin.active') }}</small>
                        </button>
                        <button v-for="skin in skins" :key="`${slot}-${skin.type}`" type="button" :class="{active: shown && shown.type === skin.type}" :aria-pressed="`${!!shown && shown.type === skin.type}`" @click="select(skin.type)">
                            <span class="skins-thumb">@include('partials.skin-preview', ['skin' => 'skin'])</span>
                            <strong>@{{ skin.name }}</strong>
                            <small v-if="skin.is_active" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.skin.active') }}</small>
                            <small v-else-if="skin.is_owned">{{ __('messages.skin.owned') }}</small>
                            <small v-else-if="skin.achievement"><i class="fas fa-medal highlight-warning"></i> @{{ skin.achievement }}</small>
                            <small v-else-if="skin.is_pass" class="highlight-warning"><i class="fas fa-ticket-alt"></i> {{ __('messages.pass.title') }}</small>
                            <small v-else class="highlight-warning">@{{ skin.price }} {{ __('messages.solarion.name') }}</small>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>
</skins>
