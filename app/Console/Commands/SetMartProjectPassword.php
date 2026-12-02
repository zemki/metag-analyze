<?php

namespace App\Console\Commands;

use App\Project;
use Illuminate\Console\Command;

/**
 * Gives MART projects a project password, for staging once the password
 * became required: projects saved before it have none, and every app login
 * to them is refused. Never runs in production, where researchers set their
 * own in Project Settings.
 */
class SetMartProjectPassword extends Command
{
    protected $signature = 'mart:set-project-password
                            {password : The project password participants will enter}
                            {--all : Also replace passwords projects already have}';

    protected $description = 'Set the project password of MART projects that have none (not in production)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('This command does not run in production. Set project passwords in Project Settings.');

            return self::FAILURE;
        }

        $password = trim((string) $this->argument('password'));
        if ($password === '') {
            $this->error('The password must not be blank.');

            return self::FAILURE;
        }

        $updated = 0;
        foreach (Project::all() as $project) {
            if (! $project->isMartProject() || ($project->martProjectPassword() !== null && ! $this->option('all'))) {
                continue;
            }

            $inputs = json_decode($project->inputs, true);
            foreach ($inputs as $index => $input) {
                if (($input['type'] ?? null) === 'mart') {
                    $inputs[$index]['projectOptions'] = [...($input['projectOptions'] ?? []), 'projectPassword' => $password];
                }
            }
            $project->update(['inputs' => json_encode($inputs)]);
            $updated++;
        }

        $this->info("Project password set on {$updated} MART project(s).");

        return self::SUCCESS;
    }
}
