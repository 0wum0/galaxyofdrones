<battle-view image-path="{{ asset('images') }}" background="{{ mix('images/battle-bg.webp') }}" :texts="{{ json_encode(__('messages.battle_view')) }}" inline-template>
    <transition name="celebration">
        <div v-if="battle"
             v-cloak
             class="battle-view"
             style="background-image: url('{{ mix('images/battle-bg.webp') }}')"
             role="dialog"
             aria-label="{{ __('messages.battle_view.title') }}">
            <canvas ref="canvas"></canvas>
            <div v-if="!isRecording" class="battle-view-head">
                <div v-for="(side, index) in sides" class="battle-view-side" :class="index ? 'is-foe' : 'is-own'">
                    <strong>@{{ side.name }}</strong>
                    <template v-if="index && battle.enemy">
                        <span>{{ __('messages.battle_view.health') }}: @{{ enemyHealth() | number }}</span>
                        <div class="battle-view-bar"><i :style="{width: enemyWidth()}"></i></div>
                    </template>
                    <template v-else>
                        <span>{{ __('messages.battle_view.drones') }}: @{{ side.current | number }}</span>
                        <div class="battle-view-bar"><i :style="{width: sideWidth(side)}"></i></div>
                    </template>
                </div>
            </div>
            <transition name="celebration">
                <div v-if="isFinished" class="battle-view-result" :class="isWon ? 'highlight-success' : 'highlight-danger'">
                    <h1 v-if="battle.result" class="is-result">@{{ battle.result }}</h1>
                    <h1 v-else-if="isWon">{{ __('messages.battle_view.won') }}</h1>
                    <h1 v-else>{{ __('messages.battle_view.lost') }}</h1>
                    <p>
                        <span v-for="(side, index) in sides" v-if="!index || !battle.enemy">
                            @{{ side.name }}: @{{ side.losses | number }} {{ __('messages.battle_view.losses') }}
                        </span>
                    </p>
                    <button type="button" class="btn btn-primary" @click="replay">
                        <i class="fas fa-redo"></i>
                        {{ __('messages.battle_view.replay') }}
                    </button>
                    <button v-if="battle.can_share" type="button" class="btn btn-success" @click="share">
                        <i class="fas fa-share-alt"></i>
                        {{ __('messages.referral.share') }}
                    </button>
                    <template v-if="film">
                        <button v-if="canSend()" type="button" class="btn btn-warning" @click="send">
                            <i class="fas fa-paper-plane"></i>
                            {{ __('messages.battle_view.send') }}
                        </button>
                        <button type="button" class="btn btn-warning" @click="save">
                            <i class="fas fa-download"></i>
                            {{ __('messages.battle_view.save') }}
                        </button>
                    </template>
                    <button v-else-if="canRecord && battle.can_share" type="button" class="btn btn-warning" @click="record">
                        <i class="fas fa-video"></i>
                        {{ __('messages.battle_view.record') }}
                    </button>
                    <p v-if="isRecordFailed" class="highlight-danger mt-2 mb-0" role="alert">{{ __('messages.battle_view.record_failed') }}</p>
                </div>
            </transition>
            <div v-if="isRecording" class="battle-view-foot is-recording">
                <span><i class="fas fa-circle"></i> {{ __('messages.battle_view.recording') }} <small>{{ __('messages.battle_view.record_help') }}</small></span>
                <div class="battle-view-bar"><i :style="{width: progress}"></i></div>
                <button type="button" class="btn btn-dark" @click="cancelRecording">{{ __('messages.battle_view.cancel') }}</button>
            </div>
            <div v-else class="battle-view-foot">
                <button type="button" class="btn btn-dark" title="{{ __('messages.battle_view.speed') }}" @click="faster">
                    <i class="fas fa-forward"></i>
                    @{{ speed }}×
                </button>
                <div class="battle-view-bar"><i :style="{width: progress}"></i></div>
                <button type="button" class="btn btn-dark" @click="close">
                    <i class="fas fa-times"></i>
                    {{ __('messages.battle_view.close') }}
                </button>
            </div>
        </div>
    </transition>
</battle-view>
