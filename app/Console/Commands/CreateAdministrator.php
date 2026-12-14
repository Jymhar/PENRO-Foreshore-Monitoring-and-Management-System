<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('app:create-administrator')]
#[Description('Create the single administrator account for the system')]
class CreateAdministrator extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->components->error('An administrator account already exists. This system supports only one administrator.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Administrator full name'));
        $email = Str::lower(trim((string) $this->ask('Administrator email address')));
        $password = (string) $this->secret('Password (minimum 12 characters, mixed case, number, and symbol)');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $administrator = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $this->components->info('Administrator account created.');
        $this->line('  Name:  '.$administrator->name);
        $this->line('  Email: '.$administrator->email);

        return self::SUCCESS;
    }
}
