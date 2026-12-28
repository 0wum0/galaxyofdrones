const STORAGE_KEY = 'notes-collapsed';
const SMALL_SCREEN = '(max-width: 767px), (max-height: 600px)';

/**
 * The notes at the right side. They can be reduced to their images, which still
 * open the same windows. Small screens start with the images.
 */
export default {
    props: ['collapseTitle', 'expandTitle'],

    data() {
        return {
            isCollapsed: this.load()
        };
    },

    methods: {
        load() {
            try {
                const value = window.localStorage.getItem(STORAGE_KEY);

                if (value !== null) {
                    return value === '1';
                }
            } catch (e) {
                // The browser does not allow to store anything.
            }

            return window.matchMedia(SMALL_SCREEN).matches;
        },

        toggle() {
            this.isCollapsed = !this.isCollapsed;

            try {
                window.localStorage.setItem(STORAGE_KEY, this.isCollapsed ? '1' : '0');
            } catch (e) {
                // The browser does not allow to store anything.
            }
        }
    },

    template: `
        <div class="player-notes" :class="{collapsed: isCollapsed}">
            <button type="button"
                    class="notes-toggle"
                    :title="isCollapsed ? expandTitle : collapseTitle"
                    :aria-label="isCollapsed ? expandTitle : collapseTitle"
                    :aria-expanded="isCollapsed ? 'false' : 'true'"
                    @click="toggle()">
                <i class="fas" :class="isCollapsed ? 'fa-chevron-down' : 'fa-chevron-up'"></i>
                <span v-if="!isCollapsed">{{ collapseTitle }}</span>
            </button>
            <slot></slot>
        </div>
    `
};
