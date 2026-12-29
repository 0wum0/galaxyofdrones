<unit-progress inline-template>
    <div class="unit-progress modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div v-if="unit" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">@{{ unit.name }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="unit-progress-head">
                        <span class="item item-sm" :class="unit | item('unit')"></span>
                        <div class="attribute">
                            <h6>{{ __('messages.progress.available') }}</h6>
                            <h5>@{{ unit.quantity | number }}</h5>
                        </div>
                        <div class="attribute">
                            <h6>{{ __('messages.progress.running') }}</h6>
                            <h5 class="highlight-success">+@{{ runningCount | number }}</h5>
                        </div>
                        <div v-if="waitingCount" class="attribute">
                            <h6>{{ __('messages.progress.queued') }}</h6>
                            <h5 class="highlight-warning">+@{{ waitingCount | number }}</h5>
                        </div>
                    </div>
                    <p v-if="!items.length" class="mb-0">{{ __('messages.progress.idle') }}</p>
                    <ul class="unit-progress-list">
                        <li v-for="training in running" :key="training.id">
                            <div class="unit-progress-time">
                                <i class="far fa-clock"></i>
                                <strong>@{{ secondsUntil(training.endsAt) | timer }}</strong>
                                <small>{{ __('messages.progress.remaining') }}</small>
                            </div>
                            <p>
                                <strong>@{{ training.quantity | number }} x @{{ unit.name }}</strong><br>
                                {{ __('messages.progress.ends') }}: @{{ endTime(training.endsAt) }}
                            </p>
                            <button type="button" class="btn btn-sm btn-primary" @click="openBuilding(training)">
                                {{ __('messages.progress.factory') }}
                            </button>
                        </li>
                        <li v-for="training in waiting" :key="training.id">
                            <div class="unit-progress-time highlight-warning">
                                <i class="fas fa-hourglass-half"></i>
                                <small>{{ __('messages.queue.title') }}</small>
                            </div>
                            <p>
                                <strong>@{{ training.quantity | number }} x @{{ unit.name }}</strong><br>
                                {{ __('messages.progress.later') }}
                            </p>
                            <button type="button" class="btn btn-sm btn-primary" @click="openBuilding(training)">
                                {{ __('messages.progress.factory') }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</unit-progress>
