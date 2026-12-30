<campaign url="{{ route('api_campaign') }}"
          claim-url="{{ route('api_campaign_claim') }}"
          summon-url="{{ route('api_campaign_summon') }}"
          :attack-type="{{ App\Models\Movement::TYPE_ATTACK }}" inline-template>
    <div class="campaign modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.campaign.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="campaign-chapters">
                    <button v-for="item in data.chapters"
                            :key="item.number"
                            type="button"
                            :class="{active: item.number === number, locked: !item.is_open}"
                            :disabled="!item.is_open"
                            :title="item.is_open ? item.title : '{{ __('messages.campaign.locked') }}'"
                            :style="{backgroundImage: `url('${item.image}')`}"
                            @click="select(item)">
                        <i v-if="item.is_done" class="fas fa-check"></i>
                        <i v-else-if="!item.is_open" class="fas fa-lock"></i>
                        <span v-else>@{{ item.number }}</span>
                    </button>
                </div>
                <div class="art-banner campaign-banner" :style="{backgroundImage: `url('${chapter.image}')`}">
                    <p>
                        <small>{{ __('messages.campaign.chapter') }} @{{ chapter.number }}</small>
                        <strong>@{{ chapter.title }}</strong>
                    </p>
                </div>
                <div class="modal-body">
                    <p class="campaign-text">@{{ chapter.text }}</p>
                    <template v-if="!data.is_started">
                        <p>{{ __('messages.campaign.intro') }}</p>
                        <button type="button" class="btn btn-success btn-lg btn-block" :disabled="isSubmitted" @click="begin">
                            {{ __('messages.campaign.begin') }}
                        </button>
                    </template>
                    <p v-if="data.is_finished" class="highlight-success mb-0">
                        <i class="fas fa-trophy"></i> {{ __('messages.campaign.finished') }}
                    </p>
                    <p v-if="failure" class="highlight-danger mb-0" role="alert">
                        <span v-if="failure === true">{{ __('messages.campaign.failed') }}</span>
                        <span v-else>@{{ failure }}</span>
                    </p>
                </div>
                <div v-for="step in steps" :key="`${number}-${step.number}`" class="modal-body separator tile">
                    <div class="campaign-step">
                        <h5 :class="{'highlight-success': !step.is_current}">
                            <i class="fas" :class="step.is_current ? 'fa-flag' : 'fa-check'"></i>
                            @{{ step.title }}
                        </h5>
                        <button v-if="canSpeak()" type="button" class="btn btn-sm btn-primary" @click="isSpeaking ? silence() : speak(step)">
                            <i class="fas" :class="isSpeaking ? 'fa-stop' : 'fa-volume-up'"></i>
                            <span v-if="isSpeaking">{{ __('messages.campaign.stop') }}</span>
                            <span v-else>{{ __('messages.campaign.read') }}</span>
                        </button>
                    </div>
                    <div v-for="(line, index) in step.lines" :key="index" class="campaign-line" :class="`campaign-${line.figure}`">
                        <img :src="line.image" alt="">
                        <div>
                            <strong>@{{ line.name }}</strong>
                            <p>@{{ line.text }}</p>
                        </div>
                    </div>
                    <template v-if="step.is_current">
                        <div v-if="step.place === 'boss' && !step.is_claimable" class="campaign-boss">
                            <img :src="chapter.boss.image" alt="">
                            <div v-if="data.boss">
                                <strong>@{{ data.boss.name }}</strong>
                                @include('partials.enemy-health', ['enemy' => 'data.boss'])
                                <p>
                                    {{ __('messages.campaign.reward') }}:
                                    @include('partials.reward', ['reward' => 'data.boss.reward'])
                                </p>
                                <button type="button" class="btn btn-danger" @click="attack">{{ __('messages.movement.attack') }}</button>
                                <button type="button" class="btn btn-primary" @click="showBoss">{{ __('messages.enemy.show') }}</button>
                            </div>
                            <div v-else>
                                <strong>@{{ chapter.boss.name }}</strong>
                                <p>{{ __('messages.campaign.again') }}</p>
                                <button type="button" class="btn btn-danger" :disabled="isSubmitted" @click="summon">
                                    <i class="fas fa-crosshairs"></i> {{ __('messages.campaign.summon') }}
                                </button>
                            </div>
                        </div>
                        <template v-else>
                            <div class="progress">
                                <div class="progress-bar" :class="{'bg-success': step.is_claimable}" :style="{width: `${step.count / step.target * 100}%`}"></div>
                            </div>
                            <div class="campaign-foot">
                                <span>
                                    @{{ step.count }} / @{{ step.target }} ·
                                    {{ __('messages.campaign.reward') }}:
                                    @include('partials.reward', ['reward' => 'step.reward'])
                                </span>
                                <button v-if="step.is_claimable" type="button" class="btn btn-success" :disabled="isSubmitted" @click="claim">
                                    <i class="fas fa-gift"></i> {{ __('messages.campaign.claim') }}
                                </button>
                                <button v-else type="button" class="btn btn-primary" @click="show(step)">
                                    {{ __('messages.campaign.show') }}
                                </button>
                            </div>
                        </template>
                    </template>
                </div>
            </div>
        </div>
    </div>
</campaign>
