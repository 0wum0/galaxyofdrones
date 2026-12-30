const LIBRARY = '/js/screenshot.js?v=1.4.1';
const TIMEOUT = 9000;
const MAX_SIZE = 1600;

const isHidden = element => element.classList && (
    element.classList.contains('bug-button')
    || element.classList.contains('bug-taking')
    || (element.classList.contains('modal') && !element.classList.contains('show'))
);

const load = () => new Promise((resolve, reject) => {
    if (window.html2canvas) {
        resolve(window.html2canvas);
        return;
    }

    const script = document.createElement('script');

    script.src = LIBRARY;
    script.onload = () => resolve(window.html2canvas);
    script.onerror = reject;
    document.head.appendChild(script);
});

/**
 * Paints what the player sees right now. The library is only loaded when
 * somebody reports a bug.
 */
export default () => {
    const surface = document.querySelector('canvas');
    const component = surface && surface.__vue__;
    const copy = document.createElement('canvas');

    if (component && component.copyTo) {
        component.copyTo(copy);
    }

    const picture = load()
        .then(html2canvas => html2canvas(document.body, {
            backgroundColor: '#111925',
            height: window.innerHeight,
            ignoreElements: isHidden,
            logging: false,
            useCORS: true,
            onclone: page => {
                const canvas = copy.width && component.copyTo && page.querySelector('canvas');

                if (canvas) {
                    canvas.width = copy.width;
                    canvas.height = copy.height;
                    canvas.getContext('2d').drawImage(copy, 0, 0);
                }
            },
            scale: Math.min(
                window.devicePixelRatio || 1,
                MAX_SIZE / Math.max(window.innerWidth, window.innerHeight)
            ),
            width: window.innerWidth,
            x: window.pageXOffset,
            y: window.pageYOffset
        }))
        .then(canvas => new Promise((resolve, reject) => canvas.toBlob(
            blob => (blob ? resolve(blob) : reject()), 'image/jpeg', 0.85
        )));

    return Promise.race([
        picture,
        new Promise((resolve, reject) => setTimeout(reject, TIMEOUT))
    ]);
};
