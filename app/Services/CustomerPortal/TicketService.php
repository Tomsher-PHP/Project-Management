<?php

namespace App\Services\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\TicketService as CoreTicketService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TicketService
{
    public const DEFAULT_PER_PAGE = 10;

    public const ALLOWED_PER_PAGE = [5, 10, 15, 20, 25, 30, 50, 100];

    public const ALLOWED_SORT_COLUMNS = [
        'ticket_number',
        'subject',
        'priority',
        'created_at',
        'last_public_activity_at',
    ];

    /**
     * Project status types eligible for customer ticket creation.
     *
     * @var array<int, string>
     */
    private const ELIGIBLE_PROJECT_STATUS_TYPES = [
        ProjectStatus::TYPE_OPEN,
        ProjectStatus::TYPE_IN_PROGRESS,
        ProjectStatus::TYPE_COMPLETED,
    ];

    public function __construct(
        protected CoreTicketService $coreTicketService
    ) {}

    /**
     * Base ownership query for Customer Portal tickets.
     *
     * Enforces tickets.customer_id = $customer->id and excludes system project tickets,
     * while retaining historical access when a non-system project is later completed,
     * cancelled, inactive, or soft-deleted.
     */
    public function baseCustomerQuery(Customer $customer): Builder
    {
        return Ticket::query()
            ->forCustomer($customer)
            ->whereHas('project', function (Builder $projectQuery) {
                $projectQuery->withTrashed()->where('projects.is_system', false);
            });
    }

    /**
     * Reusable customer-owned ticket lookup for detail and reply flows.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findCustomerTicketOrFail(Customer $customer, int $ticketId): Ticket
    {
        return $this->baseCustomerQuery($customer)
            ->where('tickets.id', $ticketId)
            ->firstOrFail();
    }

    /**
     * Retrieve paginated, customer-scoped tickets mapped to a strict customer-safe allowlist.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getTickets(Customer $customer, array $filters = []): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::ALLOWED_PER_PAGE, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $query = $this->baseCustomerQuery($customer)
            ->select([
                'tickets.id',
                'tickets.ticket_number',
                'tickets.customer_id',
                'tickets.project_id',
                'tickets.category_id',
                'tickets.status_id',
                'tickets.subject',
                'tickets.priority',
                'tickets.created_by_type',
                'tickets.is_read',
                'tickets.last_public_activity_at',
                'tickets.created_at',
            ])
            ->with([
                'project:id,name,project_code,customer_id,is_active,deleted_at',
                'category:id,name,color,deleted_at',
                'status:id,name,color,type,deleted_at',
            ])
            ->withExists([
                'messages as has_unread_staff_reply' => function (Builder $messageQuery) {
                    $messageQuery
                        ->where('ticket_messages.message_type', TicketMessage::TYPE_STAFF_REPLY)
                        ->where('ticket_messages.is_internal', false)
                        ->where('ticket_messages.is_read', false);
                },
            ]);

        $this->applyFilters($query, $filters);

        $sortBy = $filters['sort_by'] ?? null;
        $sortDir = ($filters['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        if (is_string($sortBy) && in_array($sortBy, self::ALLOWED_SORT_COLUMNS, true)) {
            if ($sortBy === 'last_public_activity_at') {
                $query->orderByRaw('COALESCE(tickets.last_public_activity_at, tickets.created_at) ' . $sortDir)
                    ->orderByDesc('tickets.id');
            } else {
                $query->orderBy('tickets.' . $sortBy, $sortDir)
                    ->orderByDesc('tickets.id');
            }
        } else {
            $query->orderByRaw('COALESCE(tickets.last_public_activity_at, tickets.created_at) DESC')
                ->orderByDesc('tickets.id');
        }

        return $query
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Ticket $ticket): array => $this->transformTicketListItem($ticket, $customer));
    }

    /**
     * Compute customer-scoped ticket summary counts independently of active filters.
     *
     * @return array{total: int, open: int, awaiting_customer: int, resolved: int}
     */
    public function getTicketSummary(Customer $customer): array
    {
        $row = $this->baseCustomerQuery($customer)
            ->leftJoin('ticket_statuses', 'tickets.status_id', '=', 'ticket_statuses.id')
            ->selectRaw('COUNT(tickets.id) as total_count')
            ->selectRaw(
                'SUM(CASE WHEN ticket_statuses.type IN (?, ?, ?) THEN 1 ELSE 0 END) as open_count',
                [TicketStatus::TYPE_OPEN, TicketStatus::TYPE_IN_PROGRESS, TicketStatus::TYPE_ON_HOLD]
            )
            ->selectRaw(
                'SUM(CASE WHEN ticket_statuses.type = ? THEN 1 ELSE 0 END) as awaiting_customer_count',
                [TicketStatus::TYPE_AWAITING_CUSTOMER]
            )
            ->selectRaw(
                'SUM(CASE WHEN ticket_statuses.type IN (?, ?) THEN 1 ELSE 0 END) as resolved_count',
                [TicketStatus::TYPE_RESOLVED, TicketStatus::TYPE_CLOSED]
            )
            ->first();

        return [
            'total' => (int) ($row->total_count ?? 0),
            'open' => (int) ($row->open_count ?? 0),
            'awaiting_customer' => (int) ($row->awaiting_customer_count ?? 0),
            'resolved' => (int) ($row->resolved_count ?? 0),
        ];
    }

    /**
     * Count distinct customer-owned tickets that have unread communication for the customer.
     */
    public function getUnreadTicketCount(Customer $customer): int
    {
        return $this->baseCustomerQuery($customer)
            ->where(function (Builder $unreadQuery) {
                $unreadQuery
                    ->where(function (Builder $initialSubmissionQuery) {
                        $initialSubmissionQuery
                            ->where('tickets.is_read', false)
                            ->where('tickets.created_by_type', User::class);
                    })
                    ->orWhereHas('messages', function (Builder $messageQuery) {
                        $messageQuery
                            ->where('ticket_messages.message_type', TicketMessage::TYPE_STAFF_REPLY)
                            ->where('ticket_messages.is_internal', false)
                            ->where('ticket_messages.is_read', false);
                    });
            })
            ->count();
    }

    /**
     * Retrieve customer-safe filter dropdown options scoped strictly to the customer's tickets.
     *
     * @return array{
     *     projects: Collection<int, array{id: int, name: string, project_code: string}>,
     *     categories: Collection<int, array{id: int, name: string, color: string}>,
     *     statuses: Collection<int, array{id: int, name: string, color: string, type: string}>,
     *     status_types: array<string, string>,
     *     priorities: array<string, string>
     * }
     */
    public function getFilterOptions(Customer $customer): array
    {
        $baseQuery = $this->baseCustomerQuery($customer);

        $projectIds = (clone $baseQuery)->distinct()->pluck('tickets.project_id');
        $categoryIds = (clone $baseQuery)->distinct()->pluck('tickets.category_id');
        $statusIds = (clone $baseQuery)->distinct()->pluck('tickets.status_id');

        // Only expose projects still owned by this customer (never expose reassigned projects' new details)
        $projects = $projectIds->isEmpty()
            ? collect()
            : Project::query()
                ->whereIn('id', $projectIds)
                ->where('customer_id', $customer->getKey())
                ->where('is_system', false)
                ->orderBy('name')
                ->get(['id', 'name', 'project_code'])
                ->map(fn (Project $project): array => [
                    'id' => (int) $project->id,
                    'name' => (string) $project->name,
                    'project_code' => (string) $project->project_code,
                ])
                ->values();

        $categories = $categoryIds->isEmpty()
            ? collect()
            : TicketCategory::withTrashed()
                ->whereIn('id', $categoryIds)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color'])
                ->map(fn (TicketCategory $category): array => [
                    'id' => (int) $category->id,
                    'name' => (string) $category->name,
                    'color' => $this->sanitizeColor($category->color, '#64748B'),
                ])
                ->values();

        $statuses = $statusIds->isEmpty()
            ? collect()
            : TicketStatus::withTrashed()
                ->whereIn('id', $statusIds)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color', 'type'])
                ->map(fn (TicketStatus $status): array => [
                    'id' => (int) $status->id,
                    'name' => (string) $status->name,
                    'color' => $this->sanitizeColor($status->color, '#6B7280'),
                    'type' => (string) $status->type,
                ])
                ->values();

        return [
            'projects' => $projects,
            'categories' => $categories,
            'statuses' => $statuses,
            'status_types' => TicketStatus::types(),
            'priorities' => Ticket::priorityLabels(),
        ];
    }

    /**
     * Retrieve form dependencies for the Customer Portal Create Ticket form.
     *
     * @return array{
     *     projects: Collection<int, array{id: int, name: string, project_code: string}>,
     *     categories: Collection<int, array{id: int, name: string, color: string, is_default: bool}>,
     *     priorities: array<int, array{value: string, label: string, color: string, bg_class: string, bg_text: string, text_class: string}>,
     *     defaults: array{category_id: int|null, priority: string, project_id: int|null}
     * }
     */
    public function getCreateDependencies(Customer $customer, ?int $preselectedProjectId = null): array
    {
        $projects = $this->eligibleCustomerProjectsQuery($customer)
            ->orderBy('projects.name')
            ->get(['projects.id', 'projects.name', 'projects.project_code'])
            ->map(fn (Project $project): array => [
                'id' => (int) $project->id,
                'name' => (string) $project->name,
                'project_code' => (string) $project->project_code,
            ])
            ->values();

        $categories = TicketCategory::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'color', 'is_default'])
            ->map(fn (TicketCategory $category): array => [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
                'color' => $this->sanitizeColor($category->color, '#64748B'),
                'is_default' => (bool) $category->is_default,
            ])
            ->values();

        $defaultCategory = $categories->firstWhere('is_default', true);

        $priorities = collect(Ticket::priorities())
            ->map(fn (array $meta, string $value): array => [
                'value' => $value,
                'label' => $meta['label'],
                'color' => $meta['color'],
                'bg_class' => $meta['bg_class'],
                'bg_text' => $meta['bg_text'],
                'text_class' => $meta['text_class'],
            ])
            ->values()
            ->all();

        $validPreselectedProjectId = null;
        if ($preselectedProjectId !== null && $preselectedProjectId > 0) {
            $matched = $projects->firstWhere('id', $preselectedProjectId);
            if ($matched !== null) {
                $validPreselectedProjectId = (int) $matched['id'];
            }
        }

        return [
            'projects' => $projects,
            'categories' => $categories,
            'priorities' => $priorities,
            'defaults' => [
                'category_id' => $defaultCategory ? (int) $defaultCategory['id'] : null,
                'priority' => Ticket::DEFAULT_PRIORITY,
                'project_id' => $validPreselectedProjectId,
            ],
        ];
    }

    /**
     * Reusable query for projects owned by the customer that are eligible for new tickets.
     */
    public function eligibleCustomerProjectsQuery(Customer $customer): Builder
    {
        return Project::query()
            ->forCustomer($customer)
            ->whereHas('projectStatus', function (Builder $statusQuery) {
                $statusQuery->whereIn('type', self::ELIGIBLE_PROJECT_STATUS_TYPES);
            });
    }

    /**
     * Create a ticket for the authenticated customer via the shared core TicketService
     * and return a strictly allowlisted customer-safe payload.
     *
     * @param  array<string, mixed>  $data
     * @return array{id: int, ticket_number: string, subject: string, created_at: string}
     */
    public function createTicket(Customer $customer, array $data): array
    {
        $ticket = $this->coreTicketService->create($customer, $data);

        return [
            'id' => (int) $ticket->getKey(),
            'ticket_number' => (string) $ticket->ticket_number,
            'subject' => (string) $ticket->subject,
            'created_at' => AppServiceProvider::formatAppDateTime($ticket->created_at, '—'),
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
                $searchQuery->where('tickets.ticket_number', 'like', $pattern)
                    ->orWhere('tickets.subject', 'like', $pattern);
            });
        }

        if (! empty($filters['project_id'])) {
            $query->forProject((int) $filters['project_id']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('tickets.category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['status_id'])) {
            $query->where('tickets.status_id', (int) $filters['status_id']);
        }

        if (! empty($filters['status_type']) && array_key_exists($filters['status_type'], TicketStatus::types())) {
            $query->ofStatusType((string) $filters['status_type']);
        }

        if (! empty($filters['priority']) && array_key_exists($filters['priority'], Ticket::priorities())) {
            $query->ofPriority((string) $filters['priority']);
        }

        if (! empty($filters['created_from'])) {
            $query->whereDate('tickets.created_at', '>=', (string) $filters['created_from']);
        }

        if (! empty($filters['created_to'])) {
            $query->whereDate('tickets.created_at', '<=', (string) $filters['created_to']);
        }
    }

    /**
     * Map a Ticket model to an explicit customer-facing allowlist array.
     *
     * @return array<string, mixed>
     */
    protected function transformTicketListItem(Ticket $ticket, Customer $customer): array
    {
        $project = $ticket->project;
        if ($project && (int) $project->customer_id === (int) $customer->getKey() && ! $project->is_system) {
            $projectData = [
                'id' => $project->trashed() ? null : (int) $project->id,
                'name' => (string) $project->name,
                'project_code' => (string) $project->project_code,
                'is_restricted' => (bool) $project->trashed(),
            ];
        } else {
            // Project was reassigned to another customer or is unavailable; never expose new customer's project info.
            $projectData = [
                'id' => null,
                'name' => 'Archived Project',
                'project_code' => '—',
                'is_restricted' => true,
            ];
        }

        $category = $ticket->category;
        $categoryData = $category
            ? [
                'name' => (string) $category->name,
                'color' => $this->sanitizeColor($category->color, '#64748B'),
            ]
            : null;

        $status = $ticket->status;
        $statusData = $status
            ? [
                'name' => (string) $status->name,
                'color' => $this->sanitizeColor($status->color, '#6B7280'),
                'type' => (string) $status->type,
            ]
            : null;

        $hasUnreadInitial = ! $ticket->is_read && $ticket->created_by_type === User::class;
        $hasUnreadReply = (bool) ($ticket->has_unread_staff_reply ?? false);

        return [
            'id' => (int) $ticket->id,
            'ticket_number' => (string) $ticket->ticket_number,
            'subject' => (string) $ticket->subject,
            'project' => $projectData,
            'category' => $categoryData,
            'status' => $statusData,
            'priority' => [
                'value' => (string) $ticket->priority,
                'label' => $ticket->priority_label,
            ],
            'created_at' => AppServiceProvider::formatAppDateTime($ticket->created_at, '—'),
            'last_public_activity_at' => AppServiceProvider::formatAppDateTime(
                $ticket->last_public_activity_at ?? $ticket->created_at,
                '—'
            ),
            'has_unread' => $hasUnreadInitial || $hasUnreadReply,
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
