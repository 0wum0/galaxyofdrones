<tutorial inline-template>
    <div v-if="step" class="tutorial" v-cloak>
        <a href="#" class="tutorial-step" :class="{claimable: step.is_claimable}" :title="`{{ __('messages.task.next') }}: ${step.title}`" @click.prevent="open()">
            <i class="fas" :class="step.is_claimable ? 'fa-gift' : 'fa-flag'"></i>
            <small>{{ __('messages.task.next') }}</small>
            <strong>@{{ step.title }}</strong>
        </a>
        <button v-if="step.is_claimable" type="button" class="btn btn-sm btn-success btn-block" @click="claim()">
            <i class="fas fa-gift"></i>
            {{ __('messages.task.claim') }}
        </button>
        <div v-else class="progress">
            <div class="progress-bar" :style="{width: progress}"></div>
        </div>
    </div>
</tutorial>
