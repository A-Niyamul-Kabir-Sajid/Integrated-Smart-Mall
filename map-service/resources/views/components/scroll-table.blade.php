@props(['label'])
<div class="table-scroll" role="region" aria-label="{{ $label }}" tabindex="0">
    <table {{ $attributes }}>{{ $slot }}</table>
</div>
