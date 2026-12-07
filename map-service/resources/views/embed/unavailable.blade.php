<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Map unavailable</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}?v=1" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=1" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=1">
    <link rel="stylesheet" href="{{ asset('theme/indoor.css') }}?v=10">
    <link rel="stylesheet" href="{{ asset('embed/embed.css') }}?v=10">
</head>
<body>
<div class="unavailable"><p>{{ $message }}</p><p>{{ $hint ?? 'Reload the page to get a new map.' }}</p></div>
</body>
</html>
