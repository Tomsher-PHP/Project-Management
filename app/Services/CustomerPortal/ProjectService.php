<?php

namespace App\Services\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStatus;
use App\Models\ProjectTimeline;
use App\Models\ServiceType;
use App\Providers\AppServiceProvider;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProjectService
{
    public const DEFAULT_PER_PAGE = 10;

    public const ALLOWED_PER_PAGE = [5, 10, 15, 20, 25, 30, 50, 100];

    public const ALLOWED_SORT_COLUMNS = ['name', 'customer_end_date', 'start_date'];

    /**
     * Reusable ownership and visibility query foundation for Customer Portal projects.
     *
     * Soft-deleted projects are excluded automatically by Project's SoftDeletes global scope.
     */
    public function baseCustomerQuery(Customer $customer): Builder
    {
        return Project::query()->forCustomer($customer);
    }

    /**
     * Determine whether the authenticated customer has any visible projects at all.
     */
    public function hasAnyProjects(Customer $customer): bool
    {
        return $this->baseCustomerQuery($customer)->exists();
    }

    /**
     * Retrieve paginated, customer-scoped projects mapped to a strict customer-safe allowlist.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getProjects(Customer $customer, array $filters = []): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::ALLOWED_PER_PAGE, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $query = $this->baseCustomerQuery($customer)
            ->select([
                'projects.id',
                'projects.project_code',
                'projects.name',
                'projects.status_id',
                'projects.project_stage_id',
                'projects.stage_template_id',
                'projects.project_category_ids',
                'projects.start_date',
                'projects.customer_end_date',
                'projects.created_at',
            ])
            ->with([
                'projectStatus:id,name,color,type,is_completed,is_active,deleted_at',
                'projectStage:id,name,color,is_active,deleted_at',
                'stageRoadmaps:id,project_id,project_stage_id,stage_name,stage_color,sort_order',
                'serviceTypes:id,name,color,is_active,deleted_at',
            ]);

        $this->applyFilters($query, $filters);

        $sortBy = $filters['sort_by'] ?? null;
        $sortDir = $filters['sort_dir'] ?? 'asc';
        if ($sortBy && in_array($sortBy, self::ALLOWED_SORT_COLUMNS, true)) {
            $query->sort([
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ])->orderByDesc('projects.id');
        } else {
            $query->orderByDesc('projects.created_at')
                ->orderByDesc('projects.id');
        }

        $paginator = $query
            ->paginate($perPage)
            ->withQueryString();

        $categoriesById = $this->loadCategoriesMapForProjects($paginator->getCollection());

        return $paginator->through(
            fn (Project $project): array => $this->transformProjectListItem($project, $categoriesById)
        );
    }

    /**
     * Retrieve customer-facing details for a single project owned by and visible to the customer.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function getProjectDetails(Customer $customer, int $projectId): array
    {
        $project = $this->baseCustomerQuery($customer)
            ->select([
                'projects.id',
                'projects.project_code',
                'projects.name',
                'projects.status_id',
                'projects.project_stage_id',
                'projects.stage_template_id',
                'projects.stage_template_name',
                'projects.project_category_ids',
                'projects.start_date',
                'projects.customer_end_date',
            ])
            ->with([
                'projectStatus:id,name,color,type,is_completed,is_active,deleted_at',
                'serviceTypes:id,name,color,is_active,deleted_at',
                'stageRoadmaps' => function ($roadmapQuery) {
                    $roadmapQuery
                        ->orderBy('sort_order')
                        ->select(['id', 'project_id', 'project_stage_id', 'stage_name', 'stage_color', 'sort_order']);
                },
                'projectTimelines' => function ($timelineQuery) {
                    $timelineQuery
                        ->whereIn('status', [ProjectTimeline::STATUS_ACTIVE, ProjectTimeline::STATUS_COMPLETED])
                        ->orderBy('sort_order')
                        ->select(['id', 'project_id', 'status', 'start_date', 'customer_end_date', 'sort_order']);
                },
            ])
            ->where('projects.id', $projectId)
            ->firstOrFail();

        return $this->transformProjectDetails($project);
    }

    /**
     * Retrieve customer-visible timelines (Active & Completed only) for a customer-owned project.
     *
     * @return Collection<int, array{
     *     name: string,
     *     type_label: string,
     *     status: int,
     *     status_label: string,
     *     is_active: bool,
     *     start_date_formatted: string,
     *     customer_end_date_formatted: string
     * }>
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function getCustomerTimelines(Customer $customer, int $projectId): Collection
    {
        $project = $this->baseCustomerQuery($customer)
            ->select(['projects.id'])
            ->with([
                'projectTimelines' => function ($timelineQuery) {
                    $timelineQuery
                        ->whereIn('status', [ProjectTimeline::STATUS_ACTIVE, ProjectTimeline::STATUS_COMPLETED])
                        ->orderBy('sort_order')
                        ->select(['id', 'project_id', 'name', 'type', 'status', 'start_date', 'customer_end_date', 'sort_order']);
                },
            ])
            ->where('projects.id', $projectId)
            ->firstOrFail();

        return $project->projectTimelines->map(function (ProjectTimeline $timeline): array {
            $typeKey = (string) ($timeline->type ?: ProjectTimeline::DEFAULT_TYPE);

            return [
                'name' => (string) $timeline->name,
                'type_label' => (string) config('project_constants.project_timeline_types.' . $typeKey, ucfirst($typeKey)),
                'status' => (int) $timeline->status,
                'status_label' => (string) ucfirst((string) config('project_constants.project_timeline_statuses.' . $timeline->status, 'Unknown')),
                'is_active' => (int) $timeline->status === ProjectTimeline::STATUS_ACTIVE,
                'start_date_formatted' => AppServiceProvider::formatAppDate($timeline->start_date, '—'),
                'customer_end_date_formatted' => AppServiceProvider::formatAppDate($timeline->customer_end_date, '—'),
            ];
        })->values();
    }

    /**
     * Retrieve sanitized status history entries (no employee names or internal remarks).
     *
     * @return array{
     *     status_history: Collection<int, array{from_label: string, from_color: string, to_label: string, to_color: string, changed_at: string}>
     * }
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function getCustomerHistory(Customer $customer, int $projectId): array
    {
        $project = $this->baseCustomerQuery($customer)
            ->select(['projects.id', 'projects.status_id'])
            ->with([
                'statusHistories' => function ($query) {
                    $query->orderByDesc('added_at')->orderByDesc('id')
                        ->select(['id', 'project_id', 'from_status_id', 'status_id', 'added_at']);
                },
                'statusHistories.fromStatus:id,name,color,is_active,deleted_at',
                'statusHistories.status:id,name,color,is_active,deleted_at',
            ])
            ->where('projects.id', $projectId)
            ->firstOrFail();

        $statusHistory = $project->statusHistories->map(function ($entry): array {
            $from = $entry->fromStatus;
            $to = $entry->status;

            return [
                'from_label' => ($from && ! $from->trashed()) ? (string) $from->name : 'Initial',
                'from_color' => ($from && ! $from->trashed()) ? $this->sanitizeColor($from->color, '#9CA3AF') : '#9CA3AF',
                'to_label' => ($to && ! $to->trashed()) ? (string) $to->name : '—',
                'to_color' => ($to && ! $to->trashed()) ? $this->sanitizeColor($to->color, '#6B7280') : '#6B7280',
                'changed_at' => AppServiceProvider::formatAppDateTime($entry->added_at, '—'),
            ];
        })->values();

        return [
            'status_history' => $statusHistory,
        ];
    }

    /**
     * Extract only validated, safe project-list query parameters for Back to Projects navigation.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function extractSafeListQueryParams(array $query): array
    {
        $safe = [];

        if (isset($query['search']) && is_string($query['search'])) {
            $search = mb_substr(trim($query['search']), 0, 255);
            if ($search !== '') {
                $safe['search'] = $search;
            }
        }

        foreach (['status_id', 'service_type_id', 'category_id', 'page'] as $intKey) {
            if (isset($query[$intKey]) && is_numeric($query[$intKey]) && (int) $query[$intKey] >= 1) {
                $safe[$intKey] = (int) $query[$intKey];
            }
        }

        if (isset($query['category_ids']) && is_array($query['category_ids'])) {
            $categoryIds = collect($query['category_ids'])
                ->filter(static fn ($id): bool => is_numeric($id) && (int) $id >= 1)
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (! empty($categoryIds)) {
                $safe['category_ids'] = $categoryIds;
            }
        }

        if (isset($query['per_page']) && is_numeric($query['per_page'])) {
            $perPage = (int) $query['per_page'];
            if (in_array($perPage, self::ALLOWED_PER_PAGE, true) && $perPage !== self::DEFAULT_PER_PAGE) {
                $safe['per_page'] = $perPage;
            }
        }

        if (isset($query['sort_by']) && is_string($query['sort_by']) && in_array($query['sort_by'], self::ALLOWED_SORT_COLUMNS, true)) {
            $safe['sort_by'] = $query['sort_by'];
            $safe['sort_dir'] = (isset($query['sort_dir']) && $query['sort_dir'] === 'desc') ? 'desc' : 'asc';
        }

        if (isset($query['status_group']) && is_string($query['status_group']) && in_array($query['status_group'], ['in_progress', 'completed'], true)) {
            $safe['status_group'] = $query['status_group'];
        }

        return $safe;
    }

    /**
     * Compute customer-scoped project summary counts independently of active search/filter selections.
     *
     * @return array{total: int, in_progress: int, completed: int}
     */
    public function getProjectSummary(Customer $customer): array
    {
        $row = $this->baseCustomerQuery($customer)
            ->leftJoin('project_statuses', 'projects.status_id', '=', 'project_statuses.id')
            ->selectRaw('COUNT(projects.id) as total_count')
            ->selectRaw(
                'SUM(CASE WHEN project_statuses.type = ? AND project_statuses.is_completed = 0 THEN 1 ELSE 0 END) as in_progress_count',
                [ProjectStatus::TYPE_IN_PROGRESS]
            )
            ->selectRaw(
                'SUM(CASE WHEN project_statuses.is_completed = 1 OR project_statuses.type = ? THEN 1 ELSE 0 END) as completed_count',
                [ProjectStatus::TYPE_COMPLETED]
            )
            ->first();

        return [
            'total' => (int) ($row->total_count ?? 0),
            'in_progress' => (int) ($row->in_progress_count ?? 0),
            'completed' => (int) ($row->completed_count ?? 0),
        ];
    }

    /**
     * Retrieve filter dropdown options strictly scoped to the authenticated customer's visible projects.
     *
     * @return array{statuses: Collection<int, ProjectStatus>, categories: Collection<int, ProjectCategory>, service_types: Collection<int, ServiceType>}
     */
    public function getFilterOptions(Customer $customer): array
    {
        $baseQuery = $this->baseCustomerQuery($customer);

        $statusIds = (clone $baseQuery)
            ->whereNotNull('projects.status_id')
            ->distinct()
            ->pluck('projects.status_id');

        $categoryIds = (clone $baseQuery)
            ->whereNotNull('projects.project_category_ids')
            ->pluck('projects.project_category_ids')
            ->flatten()
            ->filter(fn ($id): bool => is_numeric($id))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $statuses = $statusIds->isEmpty()
            ? collect()
            : ProjectStatus::query()
                ->whereIn('id', $statusIds)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color']);

        $categories = $categoryIds->isEmpty()
            ? collect()
            : ProjectCategory::query()
                ->whereIn('id', $categoryIds)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name']);

        $serviceTypes = ServiceType::query()
            ->where('service_types.is_active', true)
            ->whereHas('projects', function (Builder $projectQuery) use ($customer) {
                $projectQuery->forCustomer($customer);
            })
            ->orderBy('service_types.sort_order')
            ->orderBy('service_types.name')
            ->get(['service_types.id', 'service_types.name', 'service_types.color']);

        return [
            'statuses' => $statuses,
            'categories' => $categories,
            'service_types' => $serviceTypes,
        ];
    }

    /**
     * Apply validated search and filter parameters while preserving customer ownership boundaries.
     *
     * @param  array<string, mixed>  $filters
     */
    protected function applyFilters(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $pattern = '%' . $escaped . '%';

            $query->where(function (Builder $searchQuery) use ($pattern) {
                $searchQuery->where('projects.name', 'like', $pattern)
                    ->orWhere('projects.project_code', 'like', $pattern);
            });
        }

        if (! empty($filters['status_id'])) {
            $query->where('projects.status_id', (int) $filters['status_id']);
        }

        if (($filters['status_group'] ?? null) === 'in_progress') {
            $query->whereHas('projectStatus', function (Builder $statusQuery) {
                $statusQuery->where('type', ProjectStatus::TYPE_IN_PROGRESS)
                    ->where('is_completed', false);
            });
        } elseif (($filters['status_group'] ?? null) === 'completed') {
            $query->whereHas('projectStatus', function (Builder $statusQuery) {
                $statusQuery->where(function (Builder $q) {
                    $q->where('is_completed', true)
                        ->orWhere('type', ProjectStatus::TYPE_COMPLETED);
                });
            });
        }

        if (! empty($filters['service_type_id'])) {
            $serviceTypeId = (int) $filters['service_type_id'];
            $query->whereHas('serviceTypes', function (Builder $serviceTypeQuery) use ($serviceTypeId) {
                $serviceTypeQuery->where('service_types.id', $serviceTypeId)
                    ->where('service_types.is_active', true)
                    ->whereNull('service_types.deleted_at');
            });
        }

        $categoryIds = collect($filters['category_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id >= 1)
            ->values()
            ->all();

        if (! empty($filters['category_id'])) {
            $singleCategoryId = (int) $filters['category_id'];
            if ($singleCategoryId >= 1 && ! in_array($singleCategoryId, $categoryIds, true)) {
                $categoryIds[] = $singleCategoryId;
            }
        }

        $categoryIds = array_values(array_unique($categoryIds));

        if (! empty($categoryIds)) {
            $activeCategoryIds = ProjectCategory::query()
                ->whereIn('id', $categoryIds)
                ->where('is_active', true)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (! empty($activeCategoryIds)) {
                $query->where(function (Builder $categoryQuery) use ($activeCategoryIds) {
                    foreach ($activeCategoryIds as $categoryId) {
                        $categoryQuery->orWhereJsonContains('projects.project_category_ids', $categoryId)
                            ->orWhereJsonContains('projects.project_category_ids', (string) $categoryId);
                    }
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }
    }

    /**
     * Batch-load active, non-deleted categories for a collection of projects.
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, ProjectCategory>
     */
    protected function loadCategoriesMapForProjects(Collection $projects): Collection
    {
        $categoryIds = $projects
            ->pluck('project_category_ids')
            ->flatten()
            ->filter(static fn ($id): bool => is_numeric($id))
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($categoryIds->isEmpty()) {
            return collect();
        }

        return ProjectCategory::query()
            ->whereIn('id', $categoryIds)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->keyBy('id');
    }

    /**
     * Map a Project model to an explicit customer-facing allowlist array.
     *
     * @param  Collection<int, ProjectCategory>|null  $categoriesById
     * @return array{
     *     id: int,
     *     name: string,
     *     project_code: string,
     *     status: array{name: string, color: string}|null,
     *     stage: array{name: string, color: string}|null,
     *     categories: array<int, array{id: int, name: string}>,
     *     service_types: array<int, array{name: string, color: string}>,
     *     expected_delivery_date: string,
     *     has_expected_delivery_date: bool
     * }
     */
    protected function transformProjectListItem(Project $project, ?Collection $categoriesById = null): array
    {
        $status = $project->projectStatus;
        $statusData = ($status && ! $status->trashed() && $status->is_active)
            ? [
                'name' => (string) $status->name,
                'color' => $this->sanitizeColor($status->color, '#6B7280'),
            ]
            : null;

        $hasAssignedStageTemplate = $project->stage_template_id !== null || $project->stageRoadmaps->isNotEmpty();
        $stageData = null;

        if ($project->project_stage_id !== null) {
            $roadmapStage = $project->stageRoadmaps->firstWhere('project_stage_id', (int) $project->project_stage_id);

            if ($roadmapStage) {
                $stageData = [
                    'name' => (string) $roadmapStage->stage_name,
                    'color' => $this->sanitizeColor($roadmapStage->stage_color, '#CBD5E1'),
                ];
            } elseif ($project->projectStage && ! $project->projectStage->trashed() && $project->projectStage->is_active) {
                $stageData = [
                    'name' => (string) $project->projectStage->name,
                    'color' => $this->sanitizeColor($project->projectStage->color, '#CBD5E1'),
                ];
            }
        } elseif ($hasAssignedStageTemplate) {
            $stageData = [
                'name' => 'Not Started',
                'color' => '#CBD5E1',
            ];
        }

        $categoryMap = $categoriesById ?? $this->loadCategoriesMapForProjects(collect([$project]));
        $categories = collect($project->project_category_ids ?? [])
            ->filter(static fn ($id): bool => is_numeric($id))
            ->map(static fn ($id): ?ProjectCategory => $categoryMap->get((int) $id))
            ->filter(static fn (?ProjectCategory $category): bool => $category !== null)
            ->unique('id')
            ->values()
            ->map(static fn (ProjectCategory $category): array => [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
            ])
            ->all();

        $serviceTypes = $project->serviceTypes
            ->filter(fn (ServiceType $serviceType): bool => ! $serviceType->trashed() && (bool) $serviceType->is_active)
            ->values()
            ->map(fn (ServiceType $serviceType): array => [
                'name' => (string) $serviceType->name,
                'color' => $this->sanitizeColor($serviceType->color, '#9a9996'),
            ])
            ->all();

        $formattedDeliveryDate = AppServiceProvider::formatAppDate($project->customer_end_date, '—');

        return [
            'id' => (int) $project->id,
            'name' => (string) $project->name,
            'project_code' => (string) $project->project_code,
            'status' => $statusData,
            'stage' => $stageData,
            'categories' => $categories,
            'service_types' => $serviceTypes,
            'expected_delivery_date' => $formattedDeliveryDate,
            'has_expected_delivery_date' => $project->customer_end_date !== null,
        ];
    }

    /**
     * Map a Project model to the strict customer-facing details allowlist.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     project_code: string,
     *     status: array{name: string, color: string}|null,
     *     categories: array<int, array{id: int, name: string}>,
     *     service_types: array<int, array{name: string, color: string}>,
     *     expected_delivery_date: string,
     *     has_expected_delivery_date: bool
     * }
     */
    protected function transformProjectDetails(Project $project): array
    {
        $base = $this->transformProjectListItem($project);
        unset($base['project_flow']);

        $activeTimeline = $project->projectTimelines
            ->firstWhere('status', ProjectTimeline::STATUS_ACTIVE)
            ?? $project->projectTimelines->last();

        $startDate = $activeTimeline?->start_date ?? $project->start_date;
        $customerEndDate = $activeTimeline?->customer_end_date ?? $project->customer_end_date;

        $base['start_date'] = AppServiceProvider::formatAppDate($startDate, '—');
        $base['customer_timeline'] = $this->buildCustomerScheduleTimeline($startDate, $customerEndDate);

        $progress = app(ProjectStageRoadmapService::class)->getRoadmapProgress($project);
        $base['roadmap'] = [
            'has_roadmap' => (bool) ($progress['has_roadmap'] ?? false),
            'summary' => $progress['summary'] ?? [],
            'stages' => collect($progress['stages'] ?? [])->map(function (array $stage): array {
                return [
                    'stage_name' => (string) ($stage['stage_name'] ?? ''),
                    'stage_color' => $this->sanitizeColor($stage['stage_color'] ?? null, '#9CA3AF'),
                    'sort_order' => (int) ($stage['sort_order'] ?? 0),
                    'status' => (string) ($stage['status'] ?? 'upcoming'),
                    'latest_entry_at' => $stage['latest_entry_at'] ?? null,
                    'is_current' => (bool) ($stage['is_current'] ?? false),
                ];
            })->values()->all(),
        ];

        return $base;
    }

    /**
     * Build a customer-safe schedule progress bar from start_date to customer_end_date.
     *
     * @return array{percentage: int, bar_class: string, text_class: string, start_label: string, end_label: string}
     */
    protected function buildCustomerScheduleTimeline(?\Carbon\Carbon $startDate, ?\Carbon\Carbon $customerEndDate): array
    {
        $startLabel = AppServiceProvider::formatAppDate($startDate, '—');
        $endLabel = AppServiceProvider::formatAppDate($customerEndDate, '—');

        if (! $startDate || ! $customerEndDate) {
            return [
                'percentage' => 0,
                'bar_class' => 'bg-gray-300',
                'text_class' => 'text-bgray-700 dark:text-bgray-300',
                'start_label' => $startLabel,
                'end_label' => $endLabel,
            ];
        }

        $totalDays = max(1, $startDate->diffInDays($customerEndDate, false));
        $elapsedDays = max(0, $startDate->diffInDays(now()->startOfDay(), false));
        $percentage = (int) min(100, max(0, round(($elapsedDays / $totalDays) * 100)));
        $isOverdue = now()->startOfDay()->gt($customerEndDate);

        return [
            'percentage' => $percentage,
            'bar_class' => $isOverdue ? 'bg-error-300' : 'bg-success-300',
            'text_class' => $isOverdue ? 'text-error-300' : 'text-success-400 dark:text-success-300',
            'start_label' => $startLabel,
            'end_label' => $endLabel,
        ];
    }

    /**
     * Validate hex color strings before rendering in inline CSS styles.
     */
    protected function sanitizeColor(?string $color, string $fallback = '#6B7280'): string
    {
        if (is_string($color) && preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', trim($color))) {
            return trim($color);
        }

        return $fallback;
    }
}
