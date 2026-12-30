@php
    use App\Game\NewsManager;

    $hasReferral = config('game.referral.is_enabled') && ! App\Support\Universe::isSeason();
@endphp
<friends url="{{ route('api_friend') }}"
         item-url="{{ str_replace('/0', '/__id__', route('api_friend_update', 0)) }}"
         search-url="{{ route('api_friend_search') }}"
         planets-url="{{ route('api_friend_planets') }}"
         gift-url="{{ route('api_friend_gift') }}"
         :translations="{{ json_encode([
             'opened' => __('messages.friend.gift_opened'),
             'failed' => __('messages.friend.failed'),
             'confirm' => __('messages.friend.remove_confirm'),
             'yes' => __('messages.alliance.yes'),
             'cancel' => __('messages.cancel'),
         ]) }}" inline-template>
    <div class="friends modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.friend.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="friends-hero" style="background-image: url('{{ NewsManager::image('banner-friends') }}')">
                    <p>{{ __('messages.friend.banner') }}</p>
                    <strong v-if="onlineCount"><i class="friend-dot"></i> {{ __('messages.friend.online_count') }} @{{ onlineCount }}</strong>
                </div>
                <div class="modal-body friends-tabs">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (['friends' => 'fa-user-friends', 'planets' => 'fa-globe', 'requests' => 'fa-inbox', 'add' => 'fa-user-plus'] as $tab => $icon)
                            <li class="nav-item">
                                <a class="nav-link" :class="{active: isSelectedTab('{{ $tab }}')}" href="#" @click.prevent="{{ $tab === 'planets' ? 'openPlanets()' : "selectTab('{$tab}')" }}">
                                    <i class="fas {{ $icon }}"></i> {{ __("messages.friend.tabs.{$tab}") }}
                                    @if ($tab === 'friends') <span v-if="data.friends.length">(@{{ data.friends.length }})</span> @endif
                                    @if ($tab === 'requests') <span v-if="data.requests.length" class="badge badge-danger">@{{ data.requests.length }}</span> @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="modal-body">
                    <p v-if="failure" class="highlight-danger" role="alert">@{{ failure }}</p>
                    <p v-if="success" class="highlight-success" role="status"><i class="fas fa-gift"></i> @{{ success }}</p>

                    <div v-if="isSelectedTab('friends')" key="friends">
                        @if (config('game.friend.has_gifts'))
                            <div v-if="data.friends.length" class="friends-gift" :class="{'is-waiting': giftCount && data.gifts_left}">
                                <img src="{{ NewsManager::image('friend-gift') }}" alt="">
                                <div>
                                    <strong v-if="giftCount && data.gifts_left">@{{ giftCount }} {{ __('messages.friend.gift_waiting') }}</strong>
                                    <small v-if="giftCount && !data.gifts_left">{{ __('messages.friend.gift_limit') }}</small>
                                    <small v-else>{{ __('messages.friend.gift_text') }} @if (App\Support\Universe::isSeason()) {{ __('messages.friend.gift_season') }} @endif</small>
                                    <div class="friend-actions">
                                        <button v-if="giftCount && data.gifts_left" type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="openGifts()">
                                            <i class="fas fa-gift"></i> {{ __('messages.friend.gift_open') }} (@{{ data.gift_energy * Math.min(giftCount, data.gifts_left) | number }} <i class="fas fa-bolt"></i>)
                                        </button>
                                        <button v-if="canGiftAll" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" @click="gift()">{{ __('messages.friend.gift_all') }}</button>
                                        <span v-else class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.friend.gift_sent') }}</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                        <p v-if="isLoaded && !data.friends.length" class="text-center">{{ __('messages.friend.empty') }}</p>
                        <div v-for="user in data.friends" :key="user.id" class="friend-row">
                            @include('partials.friend-row', ['kind' => 'friend'])
                            <div class="friend-actions">
                                <button v-if="user.can_gift" type="button" class="btn btn-sm btn-primary" :disabled="isSubmitted" title="{{ __('messages.friend.gift') }}" @click="gift(user)">
                                    <i class="fas fa-gift"></i><span class="sr-only">{{ __('messages.friend.gift') }}</span>
                                </button>
                                <button v-if="user.can_write" type="button" class="btn btn-sm btn-success" title="{{ __('messages.friend.write') }}" @click="write(user.username)">
                                    <i class="fas fa-envelope"></i> <span class="friend-label">{{ __('messages.friend.write') }}</span>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" :disabled="isSubmitted" title="{{ __('messages.friend.remove') }}" @click="end(user)">
                                    <i class="fas fa-user-minus"></i><span class="sr-only">{{ __('messages.friend.remove') }}</span>
                                </button>
                            </div>
                        </div>
                        <button v-if="isLoaded && !data.friends.length" type="button" class="btn btn-primary btn-block" @click="selectTab('add')">
                            <i class="fas fa-user-plus"></i> {{ __('messages.friend.add') }}
                        </button>
                        <p class="friends-help">{{ __('messages.friend.help') }}</p>
                    </div>

                    <div v-if="isSelectedTab('planets')" key="planets" class="alliance">
                        <template v-if="planets">
                            <p class="friends-help mt-0">{{ __('messages.friend.planets') }}</p>
                            <p v-if="!planets.members.length" class="text-center">{{ __('messages.friend.no_planets') }}</p>
                            <div v-for="member in planets.members" :key="member.username" class="friend-planets">
                                <button type="button" class="friend-player" @click="openUser(member.username)">
                                    <span class="friend-avatar"><img :src="member.avatar" alt=""></span>
                                    <strong>@{{ member.username }}</strong>
                                </button>
                                <div v-for="planet in member.planets" :key="planet.id" class="alliance-planet" :class="{'is-threat': planet.threats}">
                                    <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                                    <div class="alliance-text">
                                        <strong>@{{ planet.name }} <i v-if="planet.is_capital" class="fas fa-star" title="{{ __('messages.friend.capital') }}"></i></strong>
                                        <small v-if="planet.threats" class="highlight-danger"><i class="fas fa-exclamation-triangle"></i> {{ __('messages.friend.attacked') }}</small>
                                        <small v-if="planet.is_shielded" class="highlight-success"><i class="fas fa-shield-alt"></i> {{ __('messages.station.shielded') }}</small>
                                        <small v-if="planet.fleets.length">{{ __('messages.friend.guards') }}: @{{ planet.fleets.length }}</small>
                                    </div>
                                    <div class="friend-actions">
                                        @if (App\Game\VisitManager::isEnabled())
                                            <button type="button" class="btn btn-sm btn-primary" @click="visitPlanet(planet)"><i class="fas fa-eye"></i> {{ __('messages.visit.open') }}</button>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-primary" @click="showPlanet(planet)"><i class="fas fa-map-marker-alt"></i> {{ __('messages.friend.show_planet') }}</button>
                                        @if (config('game.friend.can_help'))
                                            <button v-if="planets.is_enabled" type="button" class="btn btn-sm btn-success" @click="guard(planet, member)"><i class="fas fa-shield-alt"></i> {{ __('messages.friend.guard') }}</button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div v-if="isSelectedTab('requests')" key="requests">
                        <p v-if="isLoaded && !data.requests.length" class="text-center">{{ __('messages.friend.no_requests') }}</p>
                        <div v-for="user in data.requests" :key="user.id" class="friend-row">
                            @include('partials.friend-row')
                            <div class="friend-actions">
                                <button type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="accept(user)"><i class="fas fa-check"></i> {{ __('messages.friend.accept') }}</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" :disabled="isSubmitted" title="{{ __('messages.friend.decline') }}" @click="remove(user)">
                                    <i class="fas fa-times"></i><span class="sr-only">{{ __('messages.friend.decline') }}</span>
                                </button>
                            </div>
                        </div>
                        <template v-if="data.sent.length">
                            <h5 class="friends-title">{{ __('messages.friend.sent_title') }}</h5>
                            <div v-for="user in data.sent" :key="user.id" class="friend-row">
                                @include('partials.friend-row')
                                <div class="friend-actions">
                                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="isSubmitted" @click="remove(user)">{{ __('messages.friend.withdraw') }}</button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div v-if="isSelectedTab('add')" key="add">
                        <label class="sr-only" for="friend-search">{{ __('messages.friend.search') }}</label>
                        <input id="friend-search" class="form-control" type="search" autocomplete="off" maxlength="20" placeholder="{{ __('messages.friend.search') }}" v-model="query" @input="search()">
                        <p v-if="hasSearched && !results.length" class="friends-help">{{ __('messages.friend.nobody') }}</p>
                        <div v-for="user in found" :key="user.username" class="friend-row">
                            <button type="button" class="friend-player" @click="openUser(user.username)"><strong>@{{ user.username }}</strong></button>
                            <div class="friend-actions">
                                <span v-if="user.isKnown" class="highlight-success"><i class="fas fa-check"></i></span>
                                <button v-else type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="add(user.username)"><i class="fas fa-user-plus"></i> {{ __('messages.friend.tabs.add') }}</button>
                            </div>
                        </div>
                        <template v-if="data.suggestions.length">
                            <h5 class="friends-title">{{ __('messages.friend.suggestions') }}</h5>
                            <div v-for="user in data.suggestions" :key="user.user_id" class="friend-row">
                                @include('partials.friend-row', ['kind' => 'suggestion'])
                                <div class="friend-actions">
                                    <button type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="add(user.username)"><i class="fas fa-user-plus"></i> {{ __('messages.friend.tabs.add') }}</button>
                                </div>
                            </div>
                        </template>
                        @if ($hasReferral)
                            <button type="button" class="friends-invite" @click="openReferral()">
                                <img src="{{ NewsManager::image('invite-gift') }}" alt="">
                                <span>
                                    <strong>{{ __('messages.friend.invite_button') }}</strong>
                                    <small>{{ __('messages.friend.invite') }}</small>
                                </span>
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</friends>
