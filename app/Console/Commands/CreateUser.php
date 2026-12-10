<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateUser extends Command
{
    protected $signature = 'delco:create-user {email} {--name=}';

    protected $description = 'Create an invited Delco user. Prompts for the password, or reads DELCO_USER_PASSWORD when run non-interactively (e.g. from Forge Commands).';

    public function handle(): int
    {
        $envPassword = getenv('DELCO_USER_PASSWORD');
        $interactive = $this->input->isInteractive() && ($envPassword === false || $envPassword === '');

        if (! $interactive && ($envPassword === false || $envPassword === '')) {
            $this->error('Run this command interactively, or set DELCO_USER_PASSWORD for this one command.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: ($interactive ? $this->ask('Name') : null);
        $password = $interactive ? $this->secret('Password (at least 12 characters)') : $envPassword;
        $confirmation = $interactive ? $this->secret('Confirm password') : $envPassword;

        $data = ['email' => mb_strtolower($this->argument('email')), 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation];
        $validator = Validator::make($data, ['email' => 'required|email|max:255|unique:users,email', 'name' => 'required|string|max:255', 'password' => ['required', 'confirmed', Password::min(12)]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        User::create(collect($data)->only(['email', 'name', 'password'])->all());
        $this->info('User created.');

        return self::SUCCESS;
    }
}
