import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [laravel({ input: ['resources/css/app.css', 'resources/css/boutique.css', 'resources/css/collection-editorial.css', 'resources/js/app.js', 'resources/js/collection-editorial.js'], refresh: true })],
});
