@extends('layouts.app')

@section('title', 'Read '.$book->bk_title)

@section('content')
<section class="container py-4" aria-label="Purchased book">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <h1 class="h3 mb-0">{{ $book->bk_title }}</h1>
        <a href="{{ route('books.download', $book) }}" class="btn btn-primary">Download book</a>
    </div>

    @if(!$fileUrl)
        <div class="alert alert-warning" role="alert">
            The book file is not available yet. Please contact support.
        </div>
    @elseif($isPdf)
        <iframe
            src="{{ $fileUrl }}"
            title="{{ $book->bk_title }}"
            class="w-100 border rounded"
            style="height: min(80vh, 1000px); min-height: 480px;"
        ></iframe>
    @else
        <div class="alert alert-info" role="status">
            This book format is available to download and read in your preferred reader app.
        </div>
    @endif
</section>
@endsection
