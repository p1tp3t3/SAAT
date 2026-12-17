<?php

namespace App\Events;

use App\Models\Kiosk;
use App\Support\KioskLink;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A student submitted with a kiosk's QR code: tells its organizer's kiosks to refresh at once, so that kiosk gets its new code
 * (Kiosk::renewCodes). On the kiosks' own channel, without saying who.
 */
class KioskScanEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Kiosk $kiosk) {}

    public function broadcastOn(): array
    {
        return [new Channel(KioskLink::channel((int) $this->kiosk->organizer_id))];
    }

    public function broadcastAs(): string
    {
        return 'kiosk.scanned';
    }

    public function broadcastWith(): array
    {
        return ['kiosk' => $this->kiosk->kiosk_code];
    }
}
