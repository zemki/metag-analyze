<?php

namespace App\Filament\Widgets;

use App\Cases;
use App\Entry;
use App\Mart\MartEntry;
use App\Mart\MartProject;
use App\Media;
use App\Project;
use App\Role;
use App\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class StatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected function getStats(): array
    {
        // Cache stats for 5 minutes
        $cacheKey = 'dashboard_stats';
        $cacheDuration = 300; // 5 minutes

        // Only the numbers are cached: the labels are built per request in
        // the viewer's language.
        $counts = Cache::remember($cacheKey, $cacheDuration, function () {
            // Get user counts by role
            $roles = Role::withCount('users')->get();
            $usersByRole = $roles->map(function ($role) {
                return [
                    'name' => ucfirst($role->name),
                    'count' => $role->users_count,
                ];
            });

            // Get total users
            $totalUsers = User::count();

            // Build user roles description
            $userRolesDescription = $usersByRole->map(function ($role) {
                return "{$role['name']}: {$role['count']}";
            })->join(' | ');

            // Get MART projects count (gracefully handle if MART tables don't exist)
            try {
                $martProjectsCount = MartProject::count();
                $submissionsWithoutMainEntry = MartEntry::whereNull('main_entry_id')->count();
            } catch (\Exception $e) {
                // MART database not migrated yet
                $martProjectsCount = 0;
                $submissionsWithoutMainEntry = 0;
            }

            // Get total projects
            $totalProjects = Project::count();

            // Calculate non-MART projects
            $nonMartProjectsCount = $totalProjects - $martProjectsCount;

            // Get cases count
            $casesCount = Cases::count();

            // Get entries count. Older MART submissions have a row in `entries`,
            // so only the ones without one are added.
            $entriesCount = Entry::count() + $submissionsWithoutMainEntry;

            // Get media/files count
            $filesCount = Media::count();

            return [
                $totalUsers,
                $userRolesDescription,
                $totalProjects,
                $martProjectsCount,
                $nonMartProjectsCount,
                $casesCount,
                $entriesCount,
                $filesCount,
            ];
        });

        // An entry holding anything other than the counts is rebuilt.
        if (! is_array($counts) || ! is_int($counts[0] ?? null)) {
            Cache::forget($cacheKey);

            return $this->getStats();
        }

        return $this->buildStats(...$counts);
    }

    protected function buildStats(
        int $totalUsers,
        string $userRolesDescription,
        int $totalProjects,
        int $martProjectsCount,
        int $nonMartProjectsCount,
        int $casesCount,
        int $entriesCount,
        int $filesCount
    ): array {

        return [
            Stat::make(__('Total Users'), $totalUsers)
                ->description($userRolesDescription)
                ->descriptionIcon('heroicon-m-user-group')
                ->color('success'),

            Stat::make(__('Total Projects'), $totalProjects)
                ->description(__('MART: :mart | Non-MART: :nonMart', ['mart' => $martProjectsCount, 'nonMart' => $nonMartProjectsCount]))
                ->descriptionIcon('heroicon-m-folder')
                ->color('primary'),

            Stat::make(__('Total Cases'), $casesCount)
                ->descriptionIcon('heroicon-m-clipboard-document-list')
                ->color('warning'),

            Stat::make(__('Total Entries'), $entriesCount)
                ->descriptionIcon('heroicon-m-document-text')
                ->color('info'),

            Stat::make(__('Total Media Items'), $filesCount)
                ->descriptionIcon('heroicon-m-paper-clip')
                ->color('gray'),
        ];
    }
}
