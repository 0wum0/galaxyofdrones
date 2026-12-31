<template>
    <div class="planet-picker"
         @keydown.esc="escape"
         @keydown.down.prevent="step(1)"
         @keydown.up.prevent="step(-1)">
        <button :id="id"
                ref="button"
                type="button"
                class="form-control planet-picker-button"
                :disabled="disabled"
                :aria-label="label"
                :aria-expanded="isOpen ? 'true' : 'false'"
                aria-haspopup="listbox"
                @click="toggle()">
            <template v-if="planet">
                <span v-if="planet.resource_id" class="planet-picker-image">
                    <span class="item item-sm" :class="planet.resource_id | item('planet')"></span>
                </span>
                <span class="planet-picker-name">{{ planet.name }}</span>
                <span v-if="planet.resource_id" class="planet-picker-image">
                    <span class="item item-sm" :class="planet.resource_id | item"></span>
                </span>
            </template>
            <i class="fas fa-angle-down"></i>
        </button>
        <!-- The scrollbar of the sidebar must not move together with the list. -->
        <div v-if="isOpen"
             ref="list"
             class="planet-picker-list"
             role="listbox"
             @touchstart.stop
             @touchmove.stop
             @wheel.stop>
            <button v-for="item in planets"
                    :key="item.id"
                    type="button"
                    role="option"
                    :class="{'is-selected': item.id === value}"
                    :aria-selected="item.id === value ? 'true' : 'false'"
                    @click="choose(item)">
                <span v-if="item.resource_id" class="planet-picker-image">
                    <span class="item item-sm" :class="item.resource_id | item('planet')"></span>
                </span>
                <span class="planet-picker-name">{{ item.name }}</span>
                <span v-if="item.resource_id" class="planet-picker-image">
                    <span class="item item-sm" :class="item.resource_id | item"></span>
                </span>
            </button>
        </div>
    </div>
</template>

<script>
/**
 * Chooses a planet. The list of the phone could not show any images.
 */
export default {
    props: {
        value: {
            type: [Number, String],
            default: undefined
        },
        planets: {
            type: Array,
            default: () => []
        },
        disabled: {
            type: Boolean,
            default: false
        },
        id: {
            type: String,
            default: undefined
        },
        label: {
            type: String,
            default: undefined
        }
    },

    data() {
        return {
            isOpen: false
        };
    },

    computed: {
        planet() {
            return _.find(this.planets, { id: this.value });
        }
    },

    watch: {
        disabled() {
            this.isOpen = false;
        }
    },

    mounted() {
        document.addEventListener('click', this.closeOutside, true);
    },

    beforeDestroy() {
        document.removeEventListener('click', this.closeOutside, true);
    },

    methods: {
        toggle() {
            this.isOpen = !this.isOpen;

            if (this.isOpen) {
                this.$nextTick(this.showSelected);
            }
        },

        showSelected() {
            const { list } = this.$refs;
            const selected = list && list.querySelector('.is-selected');

            if (selected) {
                const space = list.clientHeight - selected.offsetHeight;

                list.scrollTop = selected.offsetTop - space / 2;
                selected.focus({ preventScroll: true });
            }
        },

        choose({ id }) {
            this.close();
            this.$emit('input', id);
        },

        close() {
            this.isOpen = false;
            this.$refs.button.focus({ preventScroll: true });
        },

        closeOutside({ target }) {
            if (this.isOpen && !this.$el.contains(target)) {
                this.isOpen = false;
            }
        },

        escape(event) {
            if (this.isOpen) {
                event.stopPropagation();
                this.close();
            }
        },

        step(direction) {
            if (!this.isOpen) {
                this.toggle();

                return;
            }

            const items = [...this.$refs.list.children];
            const item = items[items.indexOf(document.activeElement) + direction];

            if (item) {
                item.focus();
            }
        }
    }
};
</script>
