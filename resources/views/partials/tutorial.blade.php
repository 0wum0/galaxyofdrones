<tutorial inline-template>
    <div v-if="step" class="tutorial" v-cloak>
        <a href="#" class="tutorial-step" @click.prevent="open()">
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
