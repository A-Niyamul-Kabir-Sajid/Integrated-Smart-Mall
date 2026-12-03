@extends('layouts.app', ['title' => $scan])

@section('content')
<h1>{{ $scan }}</h1>
<p class="lead">A raw scan from private storage, before the Blender pipeline prepares it. <a href="{{ route('admin.maps.index') }}">Back to maps</a></p>
<p id="scan-status" class="muted" role="status">Loading scan…</p>
<div id="scan-preview" class="scan-stage" data-model="{{ route('admin.scans.model', $scan) }}"></div>
<script type="importmap">{"imports":{"three":"https://cdn.jsdelivr.net/npm/three@0.170.0/build/three.module.js","three/addons/":"https://cdn.jsdelivr.net/npm/three@0.170.0/examples/jsm/"}}</script>
<script type="module">
    const container = document.getElementById('scan-preview');
    const status = document.getElementById('scan-status');
    try {
        const { loadFloorScene } = await import('/embed/floor-scene.js');
        const scene = await loadFloorScene(container, container.dataset.model);
        scene.mount();
        status.textContent = 'Drag to rotate. Scroll or pinch to zoom.';
    } catch (error) {
        status.textContent = 'Could not open the 3D scan. Reload the page to try again.';
        console.error(error);
    }
</script>
@endsection
