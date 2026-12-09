@props(['k'])
<x-badge :color="$k->statusColor()"><span class="size-1.5 rounded-full bg-current"></span>{{ $k->statusLabel() }}</x-badge>
