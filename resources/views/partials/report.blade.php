<report url="{{ route('api_report') }}" inline-template>
    <div class="modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.report.title') }}: @{{ name }}</h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="art-banner art-banner-square">
                    <img src="{{ App\Game\NewsManager::image('report') }}" alt="">
                    <p>{{ __('messages.report.description') }}</p>
                </div>
                <div v-if="isDone" class="modal-body separator">
                    <p class="highlight-success mb-0" role="status">
                        <i class="fas fa-check"></i>
                        {{ __('messages.report.done') }}
                    </p>
                </div>
                <form v-else method="post" @submit.prevent="submit()">
                    <div class="modal-body separator">
                        <div class="form-group">
                            <label class="required" for="report-reason">{{ __('messages.report.reason') }}</label>
                            <select id="report-reason" class="form-control form-control-lg" v-model="form.reason" required>
                                <option value="" disabled>{{ __('messages.report.choose') }}</option>
                                @foreach (App\Models\Report::REASONS as $reason)
                                    <option value="{{ $reason }}">{{ __("messages.report.reasons.{$reason}") }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label for="report-text">{{ __('messages.report.text') }}</label>
                            <textarea id="report-text"
                                      class="form-control form-control-lg"
                                      rows="3"
                                      maxlength="1000"
                                      v-model="form.text"></textarea>
                        </div>
                        <p v-if="hasError('reason') || isFailed" class="highlight-danger mb-0 mt-3" role="alert">
                            <template v-if="hasError('reason')">@{{ error('reason') }}</template>
                            <template v-else>{{ __('messages.report.failed') }}</template>
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-danger btn-lg btn-block" type="submit" :disabled="isSubmitted || !form.reason">
                            {{ __('messages.report.submit') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</report>
