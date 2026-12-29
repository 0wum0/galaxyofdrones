@if (auth()->user()?->isTeamAdmin())
    <watch-alert inline-template>
        <div class="watch-alerts" aria-live="polite">
            <div v-for="item in items" :key="item.key" class="watch-alert">
                <img class="art" src="{{ App\Game\NewsManager::image('watch') }}" alt="">
                <div>
                    <strong>@{{ item.username }}</strong> {{ __('messages.watch.toast') }}
                    <small>@{{ item.score }} {{ __('messages.watch.points') }}</small>
                </div>
                <button type="button" class="btn btn-sm btn-danger" @click="open(item)">{{ __('messages.watch.look') }}</button>
                <button type="button" class="close" aria-label="{{ __('messages.battle_view.close') }}" @click="close(item)">&times;</button>
            </div>
        </div>
    </watch-alert>
@endif
