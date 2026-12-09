<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLoginForm(): \Illuminate\Contracts\View\View
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Proteksi Brute Force: Kunci berdasarkan email & IP pengguna
        $throttleKey = Str::transliterate(Str::lower($request->input('email')) . '|' . $request->ip());

        // Maksimal 5 kali kegagalan dalam 1 menit
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => "Terlalu banyak percobaan masuk yang gagal. Akses ditangguhkan sementara selama {$seconds} detik demi keamanan akun kedinasan Anda.",
                ]);
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            if (!Auth::user()->isActive()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'email' => 'Akun Anda telah dinonaktifkan (Mutasi/Nonaktif). Silakan hubungi Admin PIDUM.',
                    ]);
            }

            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            return redirect()->intended(route('dashboard'));
        }

        // Catat kegagalan login dan kenakan penalti waktu 60 detik
        RateLimiter::hit($throttleKey, 60);

        return back()
            ->withInput($request->only('email', 'remember'))
            ->withErrors([
                'email' => 'Email atau kata sandi tidak sesuai.',
            ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Mengunduh berkas APK aplikasi Android terbaru dari storage/download/.
     */
    public function downloadApp()
    {
        $downloadDir = storage_path('download');

        $apkPath = collect(glob($downloadDir . DIRECTORY_SEPARATOR . '*.apk') ?: [])
            ->filter(fn(string $path) => is_file($path))
            ->sortByDesc(fn(string $path) => sprintf('%012d_%s', filemtime($path) ?: 0, basename($path)))
            ->first();

        if (!$apkPath) {
            abort(404, 'File aplikasi Android belum tersedia di server.');
        }

        return response()->download($apkPath, basename($apkPath), [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}