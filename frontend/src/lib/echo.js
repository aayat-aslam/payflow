import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const key = import.meta.env.VITE_PUSHER_APP_KEY;
const cluster = import.meta.env.VITE_PUSHER_APP_CLUSTER;

let echo = null;

if (key && cluster && key !== 'your-pusher-app-key') {
    echo = new Echo({
        broadcaster: 'pusher',
        Pusher,
        key,
        cluster,
        forceTLS: true,
        channelAuthorization: {
            transport: 'ajax',
            endpoint: `${import.meta.env.VITE_API_URL}/broadcasting/auth`,
            // Read on every request so a refreshed token is picked up.
            headersProvider: () => ({
                Authorization: `Bearer ${localStorage.getItem('access_token') || ''}`,
            }),
        },
    });
}

export default echo;
