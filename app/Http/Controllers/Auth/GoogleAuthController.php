<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\BookOrder;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleSocialiteUser;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            report($exception);
            return redirect()->route('login')->withErrors([
                'google' => 'Google authentication could not be completed. Please try again.',
            ]);
        }

        $verifiedEmail = $googleUser instanceof GoogleSocialiteUser
            && filter_var(data_get($googleUser->getRaw(), 'verified_email'), FILTER_VALIDATE_BOOLEAN);

        if (! $googleUser->getEmail() || ! $verifiedEmail) {
            return redirect()->route('login')->withErrors([
                'google' => 'Your Google account did not provide a verified email address.',
            ]);
        }

        $email = strtolower($googleUser->getEmail());

        if (Auth::check()) {
            $currentUser = Auth::user();
            if (! $currentUser->is_active) {
                Auth::logout();
                request()->session()->invalidate();
                request()->session()->regenerateToken();
                return redirect()->route('login')->withErrors([
                    'email' => 'This account is inactive or blocked.',
                ]);
            }

            if (strtolower((string) $currentUser->email) !== $email) {
                return redirect()->route('profile.edit')->withErrors([
                    'google' => 'The Google email must match the email on your signed-in account.',
                ]);
            }

            $googleOwner = User::where('google_id', $googleUser->getId())
                ->where('id', '!=', $currentUser->id)
                ->exists();
            if ($googleOwner) {
                return redirect()->route('profile.edit')->withErrors([
                    'google' => 'This Google account is already linked to another customer.',
                ]);
            }

            $currentUser->update([
                'google_id' => $googleUser->getId(),
                'email_verified_at' => $currentUser->email_verified_at ?? now(),
            ]);
            $this->linkLegacyPaidOrders($currentUser);
            request()->session()->regenerate();
            return redirect()->route('profile.edit')->with('status', 'Google account linked successfully.');
        }

        $user = User::where('google_id', $googleUser->getId())->first()
            ?? User::where('email', $email)->first();

        if (! $user) {
            $nameParts = preg_split('/\s+/', trim((string) $googleUser->getName()), 2);
            $user = User::create([
                'first_name' => $nameParts[0] ?? null,
                'last_name' => $nameParts[1] ?? null,
                'username' => $googleUser->getNickname(),
                'email' => $email,
                'password' => bcrypt(Str::random(40)),
                'email_verified_at' => now(),
                'google_id' => $googleUser->getId(),
                'is_active' => true,
            ]);
        } else {
            if (! $user->is_active) {
                return redirect()->route('login')->withErrors([
                    'email' => 'This account is inactive or blocked.',
                ]);
            }

            if (! $user->google_id) {
                $existingGoogleOwner = User::where('google_id', $googleUser->getId())->exists();
                if (! $existingGoogleOwner) {
                    $user->update([
                        'google_id' => $googleUser->getId(),
                        'email_verified_at' => $user->email_verified_at ?? now(),
                    ]);
                }
            }
        }

        $this->linkLegacyPaidOrders($user);
        Auth::login($user, true);
        request()->session()->regenerate();

        $defaultRoute = $user->is_admin
            ? route('admin.index', absolute: false)
            : route('books.index', absolute: false);

        return redirect()->intended($defaultRoute);
    }

    private function linkLegacyPaidOrders(User $user): void
    {
        BookOrder::whereNull('user_id')
            ->where('status', 'paid')
            ->whereRaw('LOWER(email) = ?', [strtolower($user->email)])
            ->update(['user_id' => $user->id]);
    }
}
