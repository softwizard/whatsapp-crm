<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('crm:super-admin {email} {name}')]
#[Description('Create the seller account that manages all workspaces')]
class CreateSuperAdmin extends Command
{
    public function handle(): int
    {
        $password = $this->secret('Password (min 10 chars)');
        if (strlen((string) $password) < 10) {
            $this->error('Password too short.');

            return self::FAILURE;
        }
        User::updateOrCreate(['email' => $this->argument('email')], [
            'name' => $this->argument('name'),
            'password' => $password,
            'is_super_admin' => true,
        ]);
        $this->info('Super admin ready. Log in and add your first business under Workspaces.');

        return self::SUCCESS;
    }
}
