<faq :areas="{{ json_encode(app(App\Game\FaqManager::class)->areas()) }}" inline-template>
    <div class="faq modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="isEnabled" class="modal-content">
                <div class="modal-header">
                    <button v-if="area" type="button" class="btn btn-sm btn-outline-primary forum-back" @click="select()">
                        <i class="fas fa-arrow-left"></i><span class="sr-only">{{ __('faq.back') }}</span>
                    </button>
                    <h5 class="modal-title">
                        <template v-if="area">@{{ area.title }}</template>
                        <template v-else>{{ __('faq.title') }}</template>
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <template v-if="!area">
                    <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-faq') }}')">
                        <p>{{ __('faq.banner') }}</p>
                    </div>
                    <div class="modal-body">
                        <input type="search" class="form-control form-control-lg" v-model="search" maxlength="60"
                               placeholder="{{ __('faq.search') }}" aria-label="{{ __('faq.search') }}">
                    </div>
                    <template v-if="search.trim()">
                        <p v-if="!results.length" class="modal-body separator text-center mb-0">{{ __('faq.nothing') }}</p>
                        <button v-for="(item, index) in results" :key="index" type="button" class="modal-body separator tile forum-topic" @click="select(item.area.key)">
                            <img class="art art-sm" :src="item.area.image" alt="">
                            <span class="forum-main"><strong>@{{ item.question }}</strong><span>@{{ item.answer }}</span></span>
                        </button>
                    </template>
                    <div v-else class="modal-body faq-grid">
                        <button v-for="item in areas" :key="item.key" type="button" @click="select(item.key)">
                            <img :src="item.image" alt="" loading="lazy">
                            <strong>@{{ item.title }}</strong>
                        </button>
                    </div>
                </template>
                <template v-else>
                    <div class="modal-body faq-intro" :class="{active: speaking === 0}">
                        <img class="art" :src="area.image" alt="">
                        <div>
                            <p>@{{ area.intro }}</p>
                            <button v-if="canSpeak()" type="button" class="btn" :class="speaking === undefined ? 'btn-success' : 'btn-warning'" @click="toggleVoice()">
                                <template v-if="speaking === undefined"><i class="fas fa-volume-up"></i> {{ __('faq.listen') }}</template>
                                <template v-else><i class="fas fa-stop"></i> {{ __('faq.stop') }}</template>
                            </button>
                            <button type="button" class="btn btn-primary" @click="go()"><i class="fas fa-hand-pointer"></i> {{ __('faq.show') }}</button>
                        </div>
                    </div>
                    <div v-for="(item, index) in area.items" :key="index" class="modal-body separator tile faq-item" :class="{active: speaking === index + 1}">
                        <h5><i class="fas fa-question-circle"></i> @{{ item.question }}</h5>
                        <p>@{{ item.answer }}</p>
                    </div>
                </template>
                <div class="modal-body separator faq-more">
                    <button v-if="next && area" type="button" class="btn btn-success" @click="select(next.key)">{{ __('faq.next') }}: @{{ next.title }} <i class="fas fa-arrow-right"></i></button>
                    <span>{{ __('faq.more') }}</span>
                    <button type="button" class="btn btn-outline-primary" @click="openWindow('forum')"><i class="fas fa-comments"></i> {{ __('faq.forum') }}</button>
                    <button type="button" class="btn btn-outline-primary" @click="openWindow('helpdesk')"><i class="fas fa-life-ring"></i> {{ __('faq.support') }}</button>
                    <button type="button" class="btn btn-outline-primary" @click="openWindow('lexicon')"><i class="fas fa-atlas"></i> {{ __('faq.lexicon') }}</button>
                </div>
            </div>
        </div>
    </div>
</faq>
