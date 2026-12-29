<template v-if="isSelectedTab('titan') && data.titan">
    <div class="art-banner separator titan-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-titan') }}')">
        <p>{{ __('messages.titan.banner') }}</p>
    </div>
    <div class="modal-body text-center">
        <template v-if="countdown">
            <h5 v-if="data.titan.is_running" class="highlight-danger">{{ __('messages.titan.running') }}</h5>
            <h5 v-else>{{ __('messages.titan.next') }}: @{{ data.titan.starts_at }}</h5>
            <div class="titan-countdown">
                <span v-if="countdown.days"><b>@{{ countdown.days }}</b> {{ __('messages.titan.days') }}</span>
                <span><b>@{{ countdown.hours }}</b> {{ __('messages.titan.hours') }}</span>
                <span><b>@{{ countdown.minutes }}</b> {{ __('messages.titan.minutes') }}</span>
                <span><b>@{{ countdown.seconds }}</b> {{ __('messages.titan.seconds') }}</span>
            </div>
        </template>
        <p v-else>{{ __('messages.enemy.disabled') }}</p>
        <p class="mb-0">{{ __('messages.titan.help') }}</p>
    </div>
    <div v-if="data.titan.last" class="modal-body separator titan-details">
        <template v-if="!data.titan.is_running">
            <h5>
                {{ __('messages.titan.last') }}: @{{ data.titan.last.name }}
                <span v-if="data.titan.last.is_won" class="highlight-success">{{ __('messages.titan.won') }}</span>
                <span v-else class="highlight-danger">{{ __('messages.titan.lost') }}</span>
            </h5>
        </template>
        <p class="mb-2">
            {{ __('messages.titan.fighters') }}: <strong>@{{ data.titan.last.count | number }}</strong>
            · {{ __('messages.titan.own') }}: <strong>@{{ data.titan.last.damage | number }}</strong>
        </p>
        <ol v-if="data.titan.ranking.length" class="enemy-damages">
            <li v-for="item in data.titan.ranking" :key="item.username" :class="{'highlight-success': item.is_own}">
                @{{ item.username }}: @{{ item.damage | number }}
            </li>
        </ol>
        <p v-else class="mb-0">{{ __('messages.titan.nobody') }}</p>
    </div>
    <div class="modal-body separator titan-details">
        <div class="fairness-notice mb-0">
            <img class="art" src="{{ App\Game\NewsManager::image('titan') }}" alt="">
            <p>
                {{ __('messages.titan.rewards', ['won' => App\Game\TitanManager::SOLARION_WON, 'lost' => App\Game\TitanManager::SOLARION_LOST, 'first' => App\Game\TitanManager::SOLARION_PLACES[0]]) }}
                {{ __('messages.titan.minimum') }}: <strong>@{{ data.titan.minimum | number }}</strong>
            </p>
        </div>
    </div>
</template>
