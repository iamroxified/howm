@extends('admin.layout.app')

@section('title', 'Add New Book')

@section('content')
 <div class="container">
  <div class="page-inner">
   <div class="page-header">
    <h3 class="fw-bold mb-3">Add Books</h3>
    <ul class="breadcrumbs mb-3">
     <li class="nav-home">
      <a href="{{ route('admin.index') }}">
       <i class="icon-home"></i>
      </a>
     </li>
     <li class="separator">
      <i class="icon-arrow-right"></i>
     </li>
     <li class="nav-item">
      <a href="{{ route('admin.books.index') }}">All Books</a>
     </li>
     <li class="separator">
      <i class="icon-arrow-right"></i>
     </li>
     <li class="nav-item">
      <a href="{{ route('admin.books.create') }}">Add Book</a>
     </li>
    </ul>
   </div>

   <div class="row">
    <div class="col-md-12">
     <div class="card">
      <div class="card-header">
       <div class="card-title">Add Book</div>
      </div>
      <div class="card-body">
       <form action="{{ route('admin.books.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="mb-3">
         <label for="bk_title" class="form-label">Book Title</label>
         <input type="text" class="form-control @error('bk_title') is-invalid @enderror" id="bk_title" name="bk_title" value="{{ old('bk_title') }}" required>
         @error('bk_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
         <label for="bk_desc" class="form-label">Description</label>
         <textarea class="form-control @error('bk_desc') is-invalid @enderror" id="bk_desc" name="bk_desc" rows="5">{{ old('bk_desc') }}</textarea>
         @error('bk_desc') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="card mb-3">
         <div class="card-header">Regional Prices</div>
         <div class="card-body">
          <div class="row">
           <div class="col-md-6 mb-3">
            <label for="bk_amount" class="form-label">Nigeria price</label>
            <input type="number" step="0.01" min="0" class="form-control @error('bk_amount') is-invalid @enderror" id="bk_amount" name="bk_amount" value="{{ old('bk_amount') }}" placeholder="0.00">
            @error('bk_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
           </div>
           <div class="col-md-6 mb-3">
            <label for="nigerian_price_currency" class="form-label">Nigeria currency</label>
            <input type="text" maxlength="3" class="form-control text-uppercase @error('nigerian_price_currency') is-invalid @enderror" id="nigerian_price_currency" name="nigerian_price_currency" value="{{ old('nigerian_price_currency', 'NGN') }}" required>
            @error('nigerian_price_currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
           </div>
           <div class="col-md-6 mb-3">
            <label for="international_price" class="form-label">International price</label>
            <input type="number" step="0.01" min="0" class="form-control @error('international_price') is-invalid @enderror" id="international_price" name="international_price" value="{{ old('international_price') }}" placeholder="0.00">
            @error('international_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
           </div>
           <div class="col-md-6 mb-3">
            <label for="international_price_currency" class="form-label">International currency</label>
            <input type="text" maxlength="3" class="form-control text-uppercase @error('international_price_currency') is-invalid @enderror" id="international_price_currency" name="international_price_currency" value="{{ old('international_price_currency', 'USD') }}" required>
            @error('international_price_currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
           </div>
          </div>
         </div>
        </div>
        <div class="mb-3">
         <label for="bk_link" class="form-label">Book File</label>
         <input type="file" class="form-control @error('bk_link') is-invalid @enderror" id="bk_link" name="bk_link">
         @error('bk_link') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
         <label for="bk_img" class="form-label">Book Image</label>
         <input class="form-control @error('bk_img') is-invalid @enderror" type="file" id="bk_img" name="bk_img">
         @error('bk_img') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
         <label for="bk_stat" class="form-label">Status</label>
         <select class="form-select @error('bk_stat') is-invalid @enderror" name="bk_stat" id="bk_stat">
          <option value="1" {{ old('bk_stat', '1') === '1' ? 'selected' : '' }}>Active</option>
          <option value="0" {{ old('bk_stat', '1') === '0' ? 'selected' : '' }}>Inactive</option>
         </select>
         @error('bk_stat') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <button type="submit" class="btn btn-primary">Add Book</button>
       </form>
      </div>
     </div>
    </div>
   </div>
  </div>
 </div>
@endsection
