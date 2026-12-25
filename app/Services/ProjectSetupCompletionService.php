<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class ProjectSetupCompletionService
{
    /**
     * Apply eager-loaded relationship counts needed for bulk completion calculation without N+1 queries.
     */
    public function applyCompletionCounts(Builder $query): Builder
    {
        return $query->withCount([
            'serviceTypes',
            'scopeFiles',
            'projectMilestones',
            'projectSprints as non_backlog_sprints_count' => fn (Builder $q) => $q->where('is_backlog', false),
        ]);
    }

    /**
     * Calculate setup completion for a collection of projects without N+1 queries.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function calculateForCollection(Collection $projects): Collection
    {
        if ($projects->isEmpty()) {
            return collect();
        }

        if ($projects instanceof EloquentCollection) {
            $first = $projects->first();

            if ($first instanceof Project) {
                $missingCounts = [];

                if (! $first->relationLoaded('serviceTypes') && ! array_key_exists('service_types_count', $first->getAttributes())) {
                    $missingCounts[] = 'serviceTypes';
                }

                if (! $first->relationLoaded('scopeFiles') && ! array_key_exists('scope_files_count', $first->getAttributes())) {
                    $missingCounts[] = 'scopeFiles';
                }

                if (! $first->relationLoaded('projectMilestones') && ! array_key_exists('project_milestones_count', $first->getAttributes())) {
                    $missingCounts[] = 'projectMilestones';
                }

                if (! $first->relationLoaded('projectSprints') && ! array_key_exists('non_backlog_sprints_count', $first->getAttributes())) {
                    $missingCounts['projectSprints as non_backlog_sprints_count'] = fn (Builder $q) => $q->where('is_backlog', false);
                }

                if (! empty($missingCounts)) {
                    $projects->loadCount($missingCounts);
                }
            }
        }

        return $projects->mapWithKeys(fn (Project $project) => [
            $project->getKey() => $this->calculate($project),
        ]);
    }

    /**
     * Calculate setup completion metrics and parameter statuses for a single project.
     *
     * @return array{
     *     percentage: int,
     *     completed_count: int,
     *     total_count: int,
     *     missing_count: int,
     *     is_complete: bool,
     *     is_agile: bool,
     *     parameters: array<int, array{key: string, label: string, completed: bool}>,
     *     completed_parameters: array<int, array{key: string, label: string, completed: bool}>,
     *     missing_parameters: array<int, array{key: string, label: string, completed: bool}>
     * }
     */
    public function calculate(Project $project): array
    {
        $isAgile = $project->project_flow === 'agile';

        $parameters = [
            $this->makeParameter('name', 'Project Name', filled($project->name)),
            $this->makeParameter('customer_id', 'Customer', ! empty($project->customer_id)),
            $this->makeParameter('project_flow', 'Project Flow', filled($project->project_flow)),
            $this->makeParameter('priority', 'Priority', filled($project->priority)),
            $this->makeParameter('stage_template_id', 'Stage Template', ! empty($project->stage_template_id)),
            $this->makeParameter('start_date', 'Start Date', $project->start_date !== null),
            $this->makeParameter('end_date', 'End Date', $project->end_date !== null),
            $this->makeParameter('customer_end_date', 'Customer End Date', $project->customer_end_date !== null),
            $this->makeParameter('estimated_time_seconds', 'Estimated Time', (int) $project->estimated_time_seconds > 0),
            $this->makeParameter('customer_estimate_seconds', 'Customer Estimate', (int) $project->customer_estimate_seconds > 0),
            $this->makeParameter('project_category_ids', 'Project Categories', $this->hasProjectCategories($project)),
            $this->makeParameter('sales_person_id', 'Sales Person', ! empty($project->sales_person_id)),
            $this->makeParameter('service_types', 'Service Type', $this->hasServiceTypes($project)),
            $this->makeParameter('scope_files', 'Scope File', $this->hasScopeFiles($project)),
        ];

        if ($isAgile) {
            $parameters[] = $this->makeParameter('milestones', 'Milestone', $this->hasMilestones($project));
            $parameters[] = $this->makeParameter('sprints', 'Sprint', $this->hasNonBacklogSprints($project));
        }

        $totalCount = count($parameters);
        $completedParameters = array_values(array_filter($parameters, fn (array $param) => $param['completed']));
        $missingParameters = array_values(array_filter($parameters, fn (array $param) => ! $param['completed']));
        $completedCount = count($completedParameters);
        $missingCount = $totalCount - $completedCount;
        $percentage = $totalCount > 0 ? (int) round(($completedCount / $totalCount) * 100) : 0;

        return [
            'percentage' => $percentage,
            'completed_count' => $completedCount,
            'total_count' => $totalCount,
            'missing_count' => $missingCount,
            'is_complete' => $totalCount > 0 && $completedCount === $totalCount,
            'is_agile' => $isAgile,
            'parameters' => $parameters,
            'completed_parameters' => $completedParameters,
            'missing_parameters' => $missingParameters,
        ];
    }

    /**
     * @return array{key: string, label: string, completed: bool}
     */
    protected function makeParameter(string $key, string $label, bool $completed): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'completed' => $completed,
        ];
    }

    protected function hasProjectCategories(Project $project): bool
    {
        $categories = $project->project_category_ids;

        if (! is_array($categories)) {
            return false;
        }

        return count(array_filter($categories, fn ($id) => ! empty($id))) > 0;
    }

    protected function hasServiceTypes(Project $project): bool
    {
        if ($project->relationLoaded('serviceTypes')) {
            return $project->serviceTypes->isNotEmpty();
        }

        if (array_key_exists('service_types_count', $project->getAttributes())) {
            return (int) $project->getAttribute('service_types_count') > 0;
        }

        return $project->serviceTypes()->exists();
    }

    protected function hasScopeFiles(Project $project): bool
    {
        if ($project->relationLoaded('scopeFiles')) {
            return $project->scopeFiles->isNotEmpty();
        }

        if (array_key_exists('scope_files_count', $project->getAttributes())) {
            return (int) $project->getAttribute('scope_files_count') > 0;
        }

        return $project->scopeFiles()->exists();
    }

    protected function hasMilestones(Project $project): bool
    {
        if ($project->relationLoaded('projectMilestones')) {
            return $project->projectMilestones->isNotEmpty();
        }

        if (array_key_exists('project_milestones_count', $project->getAttributes())) {
            return (int) $project->getAttribute('project_milestones_count') > 0;
        }

        return $project->projectMilestones()->exists();
    }

    protected function hasNonBacklogSprints(Project $project): bool
    {
        if ($project->relationLoaded('projectSprints')) {
            return $project->projectSprints->contains(fn ($sprint) => ! $sprint->is_backlog);
        }

        if (array_key_exists('non_backlog_sprints_count', $project->getAttributes())) {
            return (int) $project->getAttribute('non_backlog_sprints_count') > 0;
        }

        return $project->projectSprints()->where('is_backlog', false)->exists();
    }
}
