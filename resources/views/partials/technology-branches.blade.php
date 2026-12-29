<div class="technology-branches">
    <div v-for="(branch, index) in {{ $branches }}" :key="index" class="technology-branch">
        <div v-for="item in branch"
             :key="item.type"
             class="technology-item"
             :class="{locked: !item.level && !item.is_available, running: isRunning(item), done: item.level >= item.max_level}">
            <div class="technology-head">
                <img class="art" :class="{'art-muted': !item.level && !item.is_available}" :src="item.image" alt="" loading="lazy">
                <div>
                    <strong>@{{ item.name }}</strong>
                    <span class="technology-dots" role="img" :aria-label="`{{ __('validation.attributes.level') }} ${item.level} / ${item.max_level}`">
                        <i v-for="level in item.max_level" :key="level" class="fa-circle" :class="level > item.level ? 'far' : 'fas highlight-warning'"></i>
                    </span>
                </div>
            </div>
            <small v-if="item.effect" class="highlight-success">@{{ item.effect }}</small>
            <small v-if="item.next_effect">{{ __('messages.technology.next') }}: @{{ item.next_effect }}</small>
            <template v-if="isRunning(item)">
                <strong class="technology-action">@{{ remaining | timer }}</strong>
                @include('partials.speedup', ['type' => "'technology'", 'id' => 'item.type'])
                <button type="button" class="btn btn-sm btn-danger" :disabled="isSubmitted || remaining < 1" @click="cancel()">
                    {{ __('messages.technology.cancel') }}
                </button>
            </template>
            <template v-else-if="item.next_effect">
                <small class="technology-action">
                    <span :class="{'highlight-danger': energy < item.cost}"><i class="fas fa-fw fa-bolt"></i> @{{ item.cost | number }}</span>
                    <span><i class="fas fa-fw fa-clock"></i> @{{ item.time | timer }}</span>
                </small>
                <small v-if="item.requirement" class="highlight-warning"><i class="fas fa-fw fa-lock"></i> @{{ item.requirement }}</small>
                <button v-else-if="item.is_available" type="button" class="btn btn-sm btn-success" :disabled="!canResearch(item)" @click="research(item)">
                    {{ __('messages.research.singular') }}
                </button>
            </template>
            <small v-else class="technology-action highlight-success"><i class="fas fa-fw fa-check"></i> {{ __('messages.technology.done') }}</small>
        </div>
    </div>
</div>
