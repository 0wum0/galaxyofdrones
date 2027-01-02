@php
    use App\Game\NewsManager;
@endphp
<tournament url="{{ route('api_tournament') }}" claim-url="{{ route('api_tournament_claim') }}" inline-template>
    <div class="tournament modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.tournament.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="tournament-hero" :class="{still: isStill}" style="background-image: url('{{ NewsManager::image('banner-tournament') }}')">
                    <template v-if="data && data.tournament">
                        <img class="tournament-goal" :src="data.tournament.image" alt="">
                        <div>
                            <h4><i class="fas" :class="data.tournament.icon"></i> @{{ data.tournament.name }}</h4>
                            <p>@{{ data.tournament.goal }}</p>
                            <p class="tournament-time"><i class="fas fa-hourglass-half"></i> {{ __('messages.tournament.ends') }} @{{ data.tournament.ended_at | fromNow }}</p>
                        </div>
                    </template>
                    <h4 v-else>{{ __('messages.tournament.banner') }}</h4>
                </div>
                <div v-if="isFailed" class="modal-body">
                    <p class="highlight-danger mb-0" role="alert">{{ __('messages.tournament.failed') }}</p>
                </div>
                <template v-if="data">
                    <div class="modal-body tournament-tabs">
                        <ul class="nav nav-tabs nav-fill">
                            @foreach (['now' => 'fa-flag-checkered', 'rewards' => 'fa-gift', 'history' => 'fa-trophy'] as $tab => $icon)
                                <li class="nav-item">
                                    <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="selectTab('{{ $tab }}')">
                                        <i class="fas {{ $icon }}"></i> {{ __("messages.tournament.tabs.{$tab}") }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <template v-if="isSelectedTab('now')">
                        <div v-if="!data.tournament" class="modal-body">
                            <p class="text-center mb-0">{{ __('messages.tournament.empty') }}</p>
                        </div>
                        <template v-else>
                            <div class="modal-body">
                                <div class="tournament-stats">
                                    <div>
                                        <small>{{ __('messages.tournament.your_place') }}</small>
                                        <strong>@{{ data.me ? data.me.place : '–' }}</strong>
                                    </div>
                                    <div>
                                        <small>{{ __('messages.tournament.your_points') }}</small>
                                        <strong>@{{ points * t | number }}</strong>
                                    </div>
                                    <div>
                                        <small>{{ __('messages.tournament.players') }}</small>
                                        <strong>@{{ data.player_count | number }}</strong>
                                    </div>
                                </div>
                                <p class="tournament-tip"><i class="fas fa-info-circle"></i> @{{ data.tournament.tip }}</p>
                                <div class="tournament-stages">
                                    <div v-for="item in data.stages" :key="item.stage" :class="{reached: item.is_reached, claimed: item.is_claimed}">
                                        <span class="tournament-stage-image">
                                            <img :src="item.image" alt="">
                                            <i v-if="item.is_claimed" class="fas fa-check"></i>
                                        </span>
                                        <strong>@{{ Math.min(points, item.target) | number }} / @{{ item.target | number }}</strong>
                                        <span class="rank-bar"><i :style="{width: stageWidth(item)}"></i></span>
                                        @include('partials.reward', ['reward' => 'item.reward'])
                                    </div>
                                </div>
                                <button v-if="data.is_claimable" type="button" class="btn btn-success btn-block" :disabled="isSubmitted" @click="claim()">
                                    <i class="fas fa-gift"></i> {{ __('messages.tournament.claim') }}
                                </button>
                                <p v-else class="tournament-help">{{ __('messages.tournament.stages_help') }}</p>
                            </div>
                            <h5 class="tournament-title">{{ __('messages.tournament.ranking') }}</h5>
                            <p v-if="!data.players.length" class="tournament-title">{{ __('messages.tournament.no_players') }}</p>
                            <div v-if="podium.length" class="rank-podium">
                                <button v-for="user in podium" :key="user.user_id" type="button" :class="[`is-${user.place}`, user.role && `is-team is-${user.role}`]" @click="openUser(user.username)">
                                    @foreach (range(1, 3) as $place)
                                        <img v-if="user.place === {{ $place }}" class="tournament-cup" src="{{ NewsManager::image("cup-{$place}") }}" alt="">
                                    @endforeach
                                    <span class="rank-avatar"><img :class="user.frame && `frame-${user.frame}`" :src="user.avatar" alt=""></span>
                                    <strong class="rank-winner"><template v-if="user.alliance">[@{{ user.alliance }}]</template> @{{ user.username }}</strong>
                                    <span class="rank-step">
                                        <strong>@{{ user.place }}</strong>
                                        <span>@{{ user.points * t | number }}</span>
                                    </span>
                                </button>
                            </div>
                            <div v-if="rows.length || !isOwnShown" class="rank-list">
                                <button v-for="user in rows" :key="user.user_id" type="button" class="rank-row" :class="[{'is-own': data.me && data.me.user_id === user.user_id}, user.role && `is-team is-${user.role}`]" @click="openUser(user.username)">
                                    @include('partials.tournament-row')
                                </button>
                                <template v-if="!isOwnShown">
                                    <span class="rank-gap">{{ __('messages.rank.you') }}</span>
                                    <button v-for="user in [data.me]" :key="`own-${user.user_id}`" type="button" class="rank-row is-own" :class="user.role && `is-team is-${user.role}`" @click="openUser(user.username)">
                                        @include('partials.tournament-row')
                                    </button>
                                </template>
                            </div>
                        </template>
                    </template>

                    <div v-if="isSelectedTab('rewards')" class="modal-body">
                        <p v-if="!data.rewards" class="text-center">{{ __('messages.tournament.empty') }}</p>
                        <div v-for="item in data.rewards" :key="item.place" class="tournament-reward">
                            <img v-if="item.image" :src="item.image" alt="">
                            <span v-else class="tournament-medal"><i class="fas" :class="item.place ? 'fa-medal' : 'fa-users'"></i></span>
                            <span>
                                @foreach (__('messages.tournament.places') as $place => $name)
                                    <strong v-if="item.place === {{ $place }}">{{ $name }}</strong>
                                @endforeach
                                @include('partials.reward', ['reward' => 'item.reward'])
                            </span>
                        </div>
                        <p class="tournament-help">{{ __('messages.tournament.rewards_help') }}</p>
                    </div>

                    <div v-if="isSelectedTab('history')" class="modal-body">
                        <p v-if="!data.history.length" class="text-center mb-0">{{ __('messages.tournament.history_empty') }}</p>
                        <section v-for="item in data.history" :key="item.id" class="tournament-past">
                            <h5><img :src="item.image" alt=""> @{{ item.name }} <small>@{{ item.day }}</small></h5>
                            <div>
                                <button v-for="user in item.players" :key="user.user_id" type="button" @click="openUser(user.username)">
                                    <img :src="user.cup" alt="">
                                    <span>
                                        <strong>@{{ user.username }}</strong>
                                        <small>@{{ user.points | number }} {{ __('messages.tournament.points') }}</small>
                                    </span>
                                </button>
                            </div>
                        </section>
                    </div>
                </template>
            </div>
        </div>
    </div>
</tournament>
