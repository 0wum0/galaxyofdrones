import { EventBus } from '../event-bus';

const LOOK_INTERVAL = 250;
const RING_PADDING = 6;
const PLAIN = 0;
const RESOURCE = 1;
const SCOUT_COUNT = 1;

/**
 * Shows the player where to click next, until the guided steps of the
 * introduction are done.
 */
export default {
    props: [
        'tourUrl',
        'texts'
    ],

    data() {
        return {
            data: {
                tutorial: [],
                is_tutorial_hidden: false
            },
            planet: {
                grids: []
            },
            text: '',
            ring: undefined,
            isTop: false,
            isVisible: false,
            canContinue: false,
            tourIndex: 0
        };
    },

    created() {
        this.energy = 0;
        EventBus.$on('energy-updated', energy => { this.energy = energy; });
        EventBus.$on('planet-updated', planet => { this.planet = planet; });
        EventBus.$on('task-updated', data => { this.data = data; });
        this.interval = setInterval(this.look, LOOK_INTERVAL);
    },

    beforeDestroy() {
        clearInterval(this.interval);
    },

    computed: {
        step() {
            const step = this.data.is_tutorial_hidden
                ? undefined
                : _.find(this.data.tutorial, ({ is_claimed: isClaimed }) => !isClaimed);

            return step && !step.is_long ? step : undefined;
        },

        number() {
            return _.indexOf(this.data.tutorial, this.step) + 1;
        }
    },

    watch: {
        step(step, previous) {
            // The menu of the last item would cover the planet.
            if (previous && previous.key === 'tour' && (!step || step.key !== 'tour')) {
                EventBus.$emit('guide-menu');
            }
        }
    },

    methods: {
        explain() {
            this.closeWindows(() => EventBus.$emit('tutorial-open'));
        },

        next() {
            if (this.step.is_claimable) {
                this.explain();
            } else if (this.tourIndex + 1 < this.tour().length) {
                this.tourIndex += 1;
                this.look();
            } else {
                axios.post(this.tourUrl)
                    .then(({ data }) => EventBus.$emit('task-updated', data))
                    .catch(() => { this.text = this.texts.failed; });
            }
        },

        closeWindows(callback) {
            const $modals = $('.modal.show');

            if (!$modals.length) {
                callback();

                return;
            }

            $modals.one('hidden.bs.modal', () => setTimeout(callback, 50)).modal('hide');
        },

        /**
         * Everything which can be clicked changes all the time, so it is easier
         * to look for it again and again.
         */
        look() {
            this.isVisible = !!this.step
                && !document.hidden
                && !document.querySelector('.tutorial-popup.show, .celebration, .battle-view');

            if (!this.isVisible) {
                this.ring = undefined;
                this.target = undefined;

                return;
            }

            const { text, target, canContinue } = this.find();

            this.text = text;
            this.canContinue = !!canContinue;
            this.point(target);
        },

        point(target) {
            const isElement = target instanceof window.Element;

            // An item of a closed group is not there yet.
            if (isElement && !target.offsetWidth) {
                this.target = undefined;
                this.ring = undefined;

                return;
            }

            if (isElement && target !== this.target) {
                target.scrollIntoView({ block: 'center', inline: 'nearest' });
            }

            this.target = target;

            const rect = isElement ? target.getBoundingClientRect() : target;

            if (!rect || !rect.width) {
                this.ring = undefined;
                this.isTop = false;

                return;
            }

            this.ring = {
                height: `${rect.height + RING_PADDING * 2}px`,
                left: `${rect.left - RING_PADDING}px`,
                top: `${rect.top - RING_PADDING}px`,
                width: `${rect.width + RING_PADDING * 2}px`
            };

            // The bar must not cover the place.
            this.isTop = rect.top + rect.height / 2 > window.innerHeight / 2;
        },

        find() {
            const { step, texts } = this;
            const $modal = $('.modal.show').last();
            const modal = $modal[0];

            if (step.is_claimable) {
                return { text: texts.done, canContinue: true };
            }

            if (step.key === 'tour') {
                return modal ? this.close(modal) : this.showTour();
            }

            if (step.key === 'scout') {
                return this.findScout(modal);
            }

            if (modal && !$modal.is('.construction, .upgrade')) {
                return this.close(modal);
            }

            if (modal) {
                return this.findInBuilding(modal);
            }

            if (this.$route.name !== 'home') {
                return { text: texts.home, target: this.link('home') };
            }

            return this.findGrid();
        },

        close(modal) {
            return { text: this.texts.close, target: modal.querySelector('.close') };
        },

        link(name) {
            return document.querySelector(`[data-guide="${name}"]`);
        },

        /**
         * Only these menu items exist in this galaxy.
         */
        tour() {
            return _.filter(_.keys(this.texts.tour), this.link);
        },

        showTour() {
            const name = this.tour()[this.tourIndex];

            EventBus.$emit('guide-menu', name);

            return { text: this.texts.tour[name], target: this.link(name), canContinue: true };
        },

        findGrid() {
            const { step, texts } = this;

            if (step.is_running) {
                const grids = _.filter(this.planet.grids, item => item.construction || item.upgrade
                    || item.training);

                return { text: texts.running, target: this.gridRect(grids) };
            }

            if (this.isConstruction()) {
                const type = step.key === 'miner' ? RESOURCE : PLAIN;
                const grids = _.filter(this.planet.grids, item => !item.building_id
                    && !item.construction && item.type === type);

                return {
                    text: type ? texts.grid_resource : texts.grid_plain,
                    ...this.gridTarget(grids)
                };
            }

            const grids = _.filter(this.planet.grids, item => item.building_id
                && (step.key === 'upgrade' || _.includes(step.building_ids, item.building_id)));
            const mines = _.filter(grids, { type: RESOURCE });

            // The first upgrade should be cheap, and that is the mine.
            return {
                text: texts.grid_building,
                ...this.gridTarget(step.key === 'upgrade' && mines.length ? mines : grids)
            };
        },

        gridTarget(grids) {
            return grids.length ? { target: this.gridRect(grids) } : { text: this.texts.other };
        },

        gridRect(grids) {
            let rect;

            if (grids.length) {
                EventBus.$emit('guide-grid', grids, result => { rect = result; });
            }

            return rect;
        },

        isConstruction() {
            return _.includes(['miner', 'producer', 'container', 'trader', 'trainer'], this.step.key);
        },

        findInBuilding(modal) {
            const { step, texts } = this;

            if (step.is_running) {
                return { text: texts.running };
            }

            if (modal.classList.contains('construction') !== this.isConstruction()) {
                return this.close(modal);
            }

            if (this.isConstruction()) {
                return this.findConstruction(modal);
            }

            if (step.key === 'upgrade') {
                const button = this.visible(modal, '[data-guide-build]');

                if (!button) {
                    return this.close(modal);
                }

                return button.disabled
                    ? { text: texts.energy }
                    : { text: texts.upgrade, target: button };
            }

            return this.findQuantity(modal);
        },

        findConstruction(modal) {
            const { step, texts } = this;
            const { selected, data } = modal.__vue__;

            if (!_.includes(step.building_ids, selected.id)) {
                const building = _.find(
                    data.buildings, ({ id }) => _.includes(step.building_ids, id)
                );

                if (!building) {
                    return this.close(modal);
                }

                return {
                    text: texts.choose,
                    target: modal.querySelector(`[data-guide-id="${building.id}"]`)
                };
            }

            const button = this.visible(modal, '[data-guide-build]');

            return !button || button.disabled
                ? { text: texts.energy }
                : { text: texts.build, target: button };
        },

        findQuantity(modal) {
            const { step, texts } = this;
            const isTraining = step.key === 'train';
            const area = modal.querySelector(isTraining ? '.trainer' : '.producer');

            if (!area) {
                // The window is still loading, or it is another building.
                return _.includes(step.building_ids, modal.__vue__.grid.building_id)
                    ? { text: texts.other }
                    : this.close(modal);
            }

            if (isTraining && area.__vue__.selected.id !== step.unit_id) {
                const unit = area.querySelector(`[data-guide-id="${step.unit_id}"]`);

                if (unit) {
                    return { text: texts.choose_unit, target: unit };
                }
            }

            const input = this.visible(area, 'input[type=number]');
            const button = this.visible(area, '.input-group-append .btn');

            if (!input || !button) {
                return { text: texts.other };
            }

            if (!isTraining && Number(input.max) < 1) {
                return { text: texts.resources };
            }

            if (!button.disabled) {
                return { text: isTraining ? texts.train : texts.transmute, target: button };
            }

            if (input.value) {
                return { text: isTraining ? texts.supply : texts.quantity, target: input };
            }

            return { text: isTraining ? texts.quantity_unit : texts.quantity, target: input };
        },

        findScout(modal) {
            const { step, texts } = this;

            if (step.is_running) {
                return modal ? this.close(modal) : { text: texts.running };
            }

            if (modal && modal.classList.contains('planet')) {
                const button = this.visible(modal, '[data-guide-scout]');

                return button && !button.disabled
                    ? { text: texts.scout, target: button }
                    : this.close(modal);
            }

            if (modal && modal.classList.contains('move')) {
                const input = this.visible(modal, 'input[type=number]');
                const button = this.visible(modal, '.input-group-append .btn');

                if (!input || !button) {
                    return this.close(modal);
                }

                if (Number(input.max) < SCOUT_COUNT) {
                    return { text: texts.no_scout };
                }

                return button.disabled
                    ? { text: texts.quantity_scout, target: input }
                    : { text: texts.scout, target: button };
            }

            if (modal) {
                return this.hasScout() ? this.close(modal) : { text: texts.no_scout };
            }

            if (!this.hasScout()) {
                return this.$route.name === 'home'
                    ? { text: texts.no_scout }
                    : { text: texts.no_scout, target: this.link('home') };
            }

            if (this.$route.name !== 'starmap') {
                return { text: texts.starmap, target: this.link('starmap') };
            }

            let rect;

            EventBus.$emit('guide-planet', result => { rect = result; });

            return { text: rect ? texts.planet : texts.zoom, target: rect };
        },

        hasScout() {
            return _.some(this.planet.units, unit => unit.type === 1 && unit.quantity > 0);
        },

        /**
         * The windows keep the hidden tabs, only one of them is visible.
         */
        visible(element, selector) {
            return _.find(element.querySelectorAll(selector), item => item.offsetWidth > 0);
        }
    }
};
