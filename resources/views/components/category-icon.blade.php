@props(['slug' => null])

@php
    // The icon each demo shop category uses in the UI refresh; other categories fall back to a shop front.
    $icons = [
        'food-drinks' => 'cup',
        'fashion' => 'shirt',
        'electronics' => 'device',
        'groceries' => 'cart',
        'health-beauty' => 'drop',
        'books-stationery' => 'book',
        'services' => 'briefcase',
    ];
@endphp

<x-icon :name="$icons[$slug] ?? 'shops'" {{ $attributes }} />
