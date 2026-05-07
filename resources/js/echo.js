/**
 * resources/js/echo.js
 *
 * Bootstraps Laravel Echo with Laravel Reverb as the WebSocket driver.
 * Imported once in app.js — window.Echo is then available globally.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key:         import.meta.env.VITE_REVERB_APP_KEY || (() => { console.error('VITE_REVERB_APP_KEY is missing!'); return ''; })(),
    wsHost:      import.meta.env.VITE_REVERB_HOST    ?? window.location.hostname,
    wsPort:      import.meta.env.VITE_REVERB_PORT    ?? 8080,
    wssPort:     import.meta.env.VITE_REVERB_PORT    ?? 8080,
    forceTLS:    (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https' ? ['ws', 'wss'] : ['ws'],
    // CSRF token for private channel authorization
    authEndpoint: '/broadcasting/auth',
    auth: {
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
    },
});
