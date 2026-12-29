const NAMESPACE = 'patch';

/**
 * Bootstrap ignores every call while a window is still fading. So a fast tap
 * was lost, and now it waits until the window is ready.
 */
export default $ => {
    const { Constructor } = $.fn.modal;
    const { show, hide } = Constructor.prototype;

    const wait = (modal, event, callback) => $(modal._element)
        .off(`.${NAMESPACE}`)
        .one(`${event}.bs.modal.${NAMESPACE}`, callback);

    Constructor.prototype.show = function showModal(relatedTarget) {
        $(this._element).off(`.${NAMESPACE}`);

        if (this._isTransitioning && !this._isShown) {
            wait(this, 'hidden', () => this.show(relatedTarget));
        } else {
            show.call(this, relatedTarget);
        }
    };

    Constructor.prototype.hide = function hideModal(event) {
        $(this._element).off(`.${NAMESPACE}`);

        if (this._isTransitioning && this._isShown) {
            if (event) {
                event.preventDefault();
            }

            wait(this, 'shown', () => this.hide());
        } else {
            hide.call(this, event);
        }
    };
};
