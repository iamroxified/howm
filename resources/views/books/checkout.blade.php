@extends('layouts.app') {{-- Assuming you have a layout file --}}

@section('title', 'Checkout')
@section('content')
<div class="container-fluid hero-header">
    <div class="container">
     <div class="row">
      <div class="col-lg-7">
       <div class="hero-header-inner animated zoomIn">
        <h1 class="display-1 text-dark">Books</h1>
        <ol class="breadcrumb mb-0">
         <li class="breadcrumb-item"><a href="{{ '/' }}">Home</a></li>
         <li class="breadcrumb-item text-dark" aria-current="page">Books</li>
        </ol>
       </div>
      </div>
     </div>
    </div>
   </div>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">{{ __('Checkout') }}</div>

                <div class="card-body">
                    @if(session('error'))
                        <div class="alert alert-danger">
                            {{ session('error') }}
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif


                    <div class="row">
                        <div class="col-md-4">
                            @if($book->bk_img)
                                <img src="{{ asset('books/' . $book->bk_img) }}" alt="{{ $book->bk_title }}" class="img-fluid">
                            @endif
                        </div>
                        <div class="col-md-8">
                            <h3>{{ $book->bk_title }}</h3>
                            <p>By HOWM</p>
                            <h4 id="checkout-unit-price"
                                data-ngn="{{ $book->bk_amount }}"
                                data-intl="{{ $book->international_price ?? '' }}"
                                data-ngn-currency="{{ $book->nigerian_price_currency ?: 'NGN' }}"
                                data-intl-currency="{{ $book->international_price_currency ?: 'USD' }}">
                                Price: {{ $currency }} {{ $unitAmount === null ? 'Not configured' : number_format((float) $unitAmount, 2) }}
                            </h4>
                            <hr>
                            <div class="border rounded p-3 mb-3 bg-light">
                                <div><strong>Order summary:</strong> {{ $book->bk_title }}</div>
                                <div>Quantity: <span id="summary-quantity">1</span></div>
                                <div>Total: <strong id="summary-total">{{ $unitAmount === null ? 'Not available' : $currency.' '.number_format((float) $unitAmount, 2) }}</strong></div>
                                @if(!$book->international_price)
                                    <small class="text-muted">International pricing is not configured for this title.</small>
                                @endif
                            </div>
                            <form action="{{ route('pay') }}" method="POST">
                                @csrf
                                <input type="hidden" name="book_id" value="{{ $book->id }}">

                                <div class="form-group row mb-3">
                                    <label for="name" class="col-md-4 col-form-label text-md-right">{{ __('Full Name') }}</label>
                                    <div class="col-md-6">
                                        <input id="name" type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ $customerName ?: auth()->user()->email }}" readonly autocomplete="name">
                                        @error('name')
                                            <span class="invalid-feedback" role="alert">
                                                <strong>{{ $message }}</strong>
                                            </span>
                                        @enderror
                                    </div>
                                </div>

                                <div class="form-group row mb-3">
                                    <label for="email" class="col-md-4 col-form-label text-md-right">{{ __('E-Mail Address') }}</label>
                                    <div class="col-md-6">
                                        <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ auth()->user()->email }}" readonly autocomplete="email">
                                        @error('email')
                                            <span class="invalid-feedback" role="alert">
                                                <strong>{{ $message }}</strong>
                                            </span>
                                        @enderror
                                    </div>
                                </div>

                                <div class="form-group row mb-3">
                                    <label for="phone" class="col-md-4 col-form-label text-md-right">{{ __('Phone Number (Optional)') }}</label>
                                    <div class="col-md-6">
                                        <input id="phone" type="text" class="form-control @error('phone') is-invalid @enderror" name="phone" value="{{ old('phone') }}">
                                        @error('phone')
                                            <span class="invalid-feedback" role="alert">
                                                <strong>{{ $message }}</strong>
                                            </span>
                                        @enderror
                                    </div>
                                </div>
                                <div class="form-group row mb-3">
                                    <label for="purchase_country" class="col-md-4 col-form-label text-md-right">{{ __('Purchase Country') }}</label>
                                    <div class="col-md-6">
                                        <input id="purchase_country" type="text" class="form-control @error('purchase_country') is-invalid @enderror" name="purchase_country" value="{{ $purchaseCountry }}" required autocomplete="country-name">
                                        @error('purchase_country') <span class="invalid-feedback">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                                <div class="form-group row mb-3">
                                    <label for="location" class="col-md-4 col-form-label text-md-right">{{ __('Location') }}</label>
                                    <div class="col-md-6">
                                        <input id="location" type="text" class="form-control @error('location') is-invalid @enderror" name="location" value="{{ old('location') }}">
                                        @error('location')
                                            <span class="invalid-feedback" role="alert">
                                                <strong>{{ $message }}</strong>
                                            </span>
                                        @enderror
                                    </div>
                                </div>


                                <div class="form-group row mb-3">
                                    <label for="quantity" class="col-md-4 col-form-label text-md-right">{{ __('Quantity') }}</label>
                                    <div class="col-md-6">
                                        <input id="quantity" type="number" class="form-control @error('quantity') is-invalid @enderror" name="quantity" value="{{ old('quantity', 1) }}" required min="1">
                                        @error('quantity')
                                            <span class="invalid-feedback" role="alert">
                                                <strong>{{ $message }}</strong>
                                            </span>
                                        @enderror
                                    </div>
                                </div>

                                <div class="form-group row mb-0">
                                    <div class="col-md-6 offset-md-4">
                                        <button type="submit" class="btn btn-primary">
                                            {{ __('Proceed to Payment') }}
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const country = document.getElementById('purchase_country');
    const quantity = document.getElementById('quantity');
    const price = document.getElementById('checkout-unit-price');
    const total = document.getElementById('summary-total');
    const quantityLabel = document.getElementById('summary-quantity');
    const isNigeria = value => ['nigeria', 'ng'].includes(value.trim().toLowerCase());

    const updateSummary = () => {
        const nigerian = isNigeria(country.value);
        const amount = Number(nigerian ? price.dataset.ngn : price.dataset.intl);
        const currency = nigerian ? price.dataset.ngnCurrency : price.dataset.intlCurrency;
        const count = Math.max(1, Number.parseInt(quantity.value || '1', 10));
        quantityLabel.textContent = String(count);
        price.textContent = `Price: ${currency} ${Number.isFinite(amount) && amount > 0 ? amount.toFixed(2) : 'Not configured'}`;
        total.textContent = Number.isFinite(amount) && amount > 0 ? `${currency} ${(amount * count).toFixed(2)}` : 'Not available';
    };

    country.addEventListener('input', updateSummary);
    quantity.addEventListener('input', updateSummary);
    updateSummary();
});
</script>
@endsection
