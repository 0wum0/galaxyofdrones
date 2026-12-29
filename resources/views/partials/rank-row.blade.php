{{-- One player in the ranking, the variable is "user". --}}
<span class="rank-place">
    <strong>@{{ user.place }}</strong>
    <small v-if="moved(user) > 0" class="highlight-success" title="{{ __('messages.rank.up') }}"><i class="fas fa-caret-up"></i>@{{ moved(user) }}</small>
    <small v-else-if="moved(user) < 0" class="highlight-danger" title="{{ __('messages.rank.down') }}"><i class="fas fa-caret-down"></i>@{{ -moved(user) }}</small>
</span>
<span class="rank-avatar">
    <img :class="user.frame && `frame-${user.frame}`" :src="user.avatar" alt="" loading="lazy">
    <i v-if="user.is_online" class="is-online" title="{{ __('messages.rank.online') }}"></i>
</span>
<span class="rank-text">
    <span class="rank-name">
        <strong><template v-if="user.alliance">[@{{ user.alliance }}]</template> @{{ user.username }}</strong>
        <i v-if="user.is_bot" class="fas fa-robot" title="{{ __('messages.bot.singular') }}"></i>
        <i v-if="user.role" class="fas fa-user-shield" title="Team"></i>
        <b>@{{ user.value * t | number }}</b>
    </span>
    <span class="rank-bar"><i :style="{width: width(user)}"></i></span>
    <span class="rank-numbers">
        <span>{{ __('messages.rank.level') }} @{{ user.level }}</span>
        @include('partials.rank-numbers')
        <span v-if="user.title" class="highlight-warning"><i class="fas fa-medal"></i> @{{ user.title }}</span>
    </span>
</span>
