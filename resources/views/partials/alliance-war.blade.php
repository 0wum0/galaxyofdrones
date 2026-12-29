@php use App\Game\NewsManager; @endphp
<template v-if="alliance && isSelectedTab('war') && war">
    <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-war') }}')">
        <p>{{ __('messages.war.banner') }}</p>
    </div>
    <div v-if="war.war" class="modal-body war-current">
        <div class="war-sides">
            <div class="war-side war-own">
                <span>@{{ war.war.own.name }}</span>
                <strong>@{{ war.war.own.points | number }}</strong>
            </div>
            <img class="art" src="{{ NewsManager::image('news-war') }}" alt="{{ __('messages.war.against') }}">
            <div class="war-side war-enemy">
                <span>@{{ war.war.enemy.name }}</span>
                <strong>@{{ war.war.enemy.points | number }}</strong>
            </div>
        </div>
        <div class="war-bar" aria-hidden="true"><div :style="{width: `${warShare(war.war)}%`}"></div></div>
        <p class="text-center mb-0">
            <i class="far fa-clock"></i>
            <template v-if="war.war.is_running">{{ __('messages.war.ends') }} @{{ war.war.ended_at | fromNow }}</template>
            <template v-else>{{ __('messages.war.starts') }} @{{ war.war.started_at | fromNow }}</template>
        </p>
        <p v-if="!war.may_fight" class="highlight-warning text-center mt-2 mb-0">{{ __('messages.war.too_late') }}</p>
        <div v-if="war.can_surrender" class="text-center mt-3">
            <button type="button" class="btn btn-sm btn-outline-danger" :disabled="isSubmitted" @click="surrender()">
                <i class="fas fa-flag"></i> {{ __('messages.war.surrender') }}
            </button>
        </div>
    </div>
    <div v-if="war.war && war.war.fighters.length" class="modal-body separator">
        <h5>{{ __('messages.war.fighters') }}</h5>
        <div v-for="fighter in war.war.fighters" :key="fighter.username" class="alliance-item">
            <a href="#" :class="fighter.is_own_side ? 'highlight-success' : 'highlight-danger'" @click.prevent="openUser(fighter.username)">@{{ fighter.username }}</a>
            <span>@{{ fighter.points | number }} {{ __('messages.war.points') }}</span>
        </div>
    </div>

    <div v-if="!war.is_enabled && !war.war" class="modal-body">
        <p class="mb-0">{{ __('messages.war.disabled') }}</p>
    </div>
    <div v-else class="modal-body" :class="{separator: war.war}">
        <p>{{ __('messages.war.help', ['days' => config('game.war.days'), 'hours' => config('game.war.warning_hours')]) }}</p>
        <ul class="war-rules mb-0">
            <li>{{ __('messages.war.rule_points', ['win' => App\Game\WarManager::WIN, 'occupy' => App\Game\WarManager::OCCUPY]) }}</li>
            <li>{{ __('messages.war.rule_loot', ['rate' => config('game.war.loot_rate')]) }}</li>
            <li>{{ __('messages.war.rule_members') }}</li>
        </ul>
    </div>

    <div v-if="war.is_enabled && !war.war" class="modal-body separator">
        <p v-if="war.pause_until" class="mb-0">{{ __('messages.war.pause') }} @{{ war.pause_until | fromNow }}</p>
        <template v-else>
            <h5>{{ __('messages.war.targets') }}</h5>
            <p v-if="!war.can_declare" class="highlight-warning">{{ __('messages.war.no_officer') }}</p>
            <input type="search"
                   class="form-control mb-2"
                   maxlength="30"
                   aria-label="{{ __('messages.war.search') }}"
                   placeholder="{{ __('messages.war.search') }}"
                   v-model="warSearch"
                   @input="searchWarLater()">
            <p v-if="!war.targets.length" class="mb-0">{{ __('messages.war.no_targets') }}</p>
            <div v-for="target in war.targets" :key="target.id" class="alliance-item">
                <span>
                    <strong>@{{ target.name }}</strong>
                    <small>{{ __('messages.alliance.members') }}: @{{ target.member_count }}, {{ __('validation.attributes.experience') }}: @{{ target.experience | number }}</small>
                    <small v-if="target.obstacle" class="highlight-warning">@{{ target.obstacle }}</small>
                </span>
                <div v-if="war.can_declare && !target.obstacle" class="alliance-actions">
                    <button type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted" @click="declareWar(target)">
                        <i class="fas fa-fire"></i> {{ __('messages.war.declare') }}
                    </button>
                </div>
            </div>
        </template>
    </div>

    <div v-if="war.history.length" class="modal-body separator">
        <h5>{{ __('messages.war.history') }}</h5>
        <div v-for="item in war.history" :key="`history-${item.id}`" class="alliance-item">
            <span>
                <strong>@{{ item.enemy.name }}</strong>
                <small>@{{ item.own.points | number }} : @{{ item.enemy.points | number }}, @{{ item.finished_at | fromNow }}</small>
            </span>
            <span v-if="item.result === 'won'" class="highlight-success">{{ __('messages.war.won') }}</span>
            <span v-else-if="item.result === 'lost'" class="highlight-danger">{{ __('messages.war.lost') }}</span>
            <span v-else>{{ __('messages.war.draw') }}</span>
        </div>
    </div>
</template>
