<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class NirmaanBootstrapCommand extends Command
{
    protected $signature = 'nirmaan:bootstrap
        {--email=owner@nirmaan.local : First owner email}
        {--password=password : First owner password}
        {--name=Owner : First owner name}
        {--project=Son Signature : First project name}
        {--code=son-signature : First project code}';

    protected $description = 'Create roles + first owner + project so the app runs without demo seed data';

    public function handle(): int
    {
        $roles = [
            ['code' => Role::GJ, 'name' => 'Site supervisor'],
            ['code' => Role::KS, 'name' => 'Accounts — bill checking'],
            ['code' => Role::PS, 'name' => 'Sales & CRM'],
            ['code' => Role::RM, 'name' => 'Site engineer'],
            ['code' => Role::MC, 'name' => 'Owner'],
        ];

        foreach ($roles as $role) {
            Role::query()->updateOrCreate(
                ['code' => $role['code']],
                ['name' => $role['name']],
            );
        }
        $this->info('Roles ready.');

        $ownerRole = Role::query()->where('code', Role::MC)->firstOrFail();

        $email = (string) $this->option('email');
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => (string) $this->option('name'),
                'password' => Hash::make((string) $this->option('password')),
                'is_active' => true,
                'role_id' => $ownerRole->id,
            ],
        );

        if (! $user->wasRecentlyCreated) {
            $user->update([
                'role_id' => $ownerRole->id,
                'is_active' => true,
            ]);
        }

        $project = Project::query()->firstOrCreate(
            ['code' => (string) $this->option('code')],
            [
                'name' => (string) $this->option('project'),
                'is_active' => true,
                'geofence' => null,
            ],
        );

        $user->projects()->syncWithoutDetaching([$project->id]);

        $this->info("Owner: {$user->email} / {$this->option('password')}");
        $this->info("Project: {$project->name} ({$project->code})");
        $this->comment('Use Settings in the web app to add users, masters, flats, labour, etc.');

        return self::SUCCESS;
    }
}
