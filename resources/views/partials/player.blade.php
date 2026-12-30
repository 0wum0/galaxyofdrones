<player url="{{ route('api_user') }}" inline-template>
    <div class="player">
        <div class="player-info">
            <div class="player-top" v-cloak>
                <a href="#" @click.prevent="openUser()">
                    <img class="player-avatar"
                         :class="data.frame && `frame-${data.frame}`"
                         :src="data.avatar"
                         :alt="data.username">
                </a>
                <div class="player-nav">
                    <ul class="nav nav-pills nav-fill">
                        <li class="nav-item">
                            <a class="nav-link"
                               :class="{unread: hasUnread}"
                               href="#"
                               data-guide="mailbox" @click.prevent="openMailbox()">
                                <i class="fas fa-envelope"></i>
                                <span class="notification">
                                    @{{ data.notification_count }}
                                </span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link"
                               :class="{unread: forumCount > 0}"
                               href="#"
                               title="{{ __('messages.forum.title') }}"
                               data-guide="forum" @click.prevent="openForum()">
                                <i class="fas fa-comments"></i>
                                <span class="notification">
                                    @{{ forumCount }}
                                </span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link"
                               href="#"
                               @click.prevent="openSetting()">
                                <i class="fas fa-cog"></i>
                            </a>
                        </li>
                        @can('panel')
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('admin') }}" title="{{ __('Administration') }}">
                                    <i class="fas fa-tools"></i>
                                </a>
                            </li>
                        @endcan
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('logout') }}" data-logout>
                                <i class="fas fa-power-off"></i>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="player-progress" v-cloak>
                <div class="text"
                     v-popover="{placement: 'left', trigger: 'hover', title: '{{ __('validation.attributes.level') }}', content: data.level}">
                    <i class="fas fa-star"></i>
                </div>
                <div class="progress flex-fill"
                     v-popover="{placement: 'left', trigger: 'hover', title: '{{ __('validation.attributes.experience') }}', content: experienceLabel}">
                    <div class="progress-bar" :style="{width: experienceProgress}"></div>
                </div>
                <div class="text"
                      v-popover="{placement: 'left', trigger: 'hover', title: '{{ __('validation.attributes.level') }}', content: data.level}">
                    @{{ data.level | number }}
                </div>
            </div>
        </div>
        <div class="player-energy" v-cloak>
            <span v-popover="{placement: 'left', trigger: 'hover', title: '{{ __('validation.attributes.energy') }}', content: energyValue}">
                <i class="fas fa-bolt"></i>
                @{{ energy | compact }}
            </span>
            <button v-if="login" type="button" class="player-streak" :class="{claimable: login.is_claimable}" title="{{ __('messages.reward.title') }}" @click="openReward()">
                <i class="fas" :class="login.is_claimable ? 'fa-gift' : 'fa-fire'"></i>
                @{{ login.streak }}
            </button>
            <button type="button" class="player-solarion" title="{{ __('messages.shop.title') }}" @click="openShop()">
                <img src="{{ App\Game\NewsManager::image('solarion') }}" alt="{{ __('messages.solarion.name') }}">
                @{{ data.solarion | compact }}
                <i class="fas fa-plus-circle"></i>
            </button>
        </div>
    </div>
</player>
