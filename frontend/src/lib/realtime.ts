'use client';

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let echoInstance: Echo<'reverb'> | null = null;

export function getRealtimeClient(): Echo<'reverb'> | null {
  if (typeof window === 'undefined') return null;

  const key = process.env.NEXT_PUBLIC_REVERB_APP_KEY;
  if (!key) {
    return null;
  }

  if (!echoInstance) {
    (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;
    const scheme = process.env.NEXT_PUBLIC_REVERB_SCHEME || 'http';
    const host = process.env.NEXT_PUBLIC_REVERB_HOST || 'localhost';
    const port = Number(process.env.NEXT_PUBLIC_REVERB_PORT || 8080);

    echoInstance = new Echo({
      broadcaster: 'reverb',
      key,
      wsHost: host,
      wsPort: port,
      wssPort: port,
      forceTLS: scheme === 'https',
      enabledTransports: ['ws', 'wss'],
    });
  }

  return echoInstance;
}
