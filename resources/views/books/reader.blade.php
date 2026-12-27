@extends('layouts.app')

@section('title', 'Protected Reader - '.$book->bk_title)

@section('content')
<section class="protected-reader-shell container-fluid py-3" aria-label="Protected digital book reader">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h5 mb-0">{{ $book->bk_title }}</h1>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('books.download', $book) }}" class="btn btn-outline-primary btn-sm">Download book</a>
            <div class="d-flex align-items-center gap-2" role="toolbar" aria-label="Reader controls">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="reader-zoom-out" aria-label="Zoom out">−</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="reader-zoom-in" aria-label="Zoom in">+</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="reader-prev" aria-label="Previous page">Previous</button>
            <span id="reader-page-status" aria-live="polite">Loading book…</span>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="reader-next" aria-label="Next page">Next</button>
            </div>
        </div>
    </div>
    <p class="small text-muted">Protected reading view. Screenshots and screen recording cannot be fully blocked by a website.</p>
    <div id="protected-reader" class="protected-reader position-relative" data-pdf-url="{{ $accessUrl }}">
        <div id="reader-error" class="alert alert-danger d-none m-3" role="alert"></div>
        <div id="reader-page" class="protected-reader-page">
            <canvas id="reader-canvas" aria-label="Current page of the protected book"></canvas>
        </div>
        <div class="protected-reader-watermark" aria-hidden="true">{{ $watermark }}</div>
    </div>
</section>
@vite('resources/js/protected-reader.js')
@endsection
