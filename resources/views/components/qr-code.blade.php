@props(['data', 'label'])

{{-- A scannable QR code drawn on the server (App\Core\Services\QrCodeGenerator); no script or outside service. --}}
<div role="img" aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'size-40 shrink-0 rounded-lg bg-white p-1 ring-1 ring-slate-200']) }}>
    {!! app(\App\Core\Services\QrCodeGenerator::class)->svg($data) !!}
</div>
