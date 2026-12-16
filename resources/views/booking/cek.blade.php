<x-booking-layout :outlet="$outlet" title="Cek Booking">
    <form method="POST" action="{{ route('booking.cek', $outlet->kode) }}" class="card">
        @csrf
        <div class="card-body space-y-4">
            <div>
                <h1 class="text-lg font-extrabold">Cek atau batalkan booking</h1>
                <p class="mt-1 text-sm text-slate-500">Masukkan kode booking dan tanggal lahir pasien untuk melihat nomor antrean.</p>
            </div>
            <x-field name="kode_booking" label="Kode booking" placeholder="8 karakter" autocapitalize="characters" autocomplete="off" required />
            <x-field name="tanggal_lahir" label="Tanggal lahir pasien" type="dob" required />
            <button class="btn btn-primary w-full py-3"><x-icon name="search" class="size-4" /> Lihat booking</button>
        </div>
    </form>
</x-booking-layout>
