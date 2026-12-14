<?php

namespace App\Events;

use App\Models\Notifikasi;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Siaran notifikasi ke kanal privat: outlet.{id}.{peran} atau user.{id}.
 * Dikirim langsung (tanpa antrean job) agar realtime; kegagalan koneksi Reverb ditangani pemanggil.
 */
class NotifikasiDikirim implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Notifikasi $notifikasi) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        $n = $this->notifikasi;

        return $n->user_id
            ? [new PrivateChannel('user.'.$n->user_id)]
            : [new PrivateChannel("outlet.{$n->outlet_id}.{$n->role}"), new PrivateChannel("outlet.{$n->outlet_id}.admin")];
    }

    public function broadcastAs(): string
    {
        return 'notifikasi';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->notifikasi->untukKlien();
    }
}
