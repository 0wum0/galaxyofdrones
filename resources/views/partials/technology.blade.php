<technology :is-enabled="isEnabled && isSelectedTab('technology')"
            url="{{ route('api_technology') }}"
            store-url="{{ str_replace('/x', '/__type__', route('api_technology_store', 'x')) }}"
            path-url="{{ route('api_technology_path') }}"
            :translations="{{ json_encode([
                'choose' => __('messages.technology.confirm_choose', ['count' => config('game.technology.change_cost')]),
                'change' => __('messages.technology.confirm_change', ['count' => config('game.technology.change_cost')]),
                'confirm' => __('messages.technology.choose'),
                'cancel' => __('messages.technology.cancel'),
            ]) }}" inline-template>
    <div v-if="isEnabled && data" class="technology">
        <div class="modal-body separator">
            <p v-if="!data.is_enabled" class="highlight-warning">{{ __('messages.technology.disabled') }}</p>
            <p class="mb-0">{{ __('messages.technology.description') }}</p>
            <p v-if="isFailed" class="highlight-danger mt-3 mb-0" role="alert">{{ __('messages.technology.failed') }}</p>
            <p v-if="data.running" class="highlight-warning mt-3 mb-0">
                <i class="fas fa-flask"></i>
                @{{ data.running.name }}, {{ __('validation.attributes.level') }} @{{ data.running.level }}: @{{ remaining | timer }}
            </p>
        </div>
        <div class="modal-body separator">
            <h5>{{ __('messages.technology.basics') }}</h5>
            @include('partials.technology-branches', ['branches' => 'data.basics'])
        </div>
        <div v-if="chosenPath" class="modal-body separator">
            <h5><i class="fas" :class="chosenPath.icon"></i> {{ __('messages.technology.path') }}: @{{ chosenPath.name }}</h5>
            @include('partials.technology-branches', ['branches' => 'chosenPath.branches'])
        </div>
        <div class="modal-body separator">
            <h5 v-if="data.path">{{ __('messages.technology.change') }}</h5>
            <h5 v-else>{{ __('messages.technology.choose') }}</h5>
            <template v-if="!data.can_choose">
                <p class="mb-1">{{ __('messages.technology.locked') }}</p>
                <div class="progress technology-progress">
                    <div class="progress-bar" :style="{width: `${Math.min(100, (data.level / data.path_level) * 100)}%`}"></div>
                </div>
                <small>@{{ data.level }} / @{{ data.path_level }}</small>
            </template>
            <p v-else-if="data.path">{{ __('messages.technology.change_description', ['count' => config('game.technology.change_cost')]) }}</p>
            <div class="technology-paths">
                <div v-for="path in data.paths" :key="path.key" class="technology-item technology-path" :class="{done: path.key === data.path}">
                    <img :src="path.image" alt="" loading="lazy">
                    <div class="technology-head">
                        <i class="fas fa-fw technology-icon" :class="path.icon"></i>
                        <strong>@{{ path.name }}</strong>
                    </div>
                    <p>@{{ path.description }}</p>
                    <ul class="technology-list">
                        <template v-for="branch in path.branches">
                            <li v-for="item in branch" :key="item.type"><img class="art art-sm" :src="item.image" alt="" loading="lazy"> @{{ item.name }}</li>
                        </template>
                    </ul>
                    <small v-if="path.key === data.path" class="technology-action highlight-success">
                        <i class="fas fa-check"></i> {{ __('messages.technology.chosen') }}
                    </small>
                    <button v-else type="button" class="btn btn-sm btn-primary technology-action" :disabled="!canChoose(path)" @click="choose(path)">
                        {{ __('messages.technology.choose') }}
                        <template v-if="data.change_cost">(@{{ data.change_cost }} {{ __('messages.solarion.name') }})</template>
                    </button>
                </div>
            </div>
        </div>
    </div>
</technology>
