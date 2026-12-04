<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Map unavailable</title>
    <link rel="stylesheet" href="{{ asset('theme/indoor.css') }}?v=5">
    <link rel="stylesheet" href="{{ asset('embed/embed.css') }}?v=9">
</head>
<body>
<div class="unavailable"><p>{{ $message }}</p><p>{{ $hint ?? 'Reload the page to get a new map.' }}</p></div>
</body>
</html>
