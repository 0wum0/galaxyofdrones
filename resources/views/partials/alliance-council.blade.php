@php use App\Game\NewsManager; @endphp
<template v-if="alliance && isSelectedTab('council') && council">
    <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-council') }}')">
        <p>{{ __('messages.council.banner') }}</p>
    </div>
    <div class="modal-body">
        <p v-if="!council.is_enabled" class="mb-0">{{ __('messages.council.disabled') }}</p>
        <template v-else>
            <p>{{ __('messages.council.help') }}</p>
            <p v-if="council.weight" class="mb-0 highlight-success">{{ __('messages.council.weight') }}: @{{ council.weight }}</p>
            <p v-else class="mb-0 highlight-warning">{{ __('messages.council.no_seat', ['count' => config('game.council.min_members')]) }}</p>
        </template>
    </div>
    <template v-if="council.is_enabled">
        <div class="modal-body separator">
            <h5 v-if="council.is_voting">{{ __('messages.council.voting') }}</h5>
            <h5 v-else-if="council.law">{{ __('messages.council.decided') }}</h5>
            <p v-else class="mb-0">{{ __('messages.council.empty') }}</p>
            <p v-if="council.ended_at" class="mb-0">
                <i class="far fa-clock"></i> {{ __('messages.event.ends') }} @{{ council.ended_at | fromNow }}
                <template v-if="council.is_voting && council.weight && !council.can_vote"><br>{{ __('messages.council.no_officer') }}</template>
            </p>
        </div>
        <div v-for="law in council.laws" :key="law.key" class="modal-body separator tile task-item">
            <img class="art" :class="{'art-muted': council.law && council.law !== law.key}" :src="law.image" alt="">
            <div class="task-text">
                <strong>@{{ law.name }}</strong>
                <p class="mb-1">@{{ law.description }}</p>
                <small>
                    {{ __('messages.council.votes') }}: @{{ law.votes }}
                    <template v-if="law.alliances.length">(@{{ law.alliances.join(', ') }})</template>
                </small>
            </div>
            <span v-if="council.law === law.key" class="highlight-success"><i class="fas fa-gavel"></i> {{ __('messages.council.active') }}</span>
            <span v-else-if="council.is_voting && law.is_own" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.council.own') }}</span>
            <button v-else-if="council.can_vote" type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="vote(law)">
                {{ __('messages.council.vote') }}
            </button>
        </div>
    </template>
</template>
