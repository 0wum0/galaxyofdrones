<announcement url="{{ route('api_announcement') }}" inline-template>
    <div class="announcement modal fade" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-gift"></i> {{ __('messages.updates.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body announcement-body">
                    <div class="announcement-hero" :style="{backgroundImage: `url('${data.image}')`}">
                        <h3 v-text="data.title"></h3>
                    </div>
                    <p class="announcement-intro" v-text="data.intro"></p>
                    <ul class="announcement-grid">
                        <li v-for="(entry, index) in data.entries" :key="index" :class="`is-${entry.badge}`">
                            <img :src="entry.image" alt="" loading="lazy">
                            <div>
                                @include('partials.announcement-badge')
                                <strong v-text="entry.title"></strong>
                                <span v-text="entry.text"></span>
                            </div>
                        </li>
                    </ul>
                </div>
                <div class="announcement-footer">
                    <small><i class="fas fa-envelope"></i> {{ __('messages.updates.hint') }}</small>
                    <div>
                        <button type="button" class="btn btn-primary" :disabled="isLoading" @click="read()">
                            <i class="fas fa-book-open"></i> {{ __('messages.updates.read') }}
                        </button>
                        <button type="button" class="btn btn-success" data-dismiss="modal">{{ __('messages.away.go') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</announcement>
