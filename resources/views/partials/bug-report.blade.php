@php
    use App\Game\NewsManager;

    $texts = [
        'title' => __('messages.bug.title'), 'failed' => __('messages.forum.failed'),
        'taking' => __('messages.bug.taking'),
        'yes' => __('messages.alliance.yes'), 'no' => __('messages.bug.no'),
    ];
@endphp
<bug-report url="{{ route('api_ticket') }}" :texts="{{ json_encode($texts) }}" inline-template>
    <div class="bug-report modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.bug.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-bug') }}')">
                    <p>{{ __('messages.bug.banner') }}</p>
                </div>
                <div v-if="isSent" class="modal-body text-center" role="status">
                    <h4 class="highlight-success"><i class="fas fa-check-circle"></i> {{ __('messages.bug.sent') }}</h4>
                    <p class="mb-0">{{ __('messages.bug.sent_help') }}</p>
                </div>
                <form v-else @submit.prevent="send()">
                    <div class="modal-body">
                        <label class="required" for="bug-body">{{ __('messages.bug.body') }}</label>
                        <textarea id="bug-body" class="form-control" rows="3" minlength="5" maxlength="4000" required v-model="body" placeholder="{{ __('messages.bug.placeholder') }}"></textarea>
                        <div class="bug-extras">
                            <div>
                                <p v-if="!picture">{{ __('messages.bug.no_picture') }}</p>
                                <template v-else>
                                    <div class="custom-control custom-checkbox">
                                        <input id="bug-picture" type="checkbox" class="custom-control-input" v-model="hasPicture">
                                        <label class="custom-control-label" for="bug-picture">{{ __('messages.bug.picture') }}</label>
                                    </div>
                                    <img class="bug-picture" :class="{'is-off': !hasPicture}" :src="preview" alt="">
                                </template>
                                <label class="btn btn-sm btn-outline-primary mt-2 mb-0">
                                    <i class="fas fa-image"></i> {{ __('messages.bug.own_picture') }}
                                    <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" @change="choosePicture($event)">
                                </label>
                            </div>
                            <details class="bug-device">
                                <summary>{{ __('messages.bug.device') }}</summary>
                                <small>{{ __('messages.bug.device_help') }}</small>
                                <dl>
                                    @foreach (trans('messages.bug.fields') as $key => $text)
                                        <template v-if="device.{{ $key }}"><dt>{{ $text }}</dt><dd>@{{ device.{!! $key !!} }}</dd></template>
                                    @endforeach
                                </dl>
                            </details>
                        </div>
                        <small><i class="fas fa-lock"></i> {{ __('messages.bug.privacy') }} {{ __('messages.ticket.body_help') }}</small>
                        <p v-if="error" class="highlight-danger mb-0 mt-2" role="alert">@{{ error }}</p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-success btn-lg btn-block" :disabled="isSubmitted">{{ __('messages.bug.send') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</bug-report>
