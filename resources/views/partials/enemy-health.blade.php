<div class="progress enemy-health">
    <div class="progress-bar bg-danger" :style="{width: `${ {!! $enemy !!}.health / {!! $enemy !!}.max_health * 100}%`}"></div>
</div>
<small>
    {{ __('messages.enemy.strength') }}: @{{ {!! $enemy !!}.health | number }} / @{{ {!! $enemy !!}.max_health | number }}
    · {{ __('messages.enemy.gone') }} @{{ {!! $enemy !!}.expires_at | fromNow }}
</small>
