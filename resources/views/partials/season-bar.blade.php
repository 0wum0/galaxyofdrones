@if ($season = App\Support\Universe::season())
    <season-bar inline-template>
        <div class="season-bar">
            <a href="#" title="{{ __('messages.season.title', ['number' => $season->number]) }}" @click.prevent="open()">
                <img class="art art-sm" src="{{ App\Game\NewsManager::image('achievement-season') }}" alt="">
                <strong>{{ __('messages.season.title', ['number' => $season->number]) }}</strong>
                <small>{{ __('messages.season.ends') }} @{{ '{!! $season->ended_at->toDateTimeString() !!}' | fromNow }}</small>
            </a>
            <button type="button" class="btn btn-sm btn-primary btn-block" @click="leave()">
                {{ __('messages.season.leave') }}
            </button>
        </div>
    </season-bar>
@endif
