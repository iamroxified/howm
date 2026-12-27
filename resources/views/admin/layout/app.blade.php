<!DOCTYPE html>
<html lang="en">

<head>
 <meta http-equiv="X-UA-Compatible" content="IE=edge" />
 <title>@yield('title')</title>
 <meta content='width=device-width, initial-scale=1.0, shrink-to-fit=no' name='viewport' />
 <link rel="icon" href="{{ asset('assets/img/images.png') }}" type="image/x-icon" />

 <!-- Fonts and icons -->
 <script src="{{ asset('admin/assets/js/plugin/webfont/webfont.min.js') }}"></script>
 <script>
  WebFont.load({
   google: {
    "families": ["Public Sans:300,400,500,600,700"]
   },
   custom: {
    "families": ["Font Awesome 5 Solid", "Font Awesome 5 Regular", "Font Awesome 5 Brands", "simple-line-icons"],
    urls: ['{{ asset('admin/assets/css/fonts.min.css') }}']
   },
   active: function() {
    sessionStorage.fonts = true;
   }
  });
 </script>

 <!-- CSS Files -->
 <link rel="stylesheet" href="{{ asset('admin/assets/css/bootstrap.min.css') }}">
 <link rel="stylesheet" href="{{ asset('admin/assets/css/plugins.min.css') }}">
 <link rel="stylesheet" href="{{ asset('admin/assets/css/kaiadmin.min.css') }}">

 <!-- CSS Just for demo purpose, don't include it in your project -->
 {{-- <link rel="stylesheet" href="{{ asset('admin/assets/css/demo.css') }}"> --}}
</head>

<body>
 <div class="wrapper">
  @include('admin.partials.admin_nav')


  <div class="main-panel">

   @include('admin.partials.admin_header')
   <div class="container-fluid mt-3">
    @if (session('success'))
     <div class="alert alert-success alert-dismissible fade show" role="alert" aria-live="polite">
      {{ session('success') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
     </div>
    @endif

    @if (session('error'))
     <div class="alert alert-danger alert-dismissible fade show" role="alert" aria-live="assertive">
      {{ session('error') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
     </div>
    @endif

    @if ($errors->any())
     <div class="alert alert-danger alert-dismissible fade show" role="alert" aria-live="assertive">
      <strong>Please check the form and correct the following:</strong>
      <ul class="mb-0 mt-2">
       @foreach ($errors->all() as $error)
        <li>{{ $error }}</li>
       @endforeach
      </ul>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
     </div>
    @endif
   </div>

   @yield('content')



   @include('admin.partials.admin_footer')
  </div>
 </div>
</body>

</html>
