/**
 * Get the number of the image. A new building, resource or unit uses the image
 * of an original one.
 */
export default function image(type, id) {
    const images = _.get(window.IMAGES, type === 'planet'
        ? 'resource'
        : type);

    return _.get(images, id, id);
}
