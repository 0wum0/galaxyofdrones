{{-- One player in the tournament, the variable is "user". --}}
<span class="rank-place"><strong>@{{ user.place }}</strong></span>
<span class="rank-avatar"><img :class="user.frame && `frame-${user.frame}`" :src="user.avatar" alt="" loading="lazy"></span>
<span class="rank-text">
    <span class="rank-name">
        <strong><template v-if="user.alliance">[@{{ user.alliance }}]</template> @{{ user.username }}</strong>
        <b>@{{ user.points * t | number }}</b>
    </span>
    @include('partials.rank-badge', ['role' => 'user.role'])
    <span class="rank-bar"><i :style="{width: width(user)}"></i></span>
    <span class="rank-numbers"><span>{{ __('messages.rank.level') }} @{{ user.level }}</span></span>
</span>
