<?php

namespace App\Policies;

use App\Project;
use App\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProjectPolicy
{
    use HandlesAuthorization;

    public function view(User $user, Project $project)
    {
        return $user->is($project->created_by()) || in_array($project->id, $user->invites()->pluck('project_id')->toArray()) || $user->isAdmin();
    }

    public function update(User $user, Project $project)
    {
        return $user->is($project->created_by()) || in_array($project->id, $user->invites()->pluck('project_id')->toArray()) || $user->isAdmin();
    }

    /** Inviting and removing people: the owner and admins only, not other members. */
    public function manageMembers(User $user, Project $project)
    {
        return $user->is($project->created_by()) || $user->isAdmin();
    }
}
