<?php

namespace App\Services\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStage;
use App\Models\ProjectStatus;
use App\Models\ServiceType;
use App\Providers\AppServiceProvider;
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
                'projects.project_flow',
                'projects.status_id',
                'projects.project_stage_id',
                'projects.start_date',
                'projects.customer_end_date',
                'projects.created_at',
            ])
            ->with([
                'projectStatus:id,name,color,type,is_completed,is_active,deleted_at',
                'projectStage:id,name,color,is_active,deleted_at',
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

        return $query
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Project $project): array => $this->transformProjectListItem($project));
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
     * @return array{statuses: Collection<int, ProjectStatus>, stages: Collection<int, ProjectStage>, service_types: Collection<int, ServiceType>}
     */
    public function getFilterOptions(Customer $customer): array
    {
        $baseQuery = $this->baseCustomerQuery($customer);

        $statusIds = (clone $baseQuery)
            ->whereNotNull('projects.status_id')
            ->distinct()
            ->pluck('projects.status_id');

        $stageIds = (clone $baseQuery)
            ->whereNotNull('projects.project_stage_id')
            ->distinct()
            ->pluck('projects.project_stage_id');

        $statuses = $statusIds->isEmpty()
            ? collect()
            : ProjectStatus::query()
                ->whereIn('id', $statusIds)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color']);

        $stages = $stageIds->isEmpty()
            ? collect()
            : ProjectStage::query()
                ->whereIn('id', $stageIds)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color']);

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
            'stages' => $stages,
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

        if (! empty($filters['project_stage_id'])) {
            $query->where('projects.project_stage_id', (int) $filters['project_stage_id']);
        }

        if (! empty($filters['service_type_id'])) {
            $serviceTypeId = (int) $filters['service_type_id'];
            $query->whereHas('serviceTypes', function (Builder $serviceTypeQuery) use ($serviceTypeId) {
                $serviceTypeQuery->where('service_types.id', $serviceTypeId)
                    ->where('service_types.is_active', true)
                    ->whereNull('service_types.deleted_at');
            });
        }

        if (! empty($filters['category_id'])) {
            $categoryId = (int) $filters['category_id'];
            $hasActiveCategory = ProjectCategory::query()
                ->where('id', $categoryId)
                ->where('is_active', true)
                ->exists();

            if ($hasActiveCategory) {
                $query->where(function (Builder $categoryQuery) use ($categoryId) {
                    $categoryQuery->whereJsonContains('projects.project_category_ids', $categoryId)
                        ->orWhereJsonContains('projects.project_category_ids', (string) $categoryId);
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }
    }

    /**
     * Map a Project model to an explicit customer-facing allowlist array.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     project_code: string,
     *     status: array{name: string, color: string}|null,
     *     stage: array{name: string, color: string}|null,
     *     service_types: array<int, array{name: string, color: string}>,
     *     expected_delivery_date: string,
     *     has_expected_delivery_date: bool
     * }
     */
    protected function transformProjectListItem(Project $project): array
    {
        $status = $project->projectStatus;
        $statusData = ($status && ! $status->trashed() && $status->is_active)
            ? [
                'name' => (string) $status->name,
                'color' => (string) ($status->color ?: '#6B7280'),
            ]
            : null;

        $stage = $project->projectStage;
        $stageData = ($stage && ! $stage->trashed() && $stage->is_active)
            ? [
                'name' => (string) $stage->name,
                'color' => (string) ($stage->color ?: '#6B7280'),
            ]
            : null;

        $serviceTypes = $project->serviceTypes
            ->filter(fn (ServiceType $serviceType): bool => ! $serviceType->trashed() && (bool) $serviceType->is_active)
            ->values()
            ->map(fn (ServiceType $serviceType): array => [
                'name' => (string) $serviceType->name,
                'color' => (string) ($serviceType->color ?: '#9a9996'),
            ])
            ->all();

        $formattedDeliveryDate = AppServiceProvider::formatAppDate($project->customer_end_date, '—');

        return [
            'id' => (int) $project->id,
            'name' => (string) $project->name,
            'project_code' => (string) $project->project_code,
            'project_flow' => (string) ($project->project_flow ?: 'linear'),
            'status' => $statusData,
            'stage' => $stageData,
            'service_types' => $serviceTypes,
            'expected_delivery_date' => $formattedDeliveryDate,
            'has_expected_delivery_date' => $project->customer_end_date !== null,
        ];
    }
}
