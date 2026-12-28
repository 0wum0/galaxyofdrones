@php
    use App\Game\NewsManager;
@endphp
<season url="{{ route('api_season') }}"
        join-url="{{ route('api_season_join') }}"
        leave-url="{{ route('api_season_leave') }}"
        home-url="{{ route('home') }}"
        failed="{{ __('messages.season.error.failed') }}" inline-template>
    <div class="season-modal modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.season.plural') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (['overview', 'ranking', 'history'] as $tab)
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="selectTab('{{ $tab }}')">
                                    {{ __("messages.season.{$tab}") }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-season') }}')">
                    <p>{{ __('messages.season.banner') }}</p>
                </div>
                <div v-if="error" class="modal-body">
                    <p class="mb-0 highlight-danger" role="alert">@{{ error }}</p>
                </div>
                <template v-if="isSelectedTab('overview')">
                    <div class="modal-body">
                        <p class="mb-0">{{ __('messages.season.help') }}</p>
                    </div>
                    <template v-if="data.season">
                        <div class="modal-body separator">
                            <div class="fairness-notice">
                                <img class="art" src="{{ NewsManager::image('season-portal') }}" alt="">
                                <div>
                                    <h5>{{ __('messages.season.singular') }} @{{ data.season.number }}</h5>
                                    <p>{{ __('messages.season.speed') }}: <strong>@{{ data.season.speed }}x</strong> · {{ __('messages.season.players') }}: <strong>@{{ data.season.player_count }}</strong></p>
                                    <p class="mb-0">{{ __('messages.season.ends') }} <strong>@{{ data.season.ended_at | fromNow }}</strong></p>
                                </div>
                            </div>
                            <button v-if="data.is_season" type="button" class="btn btn-primary btn-block" :disabled="isSubmitted" @click="leave()">
                                {{ __('messages.season.leave') }}
                            </button>
                            <button v-else type="button" class="btn btn-success btn-block" :disabled="isSubmitted" @click="join()">
                                <template v-if="data.season.is_joined">{{ __('messages.season.enter') }}</template>
                                <template v-else>{{ __('messages.season.join') }}</template>
                            </button>
                        </div>
                        <div class="modal-body separator">
                            <div class="fairness-notice">
                                <img class="art" src="{{ NewsManager::image('season-artifact') }}" alt="">
                                <div>
                                    <h5>{{ __('messages.season.artifact') }}</h5>
                                    <p v-if="!data.season.artifact" class="mb-0">{{ __('messages.season.artifact_soon') }} <strong>@{{ data.season.artifact_at | fromNow }}</strong></p>
                                    <template v-else>
                                        <p v-if="data.season.artifact.holder">
                                            {{ __('messages.season.holder') }}: <strong :class="{'highlight-success': data.season.is_holder}">@{{ data.season.artifact.holder }}</strong><br>
                                            {{ __('messages.season.wins') }} <strong>@{{ data.season.artifact.wins_at | fromNow }}</strong>
                                        </p>
                                        <p v-else class="highlight-warning">{{ __('messages.season.artifact_free') }}</p>
                                        <button v-if="data.is_season" type="button" class="btn btn-sm btn-primary" @click="show(data.season.artifact)">
                                            {{ __('messages.season.show') }}
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <p class="mb-0">{{ __('messages.season.rule') }} <strong>@{{ data.season.hold_hours }} {{ __('messages.season.hours') }}</strong></p>
                        </div>
                    </template>
                    <div v-else class="modal-body separator">
                        <div class="fairness-notice">
                            <img class="art" src="{{ NewsManager::image('achievement-season') }}" alt="">
                            <p v-if="!data.next">{{ __('messages.season.none') }}</p>
                            <p v-else-if="data.next.is_building">{{ __('messages.season.building') }}</p>
                            <p v-else>{{ __('messages.season.next') }} <strong>@{{ data.next.starts_at | fromNow }}</strong></p>
                        </div>
                    </div>
                    <div class="modal-body separator">
                        <h5>{{ __('messages.season.rewards') }}</h5>
                        <div class="season-rewards">
                            <div v-for="reward in data.rewards" :key="reward.place">
                                <strong v-if="reward.place">{{ __('messages.season.place') }} @{{ reward.place }}</strong>
                                <strong v-else>{{ __('messages.season.others') }}</strong>
                                <span><i class="fas fa-bolt"></i> @{{ reward.energy | number(0) }}</span>
                                <span><i class="fas fa-sun"></i> @{{ reward.solarion | number }}</span>
                            </div>
                        </div>
                        <small>{{ __('messages.season.rewards_help') }}</small>
                    </div>
                </template>
                <template v-else-if="isSelectedTab('ranking')">
                    <div class="modal-body">
                        <p v-if="!data.ranking.length" class="mb-0">{{ __('messages.season.no_players') }}</p>
                        <ol v-else class="season-ranking">
                            <li v-for="player in data.ranking" :key="player.id" :class="{'is-own': player.is_own}">
                                <span>@{{ player.place }}</span>
                                <strong>@{{ player.username }}</strong>
                                <img v-if="player.is_holder" class="art art-sm" src="{{ NewsManager::image('season-artifact') }}" alt="{{ __('messages.season.artifact') }}">
                                <small>{{ __('messages.season.level') }} @{{ player.level }} · {{ __('messages.season.planets') }}: @{{ player.planet_count }}</small>
                            </li>
                        </ol>
                    </div>
                </template>
                <template v-else>
                    <div v-if="!data.last.length" class="modal-body">
                        <div class="fairness-notice mb-0">
                            <img class="art" src="{{ NewsManager::image('achievement-artifact') }}" alt="">
                            <p>{{ __('messages.season.no_history') }}</p>
                        </div>
                    </div>
                    <div v-for="(season, index) in data.last" :key="season.number" class="modal-body" :class="{separator: index}">
                        <div class="fairness-notice mb-0">
                            <img class="art" src="{{ NewsManager::image('achievement-artifact') }}" alt="">
                            <div>
                                <h5>{{ __('messages.season.singular') }} @{{ season.number }}</h5>
                                <p v-if="season.winner">{{ __('messages.season.winner') }}: <strong>@{{ season.winner }}</strong></p>
                                <p v-else>{{ __('messages.season.no_winner') }}</p>
                                <p v-if="season.places.length > 1"><span v-for="place in season.places.slice(1)" class="mr-3">@{{ place.place }}. @{{ place.username }}</span></p>
                                <small><template v-if="season.own_place">{{ __('messages.season.own_place') }}: @{{ season.own_place }} · </template>@{{ season.ended_at | fromNow }}</small>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</season>
