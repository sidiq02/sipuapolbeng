<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->intended($this->redirectPath(Auth::user()));
        }

        try {
            $hasActiveUsers = User::where('is_active', true)->exists();
        } catch (\Throwable $e) {
            report($e);
            $hasActiveUsers = false;
        }

        return view('auth.login', [
            'hasActiveUsers' => $hasActiveUsers,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'nip' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureIsNotRateLimited($request);

        // Validasi ketersediaan data pengguna aktif
        try {
            $user = User::where('nip', $request->nip)->first();

            if ($user && ! $user->is_active) {
                RateLimiter::hit($this->throttleKey($request));

                throw ValidationException::withMessages([
                    'nip' => trans('auth.inactive'),
                ]);
            }

            if (! User::where('is_active', true)->exists()) {
                RateLimiter::hit($this->throttleKey($request));

                throw ValidationException::withMessages([
                    'nip' => 'NIP atau password salah.',
                ]);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
        }

        if (! Auth::attempt(['nip' => $request->nip, 'password' => $request->password], $request->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey($request));

            throw ValidationException::withMessages([
                'nip' => 'NIP atau password salah.',
            ]);
        }

        $authUser = $request->user() ?? Auth::user();

        if (! $authUser || ! $authUser->is_active) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'nip' => trans('auth.inactive'),
            ]);
        }

        RateLimiter::clear($this->throttleKey($request));

        try {
            $request->session()->regenerate();
        } catch (\Throwable $e) {
            report($e);
        }

        // Percabangan pengalihan khusus peran Direktur ke dashboard institusi
        if ($authUser && ($authUser->hasRole(User::ROLE_DIREKTUR) || strtolower((string) $authUser->role) === 'direktur' || $authUser->role === User::ROLE_DIREKTUR)) {
            $direkturDestination = Route::has('dashboard')
                ? route('dashboard', absolute: false)
                : (Route::has('dashboard.verifikator') ? route('dashboard.verifikator', absolute: false) : '/dashboard');

            try {
                return redirect()->intended($direkturDestination);
            } catch (\Throwable $e) {
                report($e);

                return redirect()->to($direkturDestination);
            }
        }

        $destination = $this->redirectPath($authUser);

        try {
            return redirect()->intended($destination);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->to($destination);
        }
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(Request $request): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey($request), 5)) {
            return;
        }

        event(new Lockout($request));

        $seconds = RateLimiter::availableIn($this->throttleKey($request));

        throw ValidationException::withMessages([
            'nip' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower((string) $request->input('nip')).'|'.$request->ip());
    }

    /**
     * Tentukan tujuan redirect setelah login sesuai peran pengguna.
     */
    private function redirectPath(?User $user = null): string
    {
        try {
            if ($user && ($user->hasRole(User::ROLE_DIREKTUR) || strtolower((string) $user->role) === 'direktur' || $user->role === User::ROLE_DIREKTUR)) {
                if (Route::has('dashboard')) {
                    return route('dashboard', absolute: false);
                }

                if (Route::has('dashboard.verifikator')) {
                    return route('dashboard.verifikator', absolute: false);
                }

                return '/dashboard';
            }

            if (Route::has('dashboard')) {
                return route('dashboard', absolute: false);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return '/dashboard';
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}

