@extends('layouts.app', ['title' => 'Test directions · '.$map->name])

@section('content')
<h1>Test directions: {{ $map->name }}</h1>
<p class="lead">Ask for routes in the same map visitors get, before or after publishing. Routes come from the visitors' route engine; nothing here is saved or shown to visitors. <a href="{{ route('admin.maps.closures', $map) }}">Closures</a> · <a href="{{ route('admin.maps.index') }}">Back to maps</a></p>

@unless ($map->isPublished())
    <p class="directions-draft"><span class="badge off">draft</span> Visitors cannot open this map. Only signed-in administrators can test it here.</p>
@endunless

<div class="directions-test" data-diagnostics-url="{{ route('admin.maps.directions.diagnostics', $map) }}">
    <iframe id="directions-viewer" class="directions-viewer" src="{{ $viewerUrl }}" title="Visitor map of {{ $map->name }}" allow="fullscreen"></iframe>

    <section class="card directions-panel" aria-labelledby="diagnostics-title">
        <div class="directions-panel-head">
            <h2 id="diagnostics-title">Diagnostics</h2>
            <label class="check"><input type="checkbox" id="diagnostics-toggle"> Show diagnostics</label>
        </div>
        <p id="diagnostics-hint" class="muted">Choose From and To in the map and press Show route. Turn on diagnostics to see the graph, each segment, the lifts, escalators and stairs taken, and why a place cannot be reached.</p>
        <div id="diagnostics" hidden aria-live="polite">
            <p id="diagnostics-status" class="muted">Waiting for a route.</p>
            <div id="diagnostics-graph"></div>
            <div id="diagnostics-route"></div>
        </div>
    </section>
</div>
<script src="{{ asset('theme/directions-test.js') }}?v=1" defer></script>
@endsection
