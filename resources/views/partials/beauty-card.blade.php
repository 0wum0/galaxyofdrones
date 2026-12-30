{{-- The planets of a list, everybody can visit them. --}}
<button v-for="planet in {{ $list }}" :key="planet.id" type="button" class="beauty-card" :class="planet.place && planet.place <= 3 ? `is-${planet.place}` : ''" title="{{ __('messages.visit.open') }}" @click="visitPlanet(planet)">
    <span class="beauty-picture">
        <postcard class="is-thumb" :resource="planet.resource_id" :decor="planet.decor"></postcard>
        <b v-if="planet.place">@{{ planet.place }}</b>
        <em v-if="planet.hearts" :class="{'is-given': planet.is_given}"><i class="fas fa-heart"></i> @{{ planet.hearts | number }}</em>
    </span>
    <strong>@{{ planet.name }}</strong>
    <small><template v-if="planet.alliance">[@{{ planet.alliance }}]</template> @{{ planet.username }}</small>
</button>
