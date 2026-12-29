const NAMESPACE = 'patch';

/**
 * Bootstrap ignores every call while a window is still fading. So a fast tap
 * was lost, and now it waits until the window is ready.
 *
 * A closed window still fades its background. Opened in this moment, Bootstrap
 * removed the new background with the old one, and the window never appeared.
 */
export default $ => {
    const { Constructor } = $.fn.modal;
    const {
        show, hide, _hideModal: hideModal, _showBackdrop: showBackdrop
    } = Constructor.prototype;

    const wait = (modal, event, callback) => $(modal._element)
        .off(`.${NAMESPACE}`)
        .one(`${event}.bs.modal.${NAMESPACE}`, callback);

    Constructor.prototype.show = function showWindow(relatedTarget) {
        $(this._element).off(`.${NAMESPACE}`);

        if (!this._isShown && (this._isTransitioning || this._isClosing)) {
            wait(this, 'hidden', () => this.show(relatedTarget));
        } else {
            show.call(this, relatedTarget);
        }
    };

    Constructor.prototype.hide = function hideWindow(event) {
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

    Constructor.prototype._hideModal = function closeWindow() {
        this._isClosing = true;
        hideModal.call(this);
    };

    Constructor.prototype._showBackdrop = function fadeBackdrop(callback) {
        showBackdrop.call(this, () => {
            this._isClosing = false;

            if (callback) {
                callback();
            }
        });
    };
};
