<house-ad inline-template>
    <div v-if="ad" class="house-ad" role="dialog" aria-modal="true" :aria-label="ad.title">
        <div ref="box" class="house-ad-box" tabindex="-1" :style="{ backgroundColor: ad.color }">
            <div class="house-ad-bar">
                <span class="house-ad-label">{{ __('messages.ad.label') }}</span>
                <button type="button" class="house-ad-skip" @click="close()">
                    <span v-if="remaining">{{ __('messages.ad.skip') }}</span>
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div v-if="hasVideo" class="house-ad-video">
                <video ref="video" :src="ad.video" :poster="ad.image" :muted.prop="isMuted" playsinline preload="auto" disablepictureinpicture
                       @timeupdate="tickVideo()" @ended="remaining = 0" v-on:error="showImage()"></video>
                <button type="button" :aria-label="isMuted ? '{{ __('messages.ad.unmute') }}' : '{{ __('messages.ad.mute') }}'" @click="toggleSound()">
                    <i class="fas" :class="isMuted ? 'fa-volume-mute' : 'fa-volume-up'"></i>
                    <span v-if="isMuted">{{ __('messages.ad.unmute') }}</span>
                </button>
            </div>
            <img v-else class="house-ad-image" :src="ad.image" alt="">
            <div class="house-ad-text">
                <p class="house-ad-name" aria-hidden="true">@{{ ad.name }}<i></i></p>
                <h2>@{{ ad.title }}</h2>
                <p>@{{ ad.text }}</p>
                <div class="house-ad-buttons">
                    <a :href="ad.url" target="_blank" rel="noopener noreferrer sponsored" @click="click()">@{{ ad.button }} <i class="fas fa-external-link-alt"></i></a>
                    <button type="button" :disabled="remaining > 0" @click="close()">
                        <template v-if="remaining"><i class="far fa-clock"></i> {{ __('messages.ad.wait') }} @{{ remaining }}</template>
                        <template v-else><i class="fas fa-gift"></i> {{ __('messages.ad.collect') }}</template>
                    </button>
                </div>
            </div>
            <div class="house-ad-time"><span :style="{ width: `${100 - (remaining / ad.seconds) * 100}%` }"></span></div>
        </div>
    </div>
</house-ad>
