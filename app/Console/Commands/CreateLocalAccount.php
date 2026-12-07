<?php

namespace App\Console\Commands;

use App\Auth\LoginIdentifier;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateLocalAccount extends Command
{
    protected $signature = 'somobay:local-account {name} {email?}
        {--mobile= : Optional Bangladesh mobile number}
        {--member-id= : Optional member identifier}
        {--temporary-password : Require a password change at first sign-in}';

    protected $description = 'Create a sign-in account for local development';

    public function handle(): int
    {
        if (! $this->laravel->environment('local') || ! $this->input->isInteractive()) {
            $this->error('This command requires an interactive local environment.');

            return self::FAILURE;
        }

        $email = trim((string) $this->argument('email'));
        $account = [
            'name' => trim((string) $this->argument('name')),
            'email' => $email === '' ? null : Str::lower($email),
        ];
        foreach (['mobile' => 'mobile', 'member-id' => 'member_number'] as $option => $field) {
            $input = $this->option($option);
            if ($input === null) {
                continue;
            }

            $identifier = LoginIdentifier::parse($input);
            if ($identifier === null || $identifier['column'] !== $field) {
                $this->error("Invalid value for --{$option}.");

                return self::FAILURE;
            }

            $account[$field] = $identifier['value'];
        }

        $identity = Validator::make($account, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required_without_all:mobile,member_number', 'nullable', 'email', 'max:255', 'unique:users,email'],
            'mobile' => ['sometimes', 'unique:users,mobile'],
            'member_number' => ['sometimes', 'unique:users,member_number'],
        ]);

        if ($identity->fails()) {
            $this->error($identity->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('Password (at least 12 characters)', false);
        $confirmation = $this->secret('Confirm password', false);
        $credentials = Validator::make([
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'password' => ['required', 'string', Password::min(12), 'max:72', 'confirmed'],
        ]);

        if ($credentials->fails() || ! is_string($password) || strlen($password) > 72) {
            $this->error($credentials->errors()->first() ?: 'The password must be at most 72 bytes.');

            return self::FAILURE;
        }

        $user = (new User)->forceFill([
            ...$account,
            'password' => $password,
            'must_change_password' => $this->option('temporary-password'),
        ]);

        try {
            $saved = $user->email === null ? $user->save() : $user->markEmailAsVerified();
            if (! $saved) {
                $this->error('The account could not be saved.');

                return self::FAILURE;
            }
        } catch (UniqueConstraintViolationException) {
            $this->error('An account already uses one of these sign-in identifiers.');

            return self::FAILURE;
        }

        $this->info('Local sign-in account created.');

        return self::SUCCESS;
    }
}
