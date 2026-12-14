<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('renders the administrator sign-in page for guests', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertSee('Administrator access');
});

it('shows the setup hint only when no administrator exists', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('No administrator account yet')
        ->assertSee('php artisan app:create-administrator');

    User::factory()->create();

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('No administrator account yet');
});

it('redirects guests from protected pages to sign in', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->get(route('home'))->assertRedirect(route('login'));
});

it('redirects authenticated administrators away from the sign-in page', function () {
    $administrator = User::factory()->create();

    $this->actingAs($administrator)
        ->get(route('login'))
        ->assertRedirect(route('dashboard'));
});

it('signs in an administrator with valid credentials', function () {
    $administrator = User::factory()->create();

    Livewire::test('pages::auth.login')
        ->set('email', '  '.mb_strtoupper($administrator->email).'  ')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($administrator);

    expect(ActivityLog::query()
        ->where('action', 'auth.login')
        ->where('user_id', $administrator->id)
        ->exists())->toBeTrue();
});

it('rejects invalid credentials without authenticating', function () {
    $administrator = User::factory()->create();

    Livewire::test('pages::auth.login')
        ->set('email', $administrator->email)
        ->set('password', 'incorrect-password')
        ->call('login')
        ->assertHasErrors('email')
        ->assertSee('The provided credentials do not match our records.')
        ->assertNoRedirect();

    $this->assertGuest();
});

it('throttles repeated failed sign-in attempts', function () {
    $administrator = User::factory()->create();

    $component = Livewire::test('pages::auth.login');

    foreach (range(1, 5) as $attempt) {
        $component
            ->set('email', $administrator->email)
            ->set('password', 'incorrect-password')
            ->call('login');
    }

    $component
        ->set('email', $administrator->email)
        ->set('password', 'incorrect-password')
        ->call('login')
        ->assertHasErrors('email')
        ->assertSee('Too many sign-in attempts');

    $this->assertGuest();
});

it('signs out an administrator and invalidates the session', function () {
    $administrator = User::factory()->create();

    $this->actingAs($administrator)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();

    expect(ActivityLog::query()
        ->where('action', 'auth.logout')
        ->where('user_id', $administrator->id)
        ->exists())->toBeTrue();
});

it('creates the single administrator account from the console', function () {
    $this->artisan('app:create-administrator')
        ->expectsQuestion('Administrator full name', 'Maria Santos')
        ->expectsQuestion('Administrator email address', 'Maria.Santos@PENRO.gov.ph')
        ->expectsQuestion('Password (minimum 12 characters, mixed case, number, and symbol)', 'Str0ng!Passw0rd')
        ->expectsQuestion('Confirm password', 'Str0ng!Passw0rd')
        ->assertSuccessful();

    $administrator = User::query()->sole();

    expect($administrator->name)->toBe('Maria Santos')
        ->and($administrator->email)->toBe('maria.santos@penro.gov.ph')
        ->and(Hash::check('Str0ng!Passw0rd', $administrator->password))->toBeTrue();
});

it('refuses to create a second administrator', function () {
    User::factory()->create();

    $this->artisan('app:create-administrator')
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('rejects a weak administrator password', function () {
    $this->artisan('app:create-administrator')
        ->expectsQuestion('Administrator full name', 'Maria Santos')
        ->expectsQuestion('Administrator email address', 'maria.santos@penro.gov.ph')
        ->expectsQuestion('Password (minimum 12 characters, mixed case, number, and symbol)', 'weak')
        ->expectsQuestion('Confirm password', 'weak')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});
