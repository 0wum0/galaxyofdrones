{{-- The picture and the name of a player with a line which depends on the list. --}}
<button type="button" class="friend-player" @click="openUser(user.username)">
    <span class="friend-avatar" :class="{online: user.is_online}">
        <img :class="user.frame && `frame-${user.frame}`" :src="user.avatar" alt="">
        <span>@{{ user.level }}</span>
    </span>
    <span class="friend-name">
        <strong><template v-if="user.alliance">[@{{ user.alliance }}]</template> @{{ user.username }}</strong>
        <small v-if="user.title" class="highlight-warning">@{{ user.title }}</small>
        @if (($kind ?? '') === 'friend')
            <small v-if="user.is_online" class="highlight-success">
                <i class="friend-dot"></i>
                <template v-if="user.is_in_season">{{ __('messages.friend.online_season') }}</template>
                <template v-else>{{ __('messages.friend.online') }}</template>
            </small>
            <small v-else-if="user.seen_at">{{ __('messages.friend.seen') }} @{{ user.seen_at | fromNow }}</small>
            <small v-else>{{ __('messages.friend.hidden') }}</small>
        @elseif (($kind ?? '') === 'suggestion')
            <small v-if="user.is_invited">{{ __('messages.friend.invited') }}</small>
            <small v-else>{{ __('messages.friend.from_alliance') }}</small>
        @endif
    </span>
</button>
