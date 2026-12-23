@extends('admin.layout.app')

@section('title', 'Edit Book')

@section('content')
    <div class="container-fluid">
        <div class="page-inner">
            <div class="d-flex align-items-left align-items-md-center flex-column flex-md-row pt-2 pb-4">
                <div>
                    <h3 class="fw-bold mb-3">Edit Book</h3>
                </div>
            </div>

            <div class="row">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-body">
                            <form action="{{ route('admin.books.update', $book->id) }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                @method('PUT')
                                <div class="mb-3">
                                    <label for="bk_title" class="form-label">Book Title</label>
                                    <input type="text" class="form-control" id="bk_title" name="bk_title" value="{{ $book->bk_title }}" required>
                                </div>
                                <div class="mb-3">
                                    <label for="bk_desc" class="form-label">Description</label>
                                    <textarea class="form-control" id="bk_desc" name="bk_desc" rows="5">{{ $book->bk_desc }}</textarea>
                                </div>
                                <div class="mb-3">
                                    <label for="bk_amount" class="form-label">Nigeria price</label>
                                    <input type="number" step="0.01" class="form-control" id="bk_amount" name="bk_amount" value="{{ $book->bk_amount }}" placeholder="0.00">
                                </div>
                                <div class="mb-3">
                                    <label for="bk_link" class="form-label">Book File</label>
                                    <input type="file" class="form-control" id="bk_link" name="bk_link">
                                    @if($book->bk_link)
                                        <p class="mt-2">Current file: <a href="{{ asset('books/files/' . $book->bk_link) }}" target="_blank">{{ $book->bk_link }}</a></p>
                                    @endif
                                </div>
                                <div class="mb-3">
                                    <label for="bk_img" class="form-label">Book Image</label>
                                    <input class="form-control" type="file" id="bk_img" name="bk_img">
                                    @if($book->bk_img)
                                        <img src="{{ asset('books/' . $book->bk_img) }}" alt="{{ $book->bk_title }}" class="img-thumbnail mt-2" width="150">
                                    @endif
                                </div>
                                 <div class="mb-3">
                                    <label for="bk_stat" class="form-label">Status</label>
                                    <select class="form-select" name="bk_stat" id="bk_stat">
                                        <option value="1" {{ $book->bk_stat ? 'selected' : '' }}>Active</option>
                                        <option value="0" {{ !$book->bk_stat ? 'selected' : '' }}>Inactive</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary">Update Book</button>
                            </form>
                        </div>
                    </div>
                    <div class="card mt-4">
                        <div class="card-header">
                            <h4 class="card-title">Regional licensing and access</h4>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('admin.books.licensing.update', $book) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="regional_licensing_enabled" value="0">
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="regional_licensing_enabled" name="regional_licensing_enabled" value="1" {{ $book->regional_licensing_enabled ? 'checked' : '' }}>
                                    <label class="form-check-label" for="regional_licensing_enabled">Enable regional licensing</label>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" for="nigerian_price_currency">Nigeria price currency</label>
                                        <input class="form-control" id="nigerian_price_currency" name="nigerian_price_currency" value="{{ $book->nigerian_price_currency ?: 'NGN' }}" maxlength="3" required>
                                        <small class="text-muted">Nigeria price: {{ number_format((float) $book->bk_amount, 2) }}</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" for="international_price">International price</label>
                                        <input class="form-control" type="number" step="0.01" min="0" id="international_price" name="international_price" value="{{ $book->international_price }}">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" for="international_price_currency">International currency</label>
                                        <input class="form-control" id="international_price_currency" name="international_price_currency" value="{{ $book->international_price_currency ?: 'USD' }}" maxlength="3" required>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label" for="max_devices">Max registered devices</label>
                                        <input class="form-control" type="number" min="1" max="100" id="max_devices" name="max_devices" value="{{ $book->max_devices ?: 3 }}" required>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label" for="max_simultaneous_sessions">Simultaneous readers</label>
                                        <input class="form-control" type="number" min="1" max="20" id="max_simultaneous_sessions" name="max_simultaneous_sessions" value="{{ $book->max_simultaneous_sessions ?: 2 }}" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">Save licensing policy</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection