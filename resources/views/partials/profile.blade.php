@php
    $translations = [
        'joined' => __('messages.user.joined', [
            'datetime' => '__datetime__',
        ]),
        'confirm' => __('messages.picture.reset_confirm'),
        'yes' => __('messages.alliance.yes'),
        'cancel' => __('messages.cancel'),
        'cups' => __('messages.tournament.cups'),
        'friend_failed' => __('messages.friend.failed'),
    ];
@endphp
<profile url="{{ route('api_user_show', '__user__') }}"
         invite-url="{{ route('api_alliance_invite') }}"
         friend-url="{{ route('api_friend_store') }}"
         reset-url="{{ route('api_picture_reset_avatar', '__user__') }}"
         reset-logo-url="{{ str_replace('/0', '/__id__', route('api_picture_reset_logo', 0)) }}"
         block-url="{{ route('api_block_update', '__user__') }}"
         :translations='@json($translations)' inline-template>
    <div class="profile modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        @{{ username }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="profile-head" :class="data.card && `card-${data.card.type}`" :style="{backgroundImage: `url('${data.card ? data.card.image : '{{ App\Game\NewsManager::image('banner-fame') }}'}')`}">
                    <figure class="profile-avatar" :class="data.frame && `avatar-frame frame-${data.frame}`">
                        <svg viewBox="0 0 120 120" aria-hidden="true">
                            <circle cx="60" cy="60" r="55" />
                            <circle class="is-value" cx="60" cy="60" r="55" pathLength="100" :stroke-dasharray="`${level * 100 * t} 100`" transform="rotate(-90 60 60)" />
                        </svg>
                        <img v-if="data.avatar" :src="data.avatar" :alt="username">
                        <i v-if="data.is_online" class="is-online" title="{{ __('messages.rank.online') }}"></i>
                        <figcaption>@{{ data.level }}</figcaption>
                    </figure>
                    <div class="profile-name">
                        <h4>@{{ username }}</h4>
                        <p v-if="data.title" class="highlight-warning"><i class="fas fa-medal"></i> @{{ data.title }}</p>
                        <p v-if="data.alliance">
                            <a href="#" @click.prevent="openAlliance()"><img :src="data.alliance.logo" alt=""> [@{{ data.alliance.tag }}] @{{ data.alliance.name }}</a>
                        </p>
                        <p class="profile-badges">
                            <span v-if="data.is_online" class="highlight-success"><i class="is-online"></i> {{ __('messages.rank.online') }}</span>
                            @foreach (['admin', 'moderator'] as $role)
                                <span v-if="data.role === '{{ $role }}'" class="badge badge-team"><i class="fas fa-user-shield"></i> {{ __("messages.team.{$role}") }}</span>
                            @endforeach
                            <span v-if="data.is_bot"><i class="fas fa-robot"></i> {{ __('messages.bot.singular') }}</span>
                            <span v-if="data.is_on_vacation" class="highlight-success"><i class="fas fa-umbrella-beach"></i> {{ __('messages.vacation.badge') }}</span>
                            <span v-if="data.is_newcomer" class="highlight-success"><i class="fas fa-shield-alt"></i> {{ __('messages.fairness.newcomer') }}</span>
                            <span v-if="data.bounty" class="highlight-danger"><i class="fas fa-crosshairs"></i> {{ __('messages.fairness.bounty') }}: @{{ data.bounty | number }} {{ __('validation.attributes.energy') }}</span>
                        </p>
                    </div>
                    <div v-if="cups.length" class="profile-cups">
                        <button v-for="cup in cups" :key="cup.place" type="button" :title="cup.title" @click="selectTab('achievements')">
                            <img :src="cup.image" :alt="cup.title">
                            <span>@{{ cup.count }}</span>
                        </button>
                    </div>
                    <div v-if="data.places" class="profile-places">
                        @foreach (['pve' => 'fa-star', 'pvp' => 'fa-crosshairs'] as $board => $icon)
                            <span v-if="data.places.{{ $board }}">
                                <small><i class="fas {{ $icon }}"></i> {{ __("messages.rank.boards.{$board}") }}</small>
                                <strong>#@{{ data.places.{!! $board !!} }}</strong>
                            </span>
                        @endforeach
                    </div>
                </div>
                <div class="modal-body profile-actions">
                    <button type="button" class="btn btn-primary" @click="visit()"><i class="fas fa-globe-americas"></i> {{ __('messages.rank.visit') }}</button>
                    @if (config('game.skin.is_enabled'))
                        <button v-if="!data.can_block" type="button" class="btn btn-success" @click="openSkins()"><i class="fas fa-paint-roller"></i> {{ __('messages.skin.open') }}</button>
                    @endif
                    <template v-if="data.can_block">
                        <button type="button" class="btn btn-success" :disabled="isBlocked || data.is_blocked_by" @click="sendMessage()"><i class="fas fa-envelope"></i> {{ __('messages.message.send') }}</button>
                        <button v-if="data.friend" type="button" class="btn btn-success" :disabled="!canBefriend" @click="befriend()">
                            <i class="fas" :class="data.friend.state === 'friends' ? 'fa-user-check' : 'fa-user-plus'"></i>
                            <template v-if="data.friend.state === 'friends'">{{ __('messages.friend.friends') }}</template>
                            <template v-else-if="data.friend.state === 'sent'">{{ __('messages.friend.sent') }}</template>
                            <template v-else-if="data.friend.state === 'received'">{{ __('messages.friend.accept') }}</template>
                            <template v-else>{{ __('messages.friend.add') }}</template>
                        </button>
                        <button v-if="data.can_invite" type="button" class="btn btn-success" :disabled="isInvited" @click="invite()">
                            <i class="fas fa-users"></i>
                            <template v-if="isInvited">{{ __('messages.alliance.invite_sent') }}</template>
                            <template v-else>{{ __('messages.alliance.invite') }}</template>
                        </button>
                        <button type="button" class="btn" :class="isBlocked ? 'btn-warning' : 'btn-outline-danger'" @click="toggleBlock()">
                            <i class="fas fa-ban"></i>
                            <template v-if="!isBlocked">{{ __('messages.block.singular') }}</template>
                            <template v-else>{{ __('messages.block.unblock') }}</template>
                        </button>
                        <button v-if="!data.is_bot" type="button" class="btn btn-outline-danger" @click="report()"><i class="fas fa-flag"></i> {{ __('messages.report.title') }}</button>
                    </template>
                </div>
                <p v-if="friendFailure" class="modal-body highlight-danger mb-0 pt-0" role="alert">@{{ friendFailure }}</p>
                <div class="modal-body profile-tabs">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (['overview' => 'fa-chart-line', 'achievements' => 'fa-medal', 'planets' => 'fa-globe-americas'] as $tab => $icon)
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="selectTab('{{ $tab }}')">
                                    <i class="fas {{ $icon }}"></i> {{ __("messages.rank.tabs.{$tab}") }}
                                    @if ($tab === 'achievements') <span v-if="data.tier_total">(@{{ data.tier_count }})</span> @endif
                                    @if ($tab === 'planets') (@{{ data.planet_count }}) @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div v-if="isSelectedTab('overview')" class="modal-body profile-overview">
                    <div class="profile-tiles">
                        <div>
                            <small><i class="fas fa-star"></i> {{ __('validation.attributes.experience') }}</small>
                            <strong>@{{ count(data.experience) }}</strong>
                            <span class="rank-bar"><i :style="{width: `${level * 100 * t}%`}"></i></span>
                            <small>@{{ Math.round(level * 100) }} % {{ __('messages.rank.next_level') }} @{{ data.level + 1 }}</small>
                        </div>
                        <div>
                            <small><i class="fas fa-trophy"></i> {{ __('messages.rank.win_rate') }}</small>
                            <strong>@{{ Math.round(winRate * 100 * t) }} %</strong>
                            <span class="rank-bar"><i :style="{width: `${winRate * 100 * t}%`}"></i></span>
                            <small><span class="highlight-success">@{{ data.winning_battle_count | number }}</span> : <span class="highlight-danger">@{{ data.losing_battle_count | number }}</span></small>
                        </div>
                        @foreach (['mission' => 'fa-clipboard-check', 'expedition' => 'fa-compass'] as $name => $icon)
                            <div>
                                <small><i class="fas {{ $icon }}"></i> {{ __("messages.rank.axes.{$name}") }}</small>
                                <strong>@{{ count(data.{!! $name !!}_count) }}</strong>
                            </div>
                        @endforeach
                    </div>
                    <div class="profile-charts">
                        <section class="is-net">
                            <h5>{{ __('messages.rank.strengths') }}</h5>
                            <svg viewBox="0 0 300 278" role="img" aria-label="{{ __('messages.rank.strengths') }}">
                                <polygon v-for="step in 4" :key="step" class="net-line" :points="axes.map((axis, i) => corner(i, axes.length, step * 25).join()).join(' ')" />
                                <line v-for="axis in axes" :key="axis.name" class="net-line" x1="150" y1="130" :x2="axis.x" :y2="axis.y" />
                                <polygon class="net-player" :points="shape(data.strengths)" />
                                <polygon v-if="data.own_strengths" class="net-own" :points="shape(data.own_strengths)" />
                                <text v-for="axis in axes" :key="`label-${axis.name}`" :x="axis.labelX" :y="axis.labelY" text-anchor="middle">
                                    @foreach (__('messages.rank.axes') as $axis => $label)
                                        <tspan v-if="axis.name === '{{ $axis }}'">{{ $label }}</tspan>
                                    @endforeach
                                    <tspan class="net-value" :x="axis.labelX" dy="14">@{{ Math.round(axis.value * t) }}</tspan>
                                </text>
                            </svg>
                            <p class="chart-legend">
                                <span><i class="is-player"></i> @{{ username }}</span>
                                <span v-if="data.own_strengths"><i class="is-own"></i> {{ __('messages.rank.you') }}</span>
                                <small>{{ __('messages.rank.strengths_help') }}</small>
                            </p>
                        </section>
                        <div>
                            <section>
                                <h5>{{ __('messages.rank.history') }}</h5>
                                <template v-if="history.length > 1">
                                    <svg viewBox="0 0 300 100" role="img" aria-label="{{ __('messages.rank.history') }}" @pointermove="point($event, 'day', history.length)" @pointerdown="point($event, 'day', history.length)" @pointerleave="day = null">
                                        <polygon class="line-area" :points="`8,96 ${historyLine} 292,96`" />
                                        <polyline class="line-value" :points="historyLine" />
                                        <circle v-if="day === null" class="line-dot" :cx="history[history.length - 1].x" :cy="history[history.length - 1].y" r="4" :opacity="t" />
                                        <template v-else>
                                            <line class="line-cursor" :x1="history[day].x" :x2="history[day].x" y1="4" y2="96" />
                                            <circle class="line-dot" :cx="history[day].x" :cy="history[day].y" r="4" />
                                        </template>
                                    </svg>
                                    <p v-for="item in [history[day === null ? history.length - 1 : day]]" :key="item.day" class="chart-legend">
                                        <span>@{{ item.day }}</span> <strong>@{{ item.experience | number }}</strong> <span>{{ __('messages.rank.place') }} @{{ item.place }}</span>
                                    </p>
                                </template>
                                <p v-else class="chart-empty">{{ __('messages.rank.history_empty') }}</p>
                            </section>
                            <section>
                                <h5>{{ __('messages.rank.battles') }}</h5>
                                <template v-if="hasBattles">
                                    <svg viewBox="0 0 280 100" role="img" aria-label="{{ __('messages.rank.battles') }}" @pointermove="point($event, 'battleDay', data.battles.length)" @pointerdown="point($event, 'battleDay', data.battles.length)" @pointerleave="battleDay = null">
                                        <g v-for="(item, i) in data.battles" :key="item.day" :opacity="battleDay === null || battleDay === i ? 1 : .45">
                                            <rect class="bar-won" :x="i * 20 + 3" width="14" rx="2" :height="item.won / battleTop * 46 * t" :y="49 - item.won / battleTop * 46 * t" />
                                            <rect class="bar-lost" :x="i * 20 + 3" width="14" rx="2" :height="item.lost / battleTop * 46 * t" y="51" />
                                        </g>
                                        <line class="net-line" x1="0" x2="280" y1="50" y2="50" />
                                    </svg>
                                    <p class="chart-legend">
                                        <template v-if="battleDay !== null">
                                            <strong>@{{ data.battles[battleDay].day }}</strong>
                                            <span><i class="is-won"></i> {{ __('messages.rank.won') }} @{{ data.battles[battleDay].won }}</span>
                                            <span><i class="is-lost"></i> {{ __('messages.rank.lost') }} @{{ data.battles[battleDay].lost }}</span>
                                        </template>
                                        <template v-else>
                                            <span><i class="is-won"></i> {{ __('messages.rank.won') }} (@{{ data.battles.reduce((sum, item) => sum + item.won, 0) }})</span>
                                            <span><i class="is-lost"></i> {{ __('messages.rank.lost') }} (@{{ data.battles.reduce((sum, item) => sum + item.lost, 0) }})</span>
                                        </template>
                                    </p>
                                </template>
                                <p v-else class="chart-empty">{{ __('messages.rank.battles_empty') }}</p>
                            </section>
                        </div>
                    </div>
                    <p class="profile-joined">@{{ joined }}</p>
                    <p v-if="data.can_reset" class="profile-joined">
                        <button v-if="data.has_own_avatar" type="button" class="btn btn-sm btn-outline-danger" @click="resetPicture(resetUrl.replace('__user__', encodeURIComponent(username)))">{{ __('messages.picture.reset') }}</button>
                        <button v-if="data.alliance && data.alliance.has_own_logo" type="button" class="btn btn-sm btn-outline-danger" @click="resetPicture(resetLogoUrl.replace('__id__', data.alliance.id))">{{ __('messages.picture.reset_logo') }}</button>
                    </p>
                </div>

                <div v-if="isSelectedTab('achievements')" class="modal-body profile-achievements">
                    <figure v-for="cup in data.cups" :key="`cup-${cup.id}`">
                        <img :src="cup.image" alt="" loading="lazy">
                        <figcaption>
                            <strong>@{{ cup.name }}</strong>
                            <small class="highlight-warning">{{ __('messages.rank.place') }} @{{ cup.place }} · @{{ cup.points | number }} {{ __('messages.tournament.points') }}</small>
                            <small>@{{ cup.day }}</small>
                        </figcaption>
                    </figure>
                    <figure v-for="item in data.achievements" :key="item.type" :class="{'is-locked': !item.tier}">
                        <img :src="item.image" alt="" loading="lazy">
                        <figcaption>
                            <strong>@{{ item.name }}</strong>
                            <span class="profile-stars" :title="`${item.tier} / ${item.tier_count}`">
                                <i v-for="step in item.tier_count" :key="step" class="fa-star" :class="step <= item.tier ? 'fas' : 'far'"></i>
                            </span>
                            <small v-if="item.tier">@{{ item.title }}</small>
                            <small v-else>{{ __('messages.rank.locked') }}</small>
                        </figcaption>
                    </figure>
                </div>

                <planet-list :is-enabled="isEnabled && isSelectedTab('planets')"
                             url="{{ route('api_planet_all', '__user__') }}"
                             :username="username"
                             :close="close" inline-template>
                    <div v-if="isEnabled" class="planet-list">
                        <div class="modal-body profile-planets">
                            <div v-for="planet in data.data" :key="planet.id">
                                <button type="button" @click="move(planet)">
                                    <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                                    <span>
                                        <strong>@{{ planet.name }}</strong>
                                        <small>X @{{ planet.x }} · Y @{{ planet.y }}</small>
                                    </span>
                                    <i class="fas fa-location-arrow" title="{{ __('messages.move') }}"></i>
                                </button>
                                @if (App\Game\VisitManager::isEnabled())
                                    <button type="button" title="{{ __('messages.visit.open') }}" aria-label="{{ __('messages.visit.open') }}" @click="visitPlanet(planet)"><i class="fas fa-eye"></i></button>
                                @endif
                            </div>
                        </div>

                        @include('partials.pager')
                    </div>
                </planet-list>
            </div>
        </div>
    </div>
</profile>
