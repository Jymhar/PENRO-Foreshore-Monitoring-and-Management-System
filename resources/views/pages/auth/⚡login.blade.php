<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts::guest')]
#[Title('Sign in')]
class extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $email = $validated['email'];
        $throttleKey = Str::transliterate($email.'|'.request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = max(1, RateLimiter::availableIn($throttleKey));

            throw ValidationException::withMessages([
                'email' => "Too many sign-in attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        if (! Auth::attempt(['email' => $email, 'password' => $validated['password']], $this->remember)) {
            RateLimiter::hit($throttleKey, 60);

            $this->reset('password');

            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        session()->regenerate();

        ActivityLog::create([
            'user_id' => Auth::id(),
            'action' => 'auth.login',
            'subject_type' => User::class,
            'subject_id' => Auth::id(),
            'description' => 'Administrator signed in.',
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 500),
        ]);

        $this->redirectIntended(route('dashboard'), navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        return [
            'hasAdministrator' => User::query()->exists(),
        ];
    }
};
?>

<div class="w-full max-w-md">
    <div class="rounded-2xl border border-line-200 bg-white p-6 shadow-[0_24px_60px_-40px_rgba(24,61,50,0.45)] sm:p-8">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-[0.62rem] font-semibold uppercase tracking-[0.2em] text-gold-600">Administrator access</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-penro-900">Welcome back</h1>
                <p class="mt-2 text-sm leading-relaxed text-ink-500">
                    Sign in with the PENRO administrator account to continue.
                </p>
            </div>

            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-parchment-100 text-penro-800 ring-1 ring-inset ring-line-200">
                <x-icon name="lock" :size="19" />
            </span>
        </div>

        <form wire:submit="login" class="mt-6 space-y-5">
            <div>
                <label for="email" class="block text-sm font-medium text-ink-700">Email address</label>

                <div class="relative mt-1.5">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-ink-500">
                        <x-icon name="mail" :size="17" />
                    </span>

                    <input
                        id="email"
                        type="email"
                        wire:model="email"
                        autocomplete="username"
                        inputmode="email"
                        autofocus
                        required
                        @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif
                        class="block w-full rounded-xl border border-line-300 bg-parchment-50 py-2.5 pl-10 pr-3 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/60 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15"
                        placeholder="name@penro.gov.ph"
                    />
                </div>

                @error('email')
                    <p id="email-error" class="mt-1.5 text-xs font-medium text-danger-600">{{ $message }}</p>
                @enderror
            </div>

            <div x-data="{ visible: false }">
                <label for="password" class="block text-sm font-medium text-ink-700">Password</label>

                <div class="relative mt-1.5">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-ink-500">
                        <x-icon name="lock" :size="17" />
                    </span>

                    <input
                        id="password"
                        x-bind:type="visible ? 'text' : 'password'"
                        wire:model="password"
                        autocomplete="current-password"
                        required
                        @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif
                        class="block w-full rounded-xl border border-line-300 bg-parchment-50 py-2.5 pl-10 pr-11 text-sm text-ink-900 shadow-sm outline-none transition placeholder:text-ink-500/60 focus:border-penro-800 focus:bg-white focus:ring-2 focus:ring-penro-800/15"
                        placeholder="Enter your password"
                    />

                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-ink-500 transition hover:text-penro-900"
                        @click="visible = !visible"
                        :aria-label="visible ? 'Hide password' : 'Show password'"
                    >
                        <span x-show="!visible">
                            <x-icon name="eye" :size="17" />
                        </span>
                        <span x-show="visible" x-cloak>
                            <x-icon name="eye-off" :size="17" />
                        </span>
                    </button>
                </div>

                @error('password')
                    <p id="password-error" class="mt-1.5 text-xs font-medium text-danger-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-between gap-4">
                <label class="flex items-center gap-2 text-sm text-ink-600">
                    <input
                        type="checkbox"
                        wire:model="remember"
                        class="h-4 w-4 rounded border-line-300 text-penro-900 accent-penro-900 focus:ring-gold-500"
                    />
                    Keep me signed in
                </label>

                <span class="text-xs text-ink-500">Authorized account only</span>
            </div>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="login"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-penro-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-penro-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-gold-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70"
            >
                <span wire:loading.remove wire:target="login" class="inline-flex items-center gap-2">
                    Sign in
                    <x-icon name="arrow-right" :size="16" />
                </span>

                <span wire:loading wire:target="login" class="inline-flex items-center gap-2">
                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3" />
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                    </svg>
                    Verifying&hellip;
                </span>
            </button>
        </form>

        @unless ($hasAdministrator)
            <div class="mt-6 rounded-xl border border-warning-600/25 bg-warning-50 px-4 py-3.5 text-xs text-ink-600">
                <p class="font-semibold text-warning-600">No administrator account yet</p>
                <p class="mt-1 leading-relaxed">Create the single administrator account from the project terminal:</p>
                <code class="mt-2 block overflow-x-auto rounded-lg bg-white/80 px-3 py-2 font-mono text-[0.7rem] text-penro-900 ring-1 ring-inset ring-line-200">php artisan app:create-administrator</code>
            </div>
        @endunless

        <div class="mt-6 flex items-start gap-2.5 border-t border-line-200 pt-5 text-[0.68rem] leading-relaxed text-ink-500">
            <x-icon name="shield-check" :size="15" class="mt-px text-success-600" />
            <p>Sign-in attempts are rate limited. Sessions are regenerated on authentication and invalidated on sign-out.</p>
        </div>
    </div>
</div>
