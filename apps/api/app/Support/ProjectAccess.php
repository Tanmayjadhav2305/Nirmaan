<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProjectAccess
{
    public static function requireProject(Request $request, User $user): Project
    {
        $project = self::projectOrNull($request, $user);

        if (! $project) {
            throw new NotFoundHttpException('No project assigned to this user.');
        }

        return $project;
    }

    /** Same lookup as requireProject, but null when this user has no site yet. */
    public static function projectOrNull(Request $request, User $user): ?Project
    {
        $projectId = (int) ($request->header('X-Project-Id') ?? $request->query('project_id') ?? 0);

        if ($projectId < 1) {
            return $user->projects()->where('is_active', true)->orderBy('id')->first();
        }

        $project = $user->projects()->where('projects.id', $projectId)->first();

        if (! $project) {
            throw new AccessDeniedHttpException('You do not have access to this project.');
        }

        return $project;
    }
}
