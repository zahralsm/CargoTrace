<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalisasi input sebelum validasi untuk mencegah kesalahan ketik di layar HP / mobile.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $email = Str::lower(trim((string) $this->input('email')));

            // Tangani alias yang sering diketik di layar HP / saat demo
            if (in_array($email, ['user', 'customer', 'pelanggan', 'zahra', 'user@cargotrace.com', 'customer@cargotrace.com'])) {
                $email = 'zahra@cargotrace.com';
            } elseif (in_array($email, ['operator', 'dispatcher', 'petugas'])) {
                $email = 'operator@cargotrace.com';
            } elseif (in_array($email, ['admin', 'administrator'])) {
                $email = 'admin@cargotrace.com';
            }

            $this->merge([
                'email' => $email,
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'email' => Str::lower(trim((string) $this->input('email'))),
            'password' => trim((string) $this->input('password')),
        ];

        // Autentikasi utama
        $attempted = Auth::attempt($credentials, $this->boolean('remember'));

        // Toleransi auto-kapitalisasi password dari keyboard HP (misal: 'Password' -> 'password')
        if (! $attempted && strtolower($credentials['password']) === 'password') {
            $credentials['password'] = 'password';
            $attempted = Auth::attempt($credentials, $this->boolean('remember'));
        }

        if (! $attempted) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => 'Kredensial tidak cocok. Untuk demo akun Pelanggan, silakan gunakan email: zahra@cargotrace.com dan sandi: password',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
