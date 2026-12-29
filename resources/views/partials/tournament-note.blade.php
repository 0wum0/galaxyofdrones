<tournament-note inline-template>
    <div v-if="tournament" class="galaxy-event tournament-note" :class="{claimable: tournament.is_claimable}" v-cloak>
        <a href="#" :title="`{{ __('messages.tournament.title') }}: ${tournament.name}`" @click.prevent="open()">
            <img class="art art-sm" src="{{ App\Game\NewsManager::image('cup-1') }}" alt="">
            <strong>@{{ tournament.name }}</strong>
            <small>
                <template v-if="tournament.place">{{ __('messages.rank.place') }} @{{ tournament.place }} · @{{ tournament.points | number }} {{ __('messages.tournament.points') }}</template>
                <template v-else>{{ __('messages.tournament.ends') }} @{{ tournament.ended_at | fromNow }}</template>
            </small>
        </a>
    </div>
</tournament-note>
