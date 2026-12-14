@props(['outlet', 'title' => null])
@include('booking.layout', ['outlet' => $outlet, 'title' => $title, 'slot' => $slot])
