<guide tour-url="{{ route('api_task_tour') }}"
       :texts='@json(trans('messages.task.guide'), JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP)' inline-template>
    <div v-if="isVisible" class="guide">
        <div v-if="ring" class="guide-ring" :style="ring"></div>
        <div class="guide-bar" :class="{'is-top': isTop}" role="status">
            <img class="art" src="{{ App\Game\NewsManager::image('campaign-funke') }}" alt="">
            <div class="guide-text">
                <small>{{ __('messages.task.introduction') }} @{{ number }}/@{{ data.tutorial.length }}<template v-if="step.key === 'tour' && canContinue && !step.is_claimable"> · @{{ tourIndex + 1 }}/@{{ tour().length }}</template></small>
                <p>@{{ text }}</p>
            </div>
            <button v-if="canContinue" type="button" class="btn btn-sm btn-success" @click="next()">
                {{ __('messages.task.guide.next') }}
            </button>
            <button v-else type="button" class="btn btn-sm btn-primary" title="{{ __('messages.task.guide.explain') }}" aria-label="{{ __('messages.task.guide.explain') }}" @click="explain()">
                <i class="fas fa-question"></i>
            </button>
        </div>
    </div>
</guide>
