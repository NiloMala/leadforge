<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\WorkspaceProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateWorkspace extends Command
{
    protected $signature = 'leadforge:workspace:create {name : Nome do workspace} {owner_email : E-mail do proprietario} {--owner-name= : Nome (se o usuario nao existir)} {--superadmin : Marca o proprietario como superadministrador da plataforma}';

    protected $description = 'Cria um workspace com funil padrao e define o proprietario (cria o usuario se necessario).';

    public function handle(WorkspaceProvisioner $provisioner): int
    {
        $email = strtolower((string) $this->argument('owner_email'));
        $user = User::query()->where('email', $email)->first();
        $password = null;

        if (! $user) {
            $password = Str::password(16, symbols: false);
            $user = User::create([
                'name' => $this->option('owner-name') ?: Str::before($email, '@'),
                'email' => $email,
                'password' => $password,
            ]);
        }

        if ($this->option('superadmin') && ! $user->is_superadmin) {
            $user->forceFill(['is_superadmin' => true])->save();
            $this->info("{$email} marcado como superadministrador.");
        }

        $workspace = $provisioner->create((string) $this->argument('name'), $user);

        $this->info("Workspace criado: {$workspace->slug}");
        if ($password) {
            $this->warn("Usuario criado: {$email} | senha temporaria (mostrada uma unica vez): {$password}");
        }

        return self::SUCCESS;
    }
}
