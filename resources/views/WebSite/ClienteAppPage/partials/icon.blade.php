@php
    $paths = [
        'grid' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'box' => 'm12 3 9 5-9 5-9-5 9-5z M3 8v9l9 5 9-5V8 M12 13v9 M7.5 5.5l9 5',
        'file' => 'M14 2H5v20h14V7l-5-5z M14 2v6h5 M8 13h8 M8 17h5',
        'search' => 'M21 21l-5-5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0',
        'logout' => 'M9 3H3v18h6 M8 12h13 M16 7l5 5-5 5',
        'arrow' => 'M4 12h16 M14 6l6 6-6 6',
        'download' => 'M12 3v12 M7 10l5 5 5-5 M4 16v5h16v-5',
        'clock' => 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0 M12 7v5l3 2',
    ];
@endphp
<svg class="portal-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$icon] ?? $paths['file'] }}"/></svg>
