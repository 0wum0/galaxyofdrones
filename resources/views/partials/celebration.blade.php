<celebration inline-template>
    <transition name="celebration">
        <div v-if="current"
             v-cloak
             class="celebration"
             :class="`celebration-${current.type}`"
             role="dialog"
             aria-live="assertive"
             @click="close">
            <div class="celebration-rays"></div>
            <i v-for="spark in sparks" :key="spark.id" class="celebration-spark" :style="spark.style"></i>
            <div class="celebration-content">
                <div v-if="current.type === 'level'" class="celebration-level">
                    <img src="{{ mix('images/celebration-level.webp') }}" alt="">
                    <strong>@{{ current.level }}</strong>
                </div>
                <img v-else-if="current.type === 'boss'" class="celebration-medal" src="{{ mix('images/celebration-boss.webp') }}" alt="">
                <img v-else-if="current.type === 'chapter'" class="celebration-chapter" :src="current.image" alt="">
                <span v-else class="item" :class="current.unit_id | item('unit')"></span>
                <h1>@{{ current.title }}</h1>
                <p>@{{ current.text }}</p>
                <button type="button" class="btn btn-primary btn-lg" @click.stop="close">
                    {{ __('messages.celebration.continue') }}
                </button>
            </div>
        </div>
    </transition>
</celebration>
