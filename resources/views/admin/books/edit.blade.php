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
                                    <input type="text" class="form-control @error('bk_title') is-invalid @enderror" id="bk_title" name="bk_title" value="{{ old('bk_title', $book->bk_title) }}" required>
                                    @error('bk_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="mb-3">
                                    <label for="bk_desc" class="form-label">Description</label>
                                    <textarea class="form-control @error('bk_desc') is-invalid @enderror" id="bk_desc" name="bk_desc" rows="5">{{ old('bk_desc', $book->bk_desc) }}</textarea>
                                    @error('bk_desc') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="mb-3">
                                    <label for="bk_amount" class="form-label">Nigeria price</label>
                                    <input type="number" step="0.01" min="0" class="form-control @error('bk_amount') is-invalid @enderror" id="bk_amount" name="bk_amount" value="{{ old('bk_amount', $book->bk_amount) }}" placeholder="0.00">
                                    @error('bk_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="mb-3">
                                    <label for="bk_link" class="form-label">Book File</label>
                                    <input type="file" class="form-control @error('bk_link') is-invalid @enderror" id="bk_link" name="bk_link">
                                    @error('bk_link') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    @if($book->bk_link)
                                        <p class="mt-2">Current file: <a href="{{ asset('books/files/' . $book->bk_link) }}" target="_blank">{{ $book->bk_link }}</a></p>
                                    @endif
                                </div>
                                <div class="mb-3">
                                    <label for="bk_img" class="form-label">Book Image</label>
                                    <input class="form-control @error('bk_img') is-invalid @enderror" type="file" id="bk_img" name="bk_img">
                                    @error('bk_img') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    @if($book->bk_img)
                                        <img src="{{ asset('books/' . $book->bk_img) }}" alt="{{ $book->bk_title }}" class="img-thumbnail mt-2" width="150">
                                    @endif
                                </div>
                                 <div class="mb-3">
                                    <label for="bk_stat" class="form-label">Status</label>
                                    <select class="form-select @error('bk_stat') is-invalid @enderror" name="bk_stat" id="bk_stat">
                                        <option value="1" {{ old('bk_stat', (string) (int) $book->bk_stat) === '1' ? 'selected' : '' }}>Active</option>
                                        <option value="0" {{ old('bk_stat', (string) (int) $book->bk_stat) === '0' ? 'selected' : '' }}>Inactive</option>
                                    </select>
                                    @error('bk_stat') <div class="invalid-feedback">{{ $message }}</div> @enderror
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
                                    <input class="form-check-input" type="checkbox" id="regional_licensing_enabled" name="regional_licensing_enabled" value="1" {{ old('regional_licensing_enabled', $book->regional_licensing_enabled ? '1' : '0') === '1' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="regional_licensing_enabled">Enable regional licensing</label>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" for="nigerian_price_currency">Nigeria price currency</label>
                                        <input class="form-control @error('nigerian_price_currency') is-invalid @enderror" id="nigerian_price_currency" name="nigerian_price_currency" value="{{ old('nigerian_price_currency', $book->nigerian_price_currency ?: 'NGN') }}" maxlength="3" required>
                                        @error('nigerian_price_currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        <small class="text-muted">Nigeria price: {{ number_format((float) $book->bk_amount, 2) }}</small>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" for="international_price">International price</label>
                                        <input class="form-control @error('international_price') is-invalid @enderror" type="number" step="0.01" min="0" id="international_price" name="international_price" value="{{ old('international_price', $book->international_price) }}">
                                        @error('international_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label" for="international_price_currency">International currency</label>
                                        <input class="form-control @error('international_price_currency') is-invalid @enderror" id="international_price_currency" name="international_price_currency" value="{{ old('international_price_currency', $book->international_price_currency ?: 'USD') }}" maxlength="3" required>
                                        @error('international_price_currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label" for="max_devices">Max registered devices</label>
                                        <input class="form-control @error('max_devices') is-invalid @enderror" type="number" min="1" max="100" id="max_devices" name="max_devices" value="{{ old('max_devices', $book->max_devices ?: 3) }}" required>
                                        @error('max_devices') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label" for="max_simultaneous_sessions">Simultaneous readers</label>
                                        <input class="form-control @error('max_simultaneous_sessions') is-invalid @enderror" type="number" min="1" max="20" id="max_simultaneous_sessions" name="max_simultaneous_sessions" value="{{ old('max_simultaneous_sessions', $book->max_simultaneous_sessions ?: 2) }}" required>
                                        @error('max_simultaneous_sessions') <div class="invalid-feedback">{{ $message }}</div> @enderror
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