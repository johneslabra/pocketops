import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    // Built assets are committed to the repo so the phone never has to run npm;
    // `npm run build` happens on a development machine before deploying.
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
