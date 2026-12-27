@extends('admin.layout.app')

@section('title', 'Book Orders')

@section('content')
<div class="container">
    <div class="page-inner">
        <div class="d-flex align-items-left align-items-md-center flex-column flex-md-row pt-2 pb-4">
            <div>
                <h3 class="fw-bold mb-3">Book Orders</h3>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="card-title">All Book Orders</h4>
                    </div>
                    <div class="card-body">
                        @if(session('book_order_requery'))
                            <div class="alert alert-{{ session('book_order_requery.type') }} alert-dismissible fade show" role="alert" aria-live="polite">
                                {{ session('book_order_requery.message') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif
                        @if(session('book_order_action'))
                            <div class="alert alert-{{ session('book_order_action.type') }} alert-dismissible fade show" role="alert" aria-live="polite">
                                {{ session('book_order_action.message') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif
                        <form action="{{ route('admin.book_orders.index') }}" method="GET" class="mb-4">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="status">Filter by Status</label>
                                        <select name="status" id="status" class="form-control">
                                            <option value="">All</option>
                                            <option value="success" {{ request('status') == 'success' ? 'selected' : '' }}>Success</option>
                                            <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                                            <option value="failed" {{ request('status') == 'failed' ? 'selected' : '' }}>Failed</option>
                                            <option value="abandoned" {{ request('status') == 'abandoned' ? 'selected' : '' }}>Abandoned</option>
                                            <option value="review" {{ request('status') == 'review' ? 'selected' : '' }}>Needs review</option>
                                            <option value="paid" {{ request('status') == 'paid' ? 'selected' : '' }}>Paid</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary mt-4">Filter</button>
                                </div>
                            </div>
                        </form>
                        <div class="table-responsive">
                            <table id="basic-datatables" class="display table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>SN</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Book</th>
                                        <th>Quantity</th>
                                        <th>Payment Method</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($bookOrders as $bookOrder)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td>{{ $bookOrder->name }}</td>
                                        <td>{{ $bookOrder->email }}</td>
                                        <td>{{ $bookOrder->book->bk_title }}</td>
                                        <td>{{ $bookOrder->quantity }}</td>
                                        <td>{{ ucfirst($bookOrder->payment_provider ?: 'paystack') }}</td>
                                        <td>{{ $bookOrder->transaction_currency }} {{ number_format((float) $bookOrder->amount, 2) }}</td>
                                        <td>{{ $bookOrder->status }}</td>
                                        <td>{{ $bookOrder->created_at->format('d M, Y H:i:s') }}</td>
                                        <td>
                                            @if(in_array($bookOrder->status, ['paid', 'success'], true))
                                                <span class="text-success">Verified</span>
                                            @elseif(($bookOrder->payment_provider ?: 'paystack') === 'paystack')
                                                <a href="{{ route('admin.book_orders.requery', $bookOrder) }}" class="btn btn-sm btn-info">Requery</a>
                                            @else
                                                <span class="text-muted">Awaiting return</span>
                                            @endif
                                            @if(in_array($bookOrder->status, ['pending', 'failed', 'abandoned'], true))
                                                <form action="{{ route('admin.book_orders.destroy', $bookOrder) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this unpaid order? This cannot be undone.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
