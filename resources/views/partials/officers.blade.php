@php
    use App\Game\NewsManager;
    use App\Game\OfficerManager;

    $translations = [
        'failed' => __('messages.officer.failed'),
        'confirm' => __('messages.officer.confirm', ['count' => '__count__']),
        'yes' => __('messages.officer.hire'),
        'cancel' => __('messages.cancel'),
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
                    <div class="modal-body officer-list">
                        <p v-if="error" class="highlight-danger mb-0 officer-error" role="alert">@{{ error }}</p>
                        <article v-for="officer in state.officers" :key="officer.type" :class="[`is-${officer.type}`, {'is-active': officer.is_active}]">
                            <img :src="officer.image" alt="">
                            <div>
                                @foreach (OfficerManager::TYPES as $type => $values)
                                    <template v-if="officer.type === '{{ $type }}'">
                                        <h5><i class="fas {{ $values['icon'] }}"></i> {{ __("messages.officer.types.{$type}.name") }}</h5>
                                        <p>{{ __("messages.officer.types.{$type}.text") }}</p>
                                    </template>
                                @endforeach
                                <template v-if="officer.is_active">
                                    <p class="highlight-success officer-until"><i class="fas fa-check"></i> {{ __('messages.officer.works') }} @{{ officer.expires_at | fromNow }}</p>
                                    <label :for="`officer-${officer.type}`">{{ __('messages.officer.share') }} <strong>@{{ percent(officer) }} %</strong></label>
                                    <input :id="`officer-${officer.type}`" class="custom-range" type="range" min="0" max="100" step="5" :value="percent(officer)" :disabled="isSubmitted" @input="slide(officer, $event)" @change="update(officer, $event)">
                                    <p class="officer-total">
                                        @foreach (array_keys(OfficerManager::TYPES) as $type)
                                            <span v-if="officer.type === '{{ $type }}'">{{ __("messages.officer.types.{$type}.total") }}</span>
                                        @endforeach
                                        <strong>@{{ officer.total | number(0) }}</strong>
                                    </p>
                                </template>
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
                    </div>
                    <div class="modal-body separator officer-solarion">
                        <span><i class="far fa-sun highlight-warning"></i> {{ __('messages.shop.balance') }} <strong>@{{ state.solarion | number(0) }}</strong></span>
                        <button type="button" class="btn btn-sm btn-warning" @click="openShop()"><i class="fas fa-store"></i> {{ __('messages.skin.get') }}</button>
                    </div>
                    <div class="modal-body separator">
                        <h5>{{ __('messages.officer.planets') }}</h5>
                        <div class="officer-planets">
                            <div v-for="planet in state.planets" :key="planet.id">
                                <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                                <div>
                                    <strong>@{{ planet.name }}</strong>
                                    <small :class="planet.energy ? 'highlight-success' : 'is-missing'">
                                        <i class="fas" :class="planet.energy ? 'fa-check' : 'fa-times'"></i> {{ __('messages.officer.types.energy.name') }}<template v-if="!planet.energy">: {{ __('messages.officer.no_producer') }}</template>
                                    </small>
                                    <small :class="planet.cargo && planet.has_freighters ? 'highlight-success' : 'is-missing'">
                                        <i class="fas" :class="planet.cargo && planet.has_freighters ? 'fa-check' : 'fa-times'"></i> {{ __('messages.officer.types.cargo.name') }}<template v-if="!planet.cargo">: {{ __('messages.officer.no_trader') }}</template><template v-else-if="!planet.has_freighters">: {{ __('messages.officer.no_freighter') }}</template>
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-body separator">
                        <h5>{{ __('messages.officer.rules') }}</h5>
                        <ul class="officer-rules mb-0">
                            @foreach (__('messages.officer.rule_list', ['minutes' => config('game.officer.interval')]) as $rule)
                                <li>{{ $rule }}</li>
                            @endforeach
                        </ul>
                    </div>
                </template>
            </div>
        </div>
    </div>
</officers>
