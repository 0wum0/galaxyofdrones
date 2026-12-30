@php
    use App\Game\NewsManager;

    $filters = ['all' => 'fa-globe-americas', 'free' => 'fa-hammer', 'full' => 'fa-box', 'idle' => 'fa-pause', 'threats' => 'fa-exclamation-triangle'];
@endphp
<empire url="{{ route('api_planet_empire') }}" inline-template>
    <div class="empire modal fade" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.empire.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-empire') }}'); background-position: center 25%">
                    <p>{{ __('messages.empire.banner') }}</p>
                </div>
                <div v-if="isFailed" class="modal-body"><p class="highlight-danger mb-0" role="alert">{{ __('messages.empire.failed') }}</p></div>
                <template v-if="planets">
                    <div class="modal-body empire-totals">
                        <span title="{{ __('validation.attributes.mining_rate') }}"><i class="fas fa-gem"></i> @{{ totals.mining_rate | number(0) }}/h</span>
                        <span title="{{ __('validation.attributes.production_rate') }}"><i class="fas fa-bolt"></i> @{{ totals.production_rate | number(0) }}/h</span>
                        <span title="{{ __('messages.empire.ships') }}"><i class="fas fa-space-shuttle"></i> @{{ totals.ships | number(0) }}</span>
                    </div>
                    <div class="modal-body separator">
                        <div class="empire-filters" role="group">
                            @foreach ($filters as $filter => $icon)
                                <button type="button" class="btn btn-sm" :class="filter === '{{ $filter }}' ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="`${filter === '{{ $filter }}'}`" @click="filter = '{{ $filter }}'">
                                    <i class="fas {{ $icon }}"></i> {{ __("messages.empire.filters.{$filter}") }} (@{{ counts.{!! $filter !!} }})
                                </button>
                            @endforeach
                        </div>
                        <p v-if="!shown.length" class="mb-0">{{ __('messages.empire.none') }}</p>
                        <div class="empire-planets">
                            <article v-for="planet in shown" :key="planet.id" :class="{'is-current': planet.is_current, 'is-threatened': planet.threats}">
                                <header>
                                    <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                                    <div>
                                        <strong>@{{ planet.name }}</strong>
                                        <small v-if="planet.threats" class="highlight-danger"><i class="fas fa-exclamation-triangle"></i> {{ __('messages.empire.attack') }}</small>
                                        <small v-else-if="planet.is_current" class="highlight-success">{{ __('messages.empire.current') }}</small>
                                        <small v-else-if="planet.is_capital" class="highlight-warning"><i class="fas fa-star"></i> {{ __('messages.empire.capital') }}</small>
                                    </div>
                                </header>
                                <p v-if="planet.focus || planet.stars" class="empire-focus">
                                    <span v-if="planet.focus" class="focus-badge" :class="`is-${planet.focus.type}`"><i class="fas" :class="planet.focus.icon"></i> @{{ planet.focus.name }}</span>
                                    <span v-if="planet.stars" class="highlight-warning"><i class="fas fa-star"></i> @{{ planet.stars }}</span>
                                </p>
                                <p class="empire-facts">
                                    <span :class="{'highlight-success': planet.free}"><i class="fas fa-hammer"></i> @{{ planet.free }} {{ __('messages.empire.free') }}</span>
                                    <span><i class="fas fa-cog"></i> @{{ planet.builds }} {{ __('messages.empire.builds') }}</span>
                                    <span><i class="fas fa-space-shuttle"></i> @{{ planet.ships | number(0) }}</span>
                                </p>
                                <div class="empire-bar">
                                    <small>{{ __('messages.empire.storage') }} <b :class="{'highlight-danger': planet.is_full}">@{{ share(planet.used_capacity, planet.capacity) }} %</b></small>
                                    <span class="rank-bar"><i :class="{'is-full': planet.is_full}" :style="{width: `${share(planet.used_capacity, planet.capacity)}%`}"></i></span>
                                </div>
                                <div class="empire-bar">
                                    <small>{{ __('messages.empire.quarters') }} <b>@{{ share(planet.used_supply, planet.supply) }} %</b></small>
                                    <span class="rank-bar"><i :style="{width: `${share(planet.used_supply, planet.supply)}%`}"></i></span>
                                </div>
                                <footer>
                                    <button type="button" class="btn btn-sm btn-success" @click="visit(planet)">{{ __('messages.empire.visit') }}</button>
                                    @if (App\Game\FocusManager::isEnabled() || App\Game\DecorManager::isEnabled())
                                        <button type="button" class="btn btn-sm btn-outline-primary" title="{{ __('messages.decor.title') }}" aria-label="{{ __('messages.decor.title') }}" @click="style(planet)"><i class="fas fa-flag"></i></button>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-outline-primary" @click="showPlanet(planet)"><i class="fas fa-map-marker-alt"></i> {{ __('messages.empire.map') }}</button>
                                </footer>
                            </article>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</empire>
