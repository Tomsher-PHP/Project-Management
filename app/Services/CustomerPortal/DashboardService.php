<?php

namespace App\Services\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectServiceType;
use App\Models\ProjectStatus;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(
        private readonly ProjectService $projectService,
        private readonly TicketService $ticketService,
    ) {}

    /**
     * Retrieve filter options scoped to the authenticated customer's visible (is_public = true) projects.
     *
     * @return array{
     *     projectStatuses: Collection<int, ProjectStatus>,
     *     projectCategories: Collection<int, ProjectCategory>
     * }
     */
    public function getBarChartFilterOptions(Customer $customer): array
    {
        $baseQuery = $this->projectService->baseCustomerQuery($customer);

        $statusIds = (clone $baseQuery)
            ->whereNotNull('projects.status_id')
            ->distinct()
            ->pluck('projects.status_id');

        $projectStatuses = ProjectStatus::query()
            ->where(function (Builder $query) use ($statusIds) {
                $query->where('is_active', true);
                if ($statusIds->isNotEmpty()) {
                    $query->orWhereIn('id', $statusIds);
                }
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        $categoryIds = (clone $baseQuery)
            ->whereNotNull('projects.project_category_ids')
            ->pluck('projects.project_category_ids')
            ->flatten()
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $projectCategories = $categoryIds->isNotEmpty()
            ? ProjectCategory::query()
                ->where('is_active', true)
                ->whereIn('id', $categoryIds)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        return [
            'projectStatuses' => $projectStatuses,
            'projectCategories' => $projectCategories,
        ];
    }

    /**
     * Retrieve summary KPI counts for customer-visible projects (is_public = true) and tickets.
     *
     * @return array<string, int>
     */
    public function getSummaryCounts(Customer $customer): array
    {
        $projectRow = $this->projectService->baseCustomerQuery($customer)
            ->leftJoin('project_statuses', 'projects.status_id', '=', 'project_statuses.id')
            ->selectRaw('COUNT(projects.id) as total_projects')
            ->selectRaw(
                'SUM(CASE WHEN project_statuses.type = ? AND project_statuses.is_completed = 0 THEN 1 ELSE 0 END) as open_projects',
                [ProjectStatus::TYPE_OPEN]
            )
            ->selectRaw(
                'SUM(CASE WHEN project_statuses.type = ? AND project_statuses.is_completed = 0 THEN 1 ELSE 0 END) as in_progress_projects',
                [ProjectStatus::TYPE_IN_PROGRESS]
            )
            ->selectRaw(
                'SUM(CASE WHEN project_statuses.type = ? AND project_statuses.is_completed = 0 THEN 1 ELSE 0 END) as archived_projects',
                [ProjectStatus::TYPE_ARCHIVED]
            )
            ->selectRaw(
                'SUM(CASE WHEN project_statuses.is_completed = 1 OR project_statuses.type = ? THEN 1 ELSE 0 END) as completed_projects',
                [ProjectStatus::TYPE_COMPLETED]
            )
            ->first();

        $ticketSummary = $this->ticketService->getTicketSummary($customer);

        $urgentTicketsCount = $this->ticketService->baseCustomerQuery($customer)
            ->where('tickets.priority', Ticket::PRIORITY_URGENT)
            ->whereHas('status', function (Builder $statusQuery) {
                $statusQuery->withTrashed()->whereNotIn('type', [
                    TicketStatus::TYPE_RESOLVED,
                    TicketStatus::TYPE_CLOSED,
                    TicketStatus::TYPE_CANCELLED,
                ]);
            })
            ->count();

        return [
            'total_projects' => (int) ($projectRow->total_projects ?? 0),
            'open_projects' => (int) ($projectRow->open_projects ?? 0),
            'in_progress_projects' => (int) ($projectRow->in_progress_projects ?? 0),
            'archived_projects' => (int) ($projectRow->archived_projects ?? 0),
            'completed_projects' => (int) ($projectRow->completed_projects ?? 0),
            'total_tickets' => (int) ($ticketSummary['total'] ?? 0),
            'open_tickets' => (int) ($ticketSummary['open'] ?? 0),
            'awaiting_customer_tickets' => (int) ($ticketSummary['awaiting_customer'] ?? 0),
            'resolved_tickets' => (int) ($ticketSummary['resolved'] ?? 0),
            'urgent_tickets' => $urgentTicketsCount,
        ];
    }

    /**
     * Yearly bar chart data for customer-visible (is_public = true) projects.
     *
     * @param  array<int, int>  $statusIds
     * @param  array<int, int>  $categoryIds
     * @return array{labels: array<int, int>, data: array<int, int>}
     */
    public function getProjectsCountChartData(
        Customer $customer,
        array $statusIds = [],
        ?int $month = null,
        ?string $projectFlow = null,
        array $categoryIds = [],
    ): array {
        $query = $this->projectService->baseCustomerQuery($customer)
            ->whereNotNull('projects.start_date');

        if (! empty($projectFlow) && in_array(strtolower($projectFlow), ['agile', 'linear'], true)) {
            $query->where('projects.project_flow', strtolower($projectFlow));
        }

        if (! empty($categoryIds)) {
            $categoryIds = array_values(array_filter(array_map('intval', $categoryIds)));
            if (! empty($categoryIds)) {
                $query->where(function (Builder $q) use ($categoryIds) {
                    foreach ($categoryIds as $catId) {
                        $q->orWhereJsonContains('projects.project_category_ids', (int) $catId)
                            ->orWhereJsonContains('projects.project_category_ids', (string) $catId);
                    }
                });
            }
        }

        if ($month !== null && $month >= 1 && $month <= 12) {
            $query->whereMonth('projects.start_date', $month);
        }

        if (! empty($statusIds)) {
            $query->whereIn('projects.status_id', $statusIds);
        }

        $results = $query
            ->selectRaw('YEAR(projects.start_date) as year, COUNT(projects.id) as count')
            ->groupByRaw('YEAR(projects.start_date)')
            ->orderByRaw('YEAR(projects.start_date) ASC')
            ->get();

        $labels = [];
        $data = [];

        foreach ($results as $row) {
            $labels[] = (int) $row->year;
            $data[] = (int) $row->count;
        }

        return [
            'labels' => $labels,
            'data' => $data,
        ];
    }

    /**
     * Projects by Status doughnut/pie chart data for customer-visible (is_public = true) projects.
     *
     * @return array{
     *     labels: array<int, string>,
     *     values: array<int, int>,
     *     colors: array<int, string>,
     *     items: array<int, array<string, mixed>>,
     *     total_projects: int
     * }
     */
    public function getProjectsByStatus(Customer $customer): array
    {
        $statusCounts = $this->projectService->baseCustomerQuery($customer)
            ->selectRaw('status_id, COUNT(*) as count')
            ->groupBy('status_id')
            ->pluck('count', 'status_id');

        $totalProjects = (int) $statusCounts->sum();

        if ($totalProjects === 0) {
            return [
                'labels' => [],
                'values' => [],
                'colors' => [],
                'items' => [],
                'total_projects' => 0,
            ];
        }

        $statuses = ProjectStatus::query()
            ->where(function (Builder $q) use ($statusCounts) {
                $q->where('is_active', true)
                    ->orWhereIn('id', $statusCounts->keys()->filter());
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'color', 'type', 'is_completed']);

        $labels = [];
        $values = [];
        $colors = [];
        $items = [];

        foreach ($statuses as $status) {
            $count = (int) ($statusCounts->get($status->id) ?? 0);
            if ($count === 0) {
                continue;
            }
            $color = $status->color ?: '#6B7280';

            $labels[] = $status->name;
            $values[] = $count;
            $colors[] = $color;
            $items[] = [
                'id' => $status->id,
                'name' => $status->name,
                'code' => $status->code,
                'count' => $count,
                'color' => $color,
                'type' => $status->type,
                'is_completed' => (bool) $status->is_completed,
            ];
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'colors' => $colors,
            'items' => $items,
            'total_projects' => $totalProjects,
        ];
    }

    /**
     * Projects by Service Type distribution for customer-visible (is_public = true) projects.
     *
     * @return array{
     *     labels: array<int, string>,
     *     values: array<int, int>,
     *     colors: array<int, string>,
     *     items: array<int, array<string, mixed>>,
     *     total_projects: int
     * }
     */
    public function getProjectsByServiceType(Customer $customer): array
    {
        $projectIds = $this->projectService->baseCustomerQuery($customer)
            ->pluck('projects.id')
            ->toArray();

        if (empty($projectIds)) {
            return [
                'labels' => [],
                'values' => [],
                'colors' => [],
                'items' => [],
                'total_projects' => 0,
            ];
        }

        $serviceTypeCounts = ProjectServiceType::query()
            ->whereIn('project_id', $projectIds)
            ->selectRaw('service_type_id, COUNT(DISTINCT project_id) as count')
            ->groupBy('service_type_id')
            ->pluck('count', 'service_type_id');

        $serviceTypes = $serviceTypeCounts->isNotEmpty()
            ? ServiceType::withTrashed()
                ->whereIn('id', $serviceTypeCounts->keys())
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'color'])
            : collect();

        $assignedProjectIds = ProjectServiceType::query()
            ->whereIn('project_id', $projectIds)
            ->distinct()
            ->pluck('project_id')
            ->toArray();

        $unassignedCount = count(array_diff($projectIds, $assignedProjectIds));

        $labels = [];
        $values = [];
        $colors = [];
        $items = [];

        foreach ($serviceTypes as $serviceType) {
            $count = (int) ($serviceTypeCounts->get($serviceType->id) ?? 0);
            if ($count === 0) {
                continue;
            }
            $color = $serviceType->color ?: '#3B82F6';

            $labels[] = $serviceType->name;
            $values[] = $count;
            $colors[] = $color;
            $items[] = [
                'id' => $serviceType->id,
                'name' => $serviceType->name,
                'code' => $serviceType->code,
                'count' => $count,
                'color' => $color,
            ];
        }

        if ($unassignedCount > 0) {
            $labels[] = 'Unassigned';
            $values[] = $unassignedCount;
            $colors[] = '#94A3B8';
            $items[] = [
                'id' => null,
                'name' => 'Unassigned',
                'code' => 'none',
                'count' => $unassignedCount,
                'color' => '#94A3B8',
            ];
        }

        return [
            'labels' => $labels,
            'values' => $values,
            'colors' => $colors,
            'items' => $items,
            'total_projects' => count($projectIds),
        ];
    }

    /**
     * Retrieve active urgent tickets for the right-side Urgent Ticket Notifications panel.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getUrgentTicketNotifications(Customer $customer, int $limit = 10): Collection
    {
        $tickets = $this->ticketService->baseCustomerQuery($customer)
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.subject',
                'tickets.project_id',
                'tickets.status_id',
                'tickets.priority',
                'tickets.is_read',
                'tickets.created_by_type',
                'tickets.last_public_activity_at',
                'tickets.created_at',
            ])
            ->with([
                'project:id,name,project_code,is_public',
                'status:id,name,color,type',
            ])
            ->withExists([
                'messages as has_unread_staff_reply' => function (Builder $messageQuery) {
                    $messageQuery
                        ->where('ticket_messages.message_type', TicketMessage::TYPE_STAFF_REPLY)
                        ->where('ticket_messages.is_internal', false)
                        ->where('ticket_messages.is_read', false);
                },
            ])
            ->where('tickets.priority', Ticket::PRIORITY_URGENT)
            ->whereHas('status', function (Builder $statusQuery) {
                $statusQuery->withTrashed()->whereNotIn('type', [
                    TicketStatus::TYPE_RESOLVED,
                    TicketStatus::TYPE_CLOSED,
                    TicketStatus::TYPE_CANCELLED,
                ]);
            })
            ->orderByDesc('tickets.last_public_activity_at')
            ->orderByDesc('tickets.created_at')
            ->limit($limit)
            ->get();

        return $tickets->map(function (Ticket $ticket): array {
            $hasUnread = (bool) $ticket->has_unread_staff_reply
                || (! $ticket->is_read && $ticket->created_by_type === User::class);

            $activityAt = $ticket->last_public_activity_at ?? $ticket->created_at;

            return [
                'id' => (int) $ticket->id,
                'ticket_number' => (string) $ticket->ticket_number,
                'subject' => (string) $ticket->subject,
                'project_name' => $ticket->project?->name ? (string) $ticket->project->name : null,
                'status_name' => $ticket->status?->name ? (string) $ticket->status->name : 'Open',
                'status_color' => $ticket->status?->color ?: '#EF4444',
                'is_unread' => $hasUnread,
                'relative_time' => $activityAt?->diffForHumans() ?? '',
                'url' => route('customer.tickets.show', $ticket->id),
            ];
        })->values();
    }
}
