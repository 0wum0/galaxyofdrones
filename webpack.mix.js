const mix = require('laravel-mix');
const glob = require('glob');

/*
 |--------------------------------------------------------------------------
 | Mix Asset Management
 |--------------------------------------------------------------------------
 |
 | Mix provides a clean, fluent API for defining some Webpack build steps
 | for your Laravel application. By default, we are compiling the Sass
 | file for the application as well as bundling up all the JS files.
 |
 */

glob.sync('resources/images/!(favicon.ico|art|galaxy|mail|team)').map(
    file => mix.copy(file, 'public/images')
);

mix.copyDirectory('resources/images/art', 'public/images/art');

mix.copyDirectory('resources/images/galaxy', 'public/images/galaxy');

mix.copyDirectory('resources/images/mail', 'public/images/mail');

mix.copyDirectory('resources/images/team', 'public/images/team');

mix.copyDirectory('resources/fonts', 'public/fonts');

mix.copyDirectory('resources/video', 'public/videos');

// Only loaded for a bug report, so it is not part of the vendor file.
mix.copy('node_modules/html2canvas/dist/html2canvas.min.js', 'public/js/screenshot.js');

mix.options({ processCssUrls: false })
    .js('resources/js/app.js', 'public/js')
    .js('resources/js/galaxy.js', 'public/js')
    .sass('resources/sass/app.scss', 'public/css')
    .sass('resources/sass/admin.scss', 'public/css')
    .babel('resources/js/admin.js', 'public/js/admin.js')
    .copy('resources/images/favicon.ico', 'public')
    .copy('resources/js/sw.js', 'public')
    .vue()
    .version()
    .extract();
