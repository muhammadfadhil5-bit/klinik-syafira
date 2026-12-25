<?php

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/** Notifikasi khusus satu pengguna (mis. dokter tujuan). */
Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->id === $id);

/** Notifikasi per peran di satu outlet: hanya pengguna berperan itu (atau admin) yang ditugaskan di outlet tersebut. */
Broadcast::channel('outlet.{outletId}.{role}', function (User $user, int $outletId, string $role) {
    $outlet = Outlet::find($outletId);

    return $outlet !== null && $user->is_active && $user->bolehAksesOutlet($outlet) && (in_array($role, $user->peranAktif(), true) || $user->role === 'admin');
});
