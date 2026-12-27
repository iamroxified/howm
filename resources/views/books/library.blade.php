@extends('layouts.app')

@section('title', 'My Downloads')

@section('content')
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <h1 class="mb-0">My Downloads</h1>
        <a href="{{ route('books.index') }}" class="btn btn-outline-primary">Browse More Books</a>
    </div>
    <div class="row">
        @forelse($orders as $order)
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    @if($order->book?->bk_img)
                        <img src="{{ asset('books/'.$order->book->bk_img) }}" class="card-img-top" alt="{{ $order->book->bk_title }}" style="height:240px; object-fit:contain; background:#f7f7f7;">
                    @endif
                    <div class="card-body">
                        <h5>{{ $order->book?->bk_title }}</h5>
                        <p class="mb-1"><strong>Purchased:</strong> {{ $order->created_at?->format('M j, Y') }}</p>
                        <p class="mb-1"><strong>Order:</strong> {{ $order->order_reference ?: $order->paystack_reference }}</p>
                        <p class="text-muted">{{ strtoupper($order->license_region) }} licence · {{ $order->transaction_currency }} {{ number_format((float) $order->amount, 2) }}</p>
                        @if($order->book)
                            <div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('books.download', $order->book) }}" class="btn btn-primary">Download book</a>
                                <a href="{{ route('books.reader', $order->book) }}" class="btn btn-outline-primary">Read online</a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="alert alert-info">
                    You have not purchased any digital books yet.
                    <a href="{{ route('books.index') }}" class="alert-link">Browse the bookstore</a>.
                </div>
            </div>
        @endforelse
    </div>
    {{ $orders->links('pagination::bootstrap-5') }}

    <h2 class="mt-5">Active reading sessions</h2>
    @forelse($sessions as $session)
        <form method="POST" action="{{ route('books.sessions.terminate', $session) }}" class="d-flex align-items-center gap-2 mb-2">
            @csrf
            @method('DELETE')
            <span>{{ $session->book->bk_title }} - {{ $session->last_activity_at->diffForHumans() }}</span>
            <button class="btn btn-sm btn-outline-danger">Terminate</button>
        </form>
    @empty
        <p>No active reading sessions.</p>
    @endforelse
</div>
@endsection
