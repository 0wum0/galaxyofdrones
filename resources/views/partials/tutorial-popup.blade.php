<tutorial-popup inline-template>
    <div class="tutorial-popup modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div v-if="step" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.task.introduction') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-tutorial') }}')">
                    <p>{{ __('messages.task.popup_banner') }}</p>
                </div>
                <div class="modal-body">
                    <small class="highlight-success" v-text="`{{ __('messages.task.step', ['step' => '${index + 1}', 'count' => '${data.tutorial.length}']) }}`"></small>
                    <h5>@{{ step.title }}</h5>
                    <p>@{{ step.description }}</p>
                    <div class="progress mb-2">
                        <div class="progress-bar" :class="{'bg-success': step.is_claimable}" :style="{width: progress}"></div>
                    </div>
                    @include('partials.reward', ['reward' => 'step.reward'])
                    <div class="tutorial-buttons">
                        <button v-if="step.is_claimable" type="button" class="btn btn-success" :disabled="isSubmitted" @click="claim()">
                            <i class="fas fa-gift"></i>
                            {{ __('messages.task.claim') }}
                        </button>
                        <button v-else type="button" class="btn btn-success" @click="show()">
                            {{ __('messages.task.show') }}
                        </button>
                        <button type="button" class="btn btn-primary" data-dismiss="modal">
                            {{ __('messages.task.later') }}
                        </button>
                    </div>
                    <small>{{ __('messages.task.popup_help') }}</small>
                </div>
            </div>
        </div>
    </div>
</tutorial-popup>
