<trophy inline-template>
    <div class="trophy modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.trophy') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-fame') }}')">
                    <p>{{ __('messages.rank.banner') }}</p>
                </div>
                <div class="modal-body">
                    @unless (App\Support\Universe::isSeason())
                        <button type="button" class="tournament-link" style="background-image: linear-gradient(90deg, rgba(5, 10, 20, .85), rgba(5, 10, 20, .3)), url('{{ App\Game\NewsManager::image('banner-tournament') }}')" @click="openTournament()">
                            <img src="{{ App\Game\NewsManager::image('cup-1') }}" alt="">
                            <span><strong>{{ __('messages.tournament.title') }}</strong><small>{{ __('messages.tournament.banner') }}</small></span>
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    @endunless
                    @if (config('game.friend.is_enabled'))
                        <div class="rank-filter" role="group">
                            <button type="button" class="btn btn-sm" :class="onlyFriends ? 'btn-outline-primary' : 'btn-primary'" :aria-pressed="`${!onlyFriends}`" @click="onlyFriends = false">
                                <i class="fas fa-globe"></i> {{ __('messages.rank.everyone') }}
                            </button>
                            <button type="button" class="btn btn-sm" :class="onlyFriends ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="`${onlyFriends}`" @click="onlyFriends = true">
                                <i class="fas fa-user-friends"></i> {{ __('messages.rank.only_friends') }}
                            </button>
                        </div>
                    @endif
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (['pve' => 'fa-star', 'pvp' => 'fa-crosshairs', 'planet' => 'fa-globe-americas', 'online' => 'fa-signal'] as $board => $icon)
                            <li class="nav-item">
                                <a class="nav-link"
                                   :class="{active: isSelectedTab('{{ $board }}')}"
                                   href="#"
                                   @click.prevent="selectTab('{{ $board }}')">
                                    <i class="fas {{ $icon }}"></i>
                                    {{ __("messages.rank.boards.{$board}") }}
                                    @if ($board === 'online') <span v-if="onlineCount">(@{{ onlineCount }})</span> @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                @foreach (array_keys(App\Game\RankManager::BOARDS) as $board)
                    @include('partials.leaderboard')
                @endforeach
            </div>
        </div>
    </div>
</trophy>
