<visit url="{{ route('api_planet_visit', '__planet__') }}" failed="{{ __('messages.visit.failed') }}" inline-template>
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
        <p v-if="!planet.is_friend" class="visit-help">{{ __('messages.visit.secret') }}</p>
    </div>
</visit>
