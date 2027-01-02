<leaderboard :is-enabled="isEnabled && isSelectedTab('{{ $board }}')"
             :open-after-hidden="openAfterHidden"
             board="{{ $board }}"
             :only-friends="onlyFriends"
             url="{{ route('api_rank', $board) }}"
             @online="onlineCount = $event" inline-template>
    <div v-if="isEnabled" class="leaderboard">
        <div v-if="isEmpty" class="modal-body separator">
            <p class="text-center mb-0">
                {{ __($board === 'online' ? 'messages.rank.empty_online' : 'messages.user.empty') }}
            </p>
        </div>
        <template v-else>
            <div v-if="data.team && data.team.length" class="rank-team">
                <h6>{{ __('messages.team.crew') }}</h6>
                <button v-for="user in data.team" :key="`team-${user.user_id}`" type="button" :class="`is-team is-${user.role}`" @click="openUser(user.username)">
                    <span class="rank-avatar">
                        <img :class="user.frame && `frame-${user.frame}`" :src="user.avatar" alt="" loading="lazy">
                        <i v-if="user.is_online" class="is-online" title="{{ __('messages.rank.online') }}"></i>
                    </span>
                    <span>
                        <strong>@{{ user.username }}</strong>
                        @include('partials.rank-badge', ['role' => 'user.role'])
                    </span>
                </button>
            </div>
            <div v-if="podium.length" class="rank-podium">
                <button v-for="user in podium"
                        :key="user.user_id"
                        type="button"
                        :class="[`is-${user.place}`, user.role && `is-team is-${user.role}`]"
                        @click="openUser(user.username)">
                    <i v-if="user.place === 1" class="fas fa-crown"></i>
                    <span class="rank-avatar">
                        <img :class="user.frame && `frame-${user.frame}`" :src="user.avatar" alt="">
                        <i v-if="user.is_online" class="is-online" title="{{ __('messages.rank.online') }}"></i>
                    </span>
                    <strong class="rank-winner"><template v-if="user.alliance">[@{{ user.alliance }}]</template> @{{ user.username }}</strong>
                    @include('partials.rank-badge', ['role' => 'user.role'])
                    <small>{{ __('messages.rank.level') }} @{{ user.level }} <i v-if="user.is_bot" class="fas fa-robot" title="{{ __('messages.bot.singular') }}"></i></small>
                    <small v-if="user.title" class="highlight-warning">@{{ user.title }}</small>
                    <span class="rank-step">
                        <strong>@{{ user.place }}</strong>
                        <span>@{{ user.value * t | number }}</span>
                    </span>
                </button>
            </div>
            <div class="rank-list">
                <button v-for="user in rows"
                        :key="user.user_id"
                        type="button"
                        class="rank-row"
                        :class="[{'is-own': data.me && data.me.user_id === user.user_id}, user.role && `is-team is-${user.role}`]"
                        @click="openUser(user.username)">
                    @include('partials.rank-row')
                </button>
                <template v-if="!isOwnShown">
                    <span class="rank-gap">{{ __('messages.rank.you') }}</span>
                    <button v-for="user in [data.me]" :key="`own-${user.user_id}`" type="button" class="rank-row is-own" :class="user.role && `is-team is-${user.role}`" @click="openUser(user.username)">
                        @include('partials.rank-row')
                    </button>
                </template>
            </div>
            <p class="rank-help">{{ __('messages.rank.help') }}</p>

            @include('partials.pager')
        </template>
    </div>
</leaderboard>
