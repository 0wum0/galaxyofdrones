@php
    use App\Game\NewsManager;
@endphp
<referral url="{{ route('api_referral') }}"
          claim-url="{{ str_replace('/0', '/__friend__', route('api_referral_claim', 0)) }}" inline-template>
    <div class="referral modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.referral.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-invite') }}')">
                    <p>{{ __('messages.referral.banner') }}</p>
                </div>
                <div class="modal-body separator">
                    <p>{{ __('messages.referral.help') }}</p>
                    <label for="referral-link">{{ __('messages.referral.link') }}</label>
                    <div class="input-group">
                        <input id="referral-link" ref="link" class="form-control" type="text" :value="data.link" readonly>
                        <div class="input-group-append">
                            <button type="button" class="btn" :class="isCopied ? 'btn-success' : 'btn-primary'" @click="copy()">
                                <i class="fas" :class="isCopied ? 'fa-check' : 'fa-copy'"></i>
                                <template v-if="isCopied">{{ __('messages.referral.copied') }}</template>
                                <template v-else>{{ __('messages.referral.copy') }}</template>
                            </button>
                        </div>
                    </div>
                    <div class="referral-buttons">
                        <button v-if="canShare" type="button" class="btn btn-primary" @click="share()">
                            <i class="fas fa-share-alt"></i> {{ __('messages.referral.share') }}
                        </button>
                        <a class="btn btn-success" :href="data.whatsapp" target="_blank" rel="noopener noreferrer">
                            <i class="fab fa-whatsapp"></i> WhatsApp
                        </a>
                        <a class="btn btn-secondary" :href="data.mail">
                            <i class="fas fa-envelope"></i> {{ __('messages.referral.mail') }}
                        </a>
                    </div>
                </div>
                <div class="modal-body separator task-item">
                    <img class="art" src="{{ NewsManager::image('invite-gift') }}" alt="">
                    <div class="task-text">
                        <strong>{{ __('messages.referral.gift') }}</strong>
                        @include('partials.reward', ['reward' => 'data.gift'])
                        <strong class="d-block mt-2">{{ __('messages.referral.rewards') }}</strong>
                        <div v-for="milestone in data.milestones" :key="milestone.level">
                            {{ __('messages.referral.at_level') }} @{{ milestone.level }}:
                            @include('partials.reward', ['reward' => 'milestone.reward'])
                        </div>
                    </div>
                </div>
                <div class="modal-body separator">
                    <h5 class="mb-0">{{ __('messages.referral.friends') }} (@{{ data.count }} / @{{ data.limit }})</h5>
                    <p v-if="!data.friends.length" class="mt-2 mb-0">{{ __('messages.referral.empty') }}</p>
                    <p v-if="data.count >= data.limit" class="mt-2 mb-0">{{ __('messages.referral.full') }}</p>
                    <p v-if="isFailed" class="highlight-danger mt-2 mb-0" role="alert">{{ __('messages.task.failed') }}</p>
                </div>
                <div v-for="friend in data.friends" :key="friend.id" class="modal-body separator task-item">
                    <img class="art" :src="friend.avatar" alt="">
                    <div class="task-text">
                        <template v-if="friend.is_started">
                            <a href="#" @click.prevent="openProfile(friend)"><strong>@{{ friend.username }}</strong></a>
                            <p class="mb-1">{{ __('messages.referral.level') }} @{{ friend.level }}</p>
                        </template>
                        <template v-else>
                            <strong>@{{ friend.username }}</strong>
                            <p class="mb-1">{{ __('messages.referral.waiting') }}</p>
                        </template>
                        <span v-for="(milestone, index) in data.milestones"
                              :key="milestone.level"
                              class="referral-step"
                              :class="{'highlight-success': index < friend.claimed, 'highlight-warning': index >= friend.claimed && index < friend.reached}">
                            <i class="fas" :class="index < friend.claimed ? 'fa-check' : (index < friend.reached ? 'fa-gift' : 'fa-lock')"></i>
                            {{ __('messages.referral.level') }} @{{ milestone.level }}
                        </span>
                    </div>
                    <button v-if="friend.is_claimable" type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="claim(friend)">
                        {{ __('messages.task.claim') }}
                    </button>
                    <button v-else-if="friend.is_started" type="button" class="btn btn-sm btn-primary" title="{{ __('messages.referral.write') }}" @click="openMessage(friend)">
                        <i class="fas fa-envelope"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</referral>
