<visit url="{{ route('api_planet_visit', '__planet__') }}" heart-url="{{ App\Game\BeautyManager::isEnabled() ? route('api_beauty_toggle', '__planet__') : '' }}" rest="{{ __('messages.beauty.rest') }}" failed="{{ __('messages.visit.failed') }}" inline-template>
    <div v-if="planet" class="visit" role="status">
        <button type="button" class="visit-user" title="{{ __('messages.visit.profile') }}" @click="openUser()">
            <img :src="planet.avatar" alt="">
        </button>
        <div class="visit-text">
            <strong>@{{ planet.name }}</strong>
            <small>{{ __('messages.owner') }}: <template v-if="planet.alliance">[@{{ planet.alliance }}]</template> @{{ planet.username }}</small>
            <small v-if="grid" class="highlight-success">@{{ grid.name }} <template v-if="grid.masterwork"><i v-for="star in grid.masterwork" :key="star" class="fas fa-star highlight-warning"></i></template></small>
            <small v-else-if="planet.focus"><span class="focus-badge" :class="`is-${planet.focus.type}`"><i class="fas" :class="planet.focus.icon"></i> @{{ planet.focus.name }}</span></small>
        </div>
        <button type="button" class="btn btn-sm btn-primary" @click="back()"><i class="fas fa-arrow-left"></i> {{ __('messages.visit.back') }}</button>
        <div v-if="planet.heart && planet.heart.title" class="visit-title"><i class="fas fa-trophy"></i>
            <template v-if="planet.heart.title === 1">{{ __('messages.beauty.best') }}</template>
            <template v-else>{{ __('messages.beauty.top') }}</template>
        </div>
        <div v-if="planet.heart" class="visit-heart">
            <button v-if="!planet.heart.is_own" type="button" :class="{'is-given': planet.heart.is_given}" :aria-pressed="planet.heart.is_given ? 'true' : 'false'" :disabled="isSubmitted" @click="toggleHeart()">
                <i class="fas fa-heart"></i>
                <template v-if="planet.heart.is_given">{{ __('messages.beauty.given') }}</template>
                <template v-else>{{ __('messages.beauty.give') }} <small>(@{{ rest.replace(':count', planet.heart.left) }})</small></template>
            </button>
            <span title="{{ __('messages.beauty.title') }}">@{{ planet.heart.count | number }} <i class="fas fa-heart"></i></span>
            <i v-for="n in flight ? 7 : 0" :key="`${flight}-${n}`" class="fas fa-heart" aria-hidden="true"></i>
        </div>
        <p v-if="!planet.is_friend" class="visit-help">{{ __('messages.visit.secret') }}</p>
    </div>
</visit>
