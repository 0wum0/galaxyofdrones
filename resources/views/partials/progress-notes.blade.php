<progress-notes url="{{ route('api_progress') }}" inline-template>
    <div v-if="data.builds.length || data.researches.length" class="progress-notes" v-cloak>
        <section v-if="data.builds.length">
            <h6><i class="fas fa-hammer"></i> {{ __('messages.progress.builds') }} (@{{ data.builds.length }})</h6>
            <a v-for="build in shown(data.builds)" :key="build.id" href="#" :title="`${build.name} ${build.level}: ${build.planet}`" @click.prevent="openBuild(build)">
                <span class="note-art"><span class="item item-sm" :class="{id: build.building_id} | item('building')"></span></span>
                <strong>@{{ build.name }} <span class="note-level">@{{ build.level }}</span></strong>
                <small>@{{ build.planet }}</small>
                <small v-if="build.endsAt" class="note-timer">
                    @{{ secondsUntil(build.endsAt) | timer }}
                    <span v-if="build.queue_count" title="{{ __('messages.queue.title') }}">+@{{ build.queue_count }} <i class="fas fa-layer-group"></i></span>
                </small>
                <small v-else class="note-timer">{{ __('messages.progress.waiting') }}</small>
                <b class="note-time">@{{ shortTime(build) }}</b>
            </a>
        </section>
        <section v-if="data.researches.length">
            <h6><i class="fas fa-flask"></i> {{ __('messages.progress.researches') }} (@{{ data.researches.length }})</h6>
            <a v-for="research in shown(data.researches)" :key="research.id" href="#" :title="research.name" @click.prevent="openResearch(research)">
                <span class="note-art">
                    <img v-if="research.image" :src="research.image" alt="">
                    <span v-else class="item item-sm" :class="{id: research.item_id} | item(research.type)"></span>
                </span>
                <strong>@{{ research.name }} <span v-if="research.level" class="note-level">@{{ research.level }}</span></strong>
                <small class="note-timer">@{{ secondsUntil(research.endsAt) | timer }}</small>
                <b class="note-time">@{{ shortTime(research) }}</b>
            </a>
        </section>
        <button v-if="hiddenCount" type="button" class="btn btn-sm btn-link btn-block" @click="isExpanded = !isExpanded">
            <template v-if="isExpanded">{{ __('messages.progress.less') }}</template>
            <template v-else>{{ __('messages.progress.more') }} (@{{ hiddenCount }})</template>
        </button>
    </div>
</progress-notes>
