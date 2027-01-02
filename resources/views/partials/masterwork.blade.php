<div v-if="data.masterwork" class="modal-body separator masterwork">
    <img class="art" src="{{ App\Game\NewsManager::image('masterwork') }}" alt="" loading="lazy">
    <div>
        <h5 class="mb-1">
            {{ __('messages.masterwork.title') }}
            <span class="masterwork-stars" role="img" :aria-label="`${data.masterwork.stars} / ${data.masterwork.max}`">
                <i v-for="star in data.masterwork.max" :key="star" class="fa-star"
                   :class="[star <= data.masterwork.stars ? 'fas' : 'far', {'is-building': remaining && star === data.masterwork.stars + 1 && nextStar}]"></i>
            </span>
        </h5>
        <p v-if="data.masterwork.is_resting" class="highlight-warning mb-0">{{ __('messages.masterwork.resting') }}</p>
        <template v-else>
            <p class="mb-1">
                <template v-if="nextStar">{{ __('messages.masterwork.help') }}</template>
                <template v-else>{{ __('messages.masterwork.complete') }}</template>
            </p>
            <p class="masterwork-bonus mb-2">
                {{ __('messages.masterwork.bonus') }}:
                <strong>+@{{ data.masterwork.bonus | percent }}</strong>
                <template v-if="nextStar"><i class="fas fa-arrow-right"></i> <strong class="highlight-success">+@{{ nextStar.bonus | percent }}</strong></template>
            </p>
            <p v-if="hasGoldenStar" class="mb-2 highlight-warning"><i class="fas fa-crown"></i> {{ __('messages.masterwork.golden') }}</p>
            <button v-if="nextStar && !remaining" type="button" class="btn btn-warning" :disabled="isSubmitted || energy < nextStar.cost" @click="storeStar()">
                <i class="fas" :class="isSubmitted ? 'fa-spinner fa-spin' : 'fa-star'"></i>
                {{ __('messages.masterwork.build') }}
                <small><i class="fas fa-bolt"></i> @{{ nextStar.cost | compact }}</small>
                <small><i class="far fa-clock"></i> @{{ nextStar.time | timer }}</small>
            </button>
            <small v-if="nextStar && !remaining && energy < nextStar.cost" class="d-block mt-1 highlight-danger">{{ __('messages.masterwork.poor') }}</small>
        </template>
    </div>
</div>
