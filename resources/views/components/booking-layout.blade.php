@props(['outlet', 'title' => null, 'lebar' => false])
@include('booking.layout', ['outlet' => $outlet, 'title' => $title, 'slot' => $slot, 'lebar' => $lebar])
