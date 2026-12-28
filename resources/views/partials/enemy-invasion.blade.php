<template v-if="isSelectedTab('swarm') && data.invasion">
    <div class="art-banner separator" style="background-image: url('{{ App\Game\NewsManager::image('banner-swarm') }}')">
        <p>{{ __('messages.invasion.banner') }}</p>
    </div>
    <div class="modal-body">
        <p v-if="data.invasion.is_running">{{ __('messages.invasion.help') }} {{ __('messages.invasion.penalty') }}: −@{{ data.invasion.penalty }} %</p>
        <template v-else>
            <p v-if="!data.invasion.is_enabled">{{ __('messages.enemy.disabled') }}</p>
            <template v-else>
                <p>{{ __('messages.invasion.calm') }}</p>
                <p v-if="data.invasion.next_at">{{ __('messages.invasion.next') }} @{{ data.invasion.next_at | fromNow }}</p>
            </template>
        </template>
        <template v-if="data.invasion.has_result">
            <h5 v-if="!data.invasion.is_running">
                {{ __('messages.invasion.last') }}:
                <span v-if="data.invasion.is_won" class="highlight-success">{{ __('messages.invasion.won') }}</span>
                <span v-else class="highlight-danger">{{ __('messages.invasion.lost') }}</span>
            </h5>
            <div class="progress enemy-health">
                <div class="progress-bar bg-success" :style="{width: `${data.invasion.defeated_count / Math.max(1, data.invasion.nest_count) * 100}%`}"></div>
            </div>
            <p class="mb-0">
                {{ __('messages.invasion.defeated') }}: <strong>@{{ data.invasion.defeated_count }} / @{{ data.invasion.nest_count }}</strong>
                <template v-if="data.invasion.is_running">· {{ __('messages.event.ends') }} @{{ data.invasion.ended_at | fromNow }}</template>
                <br>{{ __('messages.invasion.own_damage') }}: <strong>@{{ data.invasion.damage | number }}</strong>
            </p>
        </template>
    </div>
    <div v-if="data.invasion.alliances.length" class="modal-body separator">
        <h5>{{ __('messages.invasion.ranking') }}</h5>
        <ol class="enemy-damages">
            <li v-for="item in data.invasion.alliances" :key="item.tag" :class="{'highlight-success': item.is_own}">
                [@{{ item.tag }}] @{{ item.name }}: @{{ item.damage | number }}
            </li>
        </ol>
        <small>{{ __('messages.invasion.prizes') }}</small>
        <div class="fairness-notice mt-2 mb-0">
            <img class="art" src="{{ App\Game\NewsManager::image('blueprint') }}" alt="">
            <p>{{ __('messages.invasion.blueprint_hint') }}</p>
        </div>
    </div>
</template>
