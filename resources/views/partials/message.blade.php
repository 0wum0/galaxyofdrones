<message url="{{ route('api_message_store') }}"
         recipient-url="{{ route('api_message_recipient') }}"
         conversation-url="{{ route('api_message_conversation', '__user__') }}" inline-template>
    <div class="setting modal fade" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="btn btn-sm btn-outline-primary forum-back" title="{{ __('messages.mail.back') }}" @click="openMailbox()">
                        <i class="fas fa-arrow-left"></i><span class="sr-only">{{ __('messages.mail.back') }}</span>
                    </button>
                    <h5 class="modal-title">
                        <template v-if="form.recipient">@{{ form.recipient }}</template>
                        <template v-else>{{ __('messages.message.new') }}</template>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <form method="post" @submit.prevent="submit()">
                    <div class="modal-body">
                        <div v-if="isNew" class="form-group">
                            <label class="required" for="recipient">
                                {{ __('validation.attributes.recipient') }}
                            </label>
                            <input id="recipient"
                                   class="form-control form-control-lg"
                                   type="search"
                                   autocomplete="off"
                                   maxlength="20"
                                   placeholder="{{ __('messages.message.to') }}"
                                   @input="search($event.target.value)"
                                   @keydown.enter.prevent="recipients.length && choose(recipients[0])">
                            <div class="message-recipients">
                                <button v-for="recipient in recipients"
                                        :key="recipient"
                                        type="button"
                                        class="btn btn-sm btn-outline-primary"
                                        @click="choose(recipient)">
                                    @{{ recipient }}
                                </button>
                                <span v-if="hasSearched && !recipients.length">
                                    {{ __('messages.message.no_player') }}
                                </span>
                            </div>
                        </div>
                        <div v-else ref="conversation" class="message-conversation" tabindex="0">
                            <button v-if="page < lastPage" type="button" class="btn btn-sm btn-link btn-block" @click="fetchMessages(page + 1)">
                                {{ __('messages.message.older') }}
                            </button>
                            <p v-if="isLoaded && !messages.length" class="text-center">
                                {{ __('messages.message.start') }}
                            </p>
                            <div v-for="item in messages" :key="item.id" class="message-bubble" :class="{own: item.is_own}">
                                <div class="message-content">@{{ item.message }}</div>
                                <small>@{{ item.created_at | fromNow }}</small>
                                <button v-if="!item.is_own" type="button" class="report-link" title="{{ __('messages.report.title') }}" @click="report(item)">
                                    <i class="fas fa-flag"></i><span class="sr-only">{{ __('messages.report.title') }}</span>
                                </button>
                            </div>
                        </div>
                        <p v-if="hasError('recipient') || isFailed" class="highlight-danger" role="alert">
                            <template v-if="hasError('recipient')">@{{ error('recipient') }}</template>
                            <template v-else>{{ __('messages.message.failed') }}</template>
                        </p>
                        <div class="form-group" :class="{'has-error': hasError('message')}">
                            <label class="required" for="message">
                                {{ __('validation.attributes.message') }}
                            </label>
                            <textarea id="message"
                                      class="form-control form-control-lg"
                                      :class="{'is-invalid': hasError('message')}"
                                      name="message"
                                      rows="3"
                                      maxlength="5000"
                                      v-model="form.message"
                                      placeholder="{{ __('validation.attributes.message') }}" required></textarea>
                            <span v-if="hasError('message')" class="invalid-feedback">
                                @{{ error('message') }}
                            </span>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-primary btn-lg btn-block" type="submit" :disabled="!form.recipient || isSubmitted">
                            {{ __('messages.message.send') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</message>
