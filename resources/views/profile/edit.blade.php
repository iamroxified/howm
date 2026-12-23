@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <h1 class="mb-4">My Profile</h1>

            @if(session('status'))
                <div class="alert alert-success">{{ session('status') === 'profile-updated' ? 'Profile updated.' : session('status') }}</div>
            @endif
            @if($errors->has('google'))
                <div class="alert alert-danger">{{ $errors->first('google') }}</div>
            @endif

            <div class="card mb-4">
                <div class="card-header">Account details</div>
                <div class="card-body">
                    <p class="text-muted">Member since {{ $user->created_at?->format('F j, Y') }}</p>
                    <form method="POST" action="{{ route('profile.update') }}">
                        @csrf
                        @method('PATCH')
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="first_name" class="form-label">First name</label>
                                <input id="first_name" name="first_name" value="{{ old('first_name', $user->first_name) }}" class="form-control" required>
                                @error('first_name') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="last_name" class="form-label">Last name</label>
                                <input id="last_name" name="last_name" value="{{ old('last_name', $user->last_name) }}" class="form-control">
                                @error('last_name') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="username" class="form-label">Username</label>
                                <input id="username" name="username" value="{{ old('username', $user->username) }}" class="form-control">
                                @error('username') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" class="form-control" required>
                                @error('email') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <button class="btn btn-primary" type="submit">Save profile</button>
                    </form>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">Sign-in methods</div>
                <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                    @if($user->google_id)
                        <span><i class="fab fa-google me-2" aria-hidden="true"></i>Google account linked</span>
                    @else
                        <span>No Google account linked</span>
                        <a href="{{ route('auth.google') }}" class="btn btn-outline-dark">Link Google account</a>
                    @endif
                </div>
            </div>

            <div class="card" id="settings">
                <div class="card-header">Settings</div>
                <div class="card-body">
                    @include('profile.partials.update-password-form')
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
