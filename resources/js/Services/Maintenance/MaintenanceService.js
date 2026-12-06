import Service from '@/Services/Service';
import { echo, echoIsConfigured } from '@laravel/echo-react';

/**
 * Maintenance mode (App\Support\Maintenance): its changes, live over Reverb, and its state on request.
 */
export default class MaintenanceService extends Service {
    /**
     * Calls `callback(maintenance)` whenever maintenance mode is turned on, changed or turned off (App\Events\MaintenanceEvent
     * on the public "maintenance" channel). Returns the function that stops it, or null without Echo.
     */
    onChange(callback) {
        return this.broadcast('maintenance', '.maintenance.updated', (event) => callback(event.maintenance));
    }

    /** Calls `callback()` each time the live connection (Reverb) comes back after it was lost. */
    onReconnect(callback) {
        if (!echoIsConfigured()) {
            return null;
        }
        try {
            const connection = echo().connector?.pusher?.connection;
            let lost = false;
            connection?.bind('state_change', ({ current }) => {
                if (current !== 'connected') {
                    lost = true;
                } else if (lost) {
                    lost = false;
                    callback();
                }
            });
        } catch {
            return null;
        }
        return null;
    }

    /** The live connection (Reverb) is up. */
    isLive() {
        try {
            return echoIsConfigured() && echo().connector?.pusher?.connection?.state === 'connected';
        } catch {
            return false;
        }
    }

    /** The state right now (App\Support\Maintenance::props), from the server. */
    status() {
        return this.fetch('maintenance.status');
    }
}

export const maintenanceService = new MaintenanceService();
