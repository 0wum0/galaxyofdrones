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
    <div v-else-if="campaign" class="tutorial" v-cloak>
        <a href="#" class="tutorial-step" :class="{claimable: campaign.is_claimable || !campaign.is_started}" @click.prevent="openCampaign()">
            <i class="fas" :class="campaign.is_claimable ? 'fa-gift' : 'fa-book-open'"></i>
            <template v-if="campaign.is_started">
                <small>{{ __('messages.campaign.next') }}: @{{ campaign.chapter_title }}</small>
                <strong>@{{ campaign.title }}</strong>
            </template>
            <template v-else>
                <small>{{ __('messages.campaign.start') }}</small>
                <strong>@{{ campaign.chapter_title }}</strong>
            </template>
        </a>
        <div v-if="campaign.is_started" class="progress">
            <div class="progress-bar" :class="{'bg-success': campaign.is_claimable}" :style="{width: campaignProgress}"></div>
        </div>
    </div>
</tutorial>
