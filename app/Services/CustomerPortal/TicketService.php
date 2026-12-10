<?php

namespace App\Services\CustomerPortal;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\AttachmentService;
use App\Services\NotificationService;
use App\Services\TicketActivityService;
use App\Services\TicketLifecycleService;
use App\Services\TicketService as CoreTicketService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketService
{
    public const DEFAULT_PER_PAGE = 10;

    public const MAX_ATTACHMENTS = 5;

    public const ALLOWED_PER_PAGE = [5, 10, 15, 20, 25, 30, 50, 100];

    public const ALLOWED_SORT_COLUMNS = [
        'ticket_number',
        'subject',
        'project.name',
        'category.name',
        'priority',
        'status.name',
        'created_at',
        'last_public_activity_at',
    ];

    /**
     * Customer-visible activity action allowlist.
     *
     * @var array<int, string>
     */
    private const CUSTOMER_VISIBLE_ACTIONS = [
        TicketActivity::ACTION_CREATED,
        TicketActivity::ACTION_UPDATED,
        TicketActivity::ACTION_CATEGORY_CHANGED,
        TicketActivity::ACTION_PRIORITY_CHANGED,
        TicketActivity::ACTION_CUSTOMER_REPLIED,
        TicketActivity::ACTION_STAFF_REPLIED,
        TicketActivity::ACTION_STATUS_CHANGED,
        TicketActivity::ACTION_RESOLVED,
        TicketActivity::ACTION_REOPENED,
        TicketActivity::ACTION_CLOSED,
        TicketActivity::ACTION_CANCELLED,
    ];

    /**
     * Status types where customer replies are permitted.
     *
     * @var array<int, string>
     */
    private const REPLY_ELIGIBLE_STATUS_TYPES = [
        TicketStatus::TYPE_OPEN,
        TicketStatus::TYPE_IN_PROGRESS,
        TicketStatus::TYPE_AWAITING_CUSTOMER,
        TicketStatus::TYPE_ON_HOLD,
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

    protected string $filesystemDisk;

    public function __construct(
        protected CoreTicketService $coreTicketService,
        protected TicketActivityService $ticketActivityService,
        protected AttachmentService $attachmentService,
        protected TicketLifecycleService $ticketLifecycleService,
        protected NotificationService $notificationService
    ) {
        $this->filesystemDisk = (string) config('filesystems.default', 'public');
    }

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

    public function hasAnyTickets(Customer $customer): bool
    {
        return $this->baseCustomerQuery($customer)->exists();
    }

    /**
     * Determine whether a customer-owned project is eligible for new ticket creation.
     */
    public function isProjectEligibleForTickets(Customer $customer, int $projectId): bool
    {
        return $this->eligibleCustomerProjectsQuery($customer)
            ->whereKey($projectId)
            ->exists();
    }

    /**
     * Retrieve paginated, customer-scoped tickets for a specific customer-owned project.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getProjectTickets(Customer $customer, int $projectId, array $filters = []): LengthAwarePaginator
    {
        $filters['project_id'] = $projectId;

        return $this->getTickets($customer, $filters);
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
                'tickets.created_by_id',
                'tickets.is_read',
                'tickets.read_at',
                'tickets.first_staff_response_at',
                'tickets.last_public_activity_at',
                'tickets.created_at',
                'tickets.deleted_at',
            ])
            ->with([
                'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                'project.projectStatus:id,type,deleted_at',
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
                'messages as has_staff_reply' => function (Builder $messageQuery) {
                    $messageQuery
                        ->withTrashed()
                        ->where('ticket_messages.message_type', TicketMessage::TYPE_STAFF_REPLY);
                },
            ]);

        $this->applyFilters($query, $filters);

        $sortBy = $filters['sort_by'] ?? null;
        $sortDir = ($filters['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        if (is_string($sortBy) && in_array($sortBy, self::ALLOWED_SORT_COLUMNS, true)) {
            match ($sortBy) {
                'last_public_activity_at' => $query->orderByRaw('COALESCE(tickets.last_public_activity_at, tickets.created_at) ' . $sortDir),
                'project.name' => $query
                    ->leftJoin('projects as sort_projects', 'sort_projects.id', '=', 'tickets.project_id')
                    ->orderByRaw(
                        'CASE WHEN sort_projects.customer_id = ? AND sort_projects.is_system = 0 THEN sort_projects.name ELSE ? END ' . $sortDir,
                        [$customer->getKey(), 'Archived Project']
                    ),
                'category.name' => $query->orderBy(
                    TicketCategory::withTrashed()
                        ->select('name')
                        ->whereColumn('ticket_categories.id', 'tickets.category_id')
                        ->limit(1),
                    $sortDir
                ),
                'status.name' => $query->orderBy(
                    TicketStatus::withTrashed()
                        ->select('name')
                        ->whereColumn('ticket_statuses.id', 'tickets.status_id')
                        ->limit(1),
                    $sortDir
                ),
                'priority' => $query->orderByRaw(
                    "CASE tickets.priority WHEN 'low' THEN 1 WHEN 'medium' THEN 2 WHEN 'high' THEN 3 WHEN 'urgent' THEN 4 ELSE 5 END " . $sortDir
                ),
                default => $query->orderBy('tickets.' . $sortBy, $sortDir),
            };
            $query->orderByDesc('tickets.id');
        } else {
            $query->orderByRaw('COALESCE(tickets.last_public_activity_at, tickets.created_at) DESC')
                ->orderByDesc('tickets.id');
        }

        return $query
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn(Ticket $ticket): array => $this->transformTicketListItem($ticket, $customer));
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

        $categoryIds = (clone $baseQuery)->distinct()->pluck('tickets.category_id');
        $statusIds = (clone $baseQuery)->distinct()->pluck('tickets.status_id');

        // Only expose projects owned by this customer (never expose reassigned projects' new details)
        $projects = Project::query()
            ->forCustomer($customer)
            ->orderBy('name')
            ->get(['id', 'name', 'project_code'])
            ->map(fn(Project $project): array => [
                'id' => (int) $project->id,
                'name' => (string) $project->name,
                'project_code' => (string) $project->project_code,
            ])
            ->values();

        $categories = TicketCategory::withTrashed()
            ->where(function (Builder $q) use ($categoryIds) {
                $q->where('is_active', true)->whereNull('deleted_at');
                if ($categoryIds->isNotEmpty()) {
                    $q->orWhereIn('id', $categoryIds);
                }
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'color'])
            ->map(fn(TicketCategory $category): array => [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
                'color' => $this->sanitizeColor($category->color, '#64748B'),
            ])
            ->values();

        $statuses = TicketStatus::withTrashed()
            ->where(function (Builder $q) use ($statusIds) {
                $q->where('is_active', true)->whereNull('deleted_at');
                if ($statusIds->isNotEmpty()) {
                    $q->orWhereIn('id', $statusIds);
                }
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'color', 'type'])
            ->map(fn(TicketStatus $status): array => [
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
            ->map(fn(Project $project): array => [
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
            ->map(fn(TicketCategory $category): array => [
                'id' => (int) $category->id,
                'name' => (string) $category->name,
                'color' => $this->sanitizeColor($category->color, '#64748B'),
                'is_default' => (bool) $category->is_default,
            ])
            ->values();

        $defaultCategory = $categories->firstWhere('is_default', true);

        $priorities = collect(Ticket::priorities())
            ->map(fn(array $meta, string $value): array => [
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
    public function createTicket(Customer $customer, array $data, array $attachments = []): array
    {
        $ticket = $this->coreTicketService->create($customer, $data, $attachments);

        return [
            'id' => (int) $ticket->getKey(),
            'ticket_number' => (string) $ticket->ticket_number,
            'subject' => (string) $ticket->subject,
            'created_at' => AppServiceProvider::formatAppDateTime($ticket->created_at, '—'),
        ];
    }

    /**
     * Determine whether the authenticated customer is eligible to edit the given ticket.
     */
    public function canEditTicket(Ticket $ticket, Customer $customer): bool
    {
        if ($ticket->trashed()) {
            return false;
        }

        if ((int) $ticket->customer_id !== (int) $customer->getKey()) {
            return false;
        }

        if ($ticket->created_by_type !== Customer::class || (int) $ticket->created_by_id !== (int) $customer->getKey()) {
            return false;
        }

        if ((bool) $ticket->is_read || $ticket->read_at !== null) {
            return false;
        }

        if ($ticket->first_staff_response_at !== null) {
            return false;
        }

        $hasStaffReply = array_key_exists('has_staff_reply', $ticket->getAttributes())
            ? (bool) $ticket->getAttribute('has_staff_reply')
            : $ticket->messages()
            ->withTrashed()
            ->where('ticket_messages.message_type', TicketMessage::TYPE_STAFF_REPLY)
            ->exists();

        if ($hasStaffReply) {
            return false;
        }

        $status = $ticket->status;
        if (! $status || $status->type !== TicketStatus::TYPE_OPEN) {
            return false;
        }

        $project = $ticket->project;
        if (
            ! $project
            || $project->trashed()
            || ! $project->is_active
            || $project->is_system
            || (int) $project->customer_id !== (int) $customer->getKey()
        ) {
            return false;
        }

        $projectStatus = $project->projectStatus;

        return $projectStatus !== null
            && ! $projectStatus->trashed()
            && in_array($projectStatus->type, self::ELIGIBLE_PROJECT_STATUS_TYPES, true);
    }

    /**
     * Retrieve authorised Edit Ticket modal dependencies for a customer-owned ticket.
     *
     * @return array<string, mixed>
     */
    public function getEditDependencies(Customer $customer, int $ticketId): array
    {
        $ticket = $this->baseCustomerQuery($customer)
            ->with([
                'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                'project.projectStatus:id,type,deleted_at',
                'status:id,name,color,type,deleted_at',
                'category:id,name,color,is_active,deleted_at',
                'attachments' => function ($attachmentQuery) {
                    $attachmentQuery->where('is_active', true)->whereNull('deleted_at')->orderBy('id');
                },
            ])
            ->where('tickets.id', $ticketId)
            ->firstOrFail();

        if (! $this->canEditTicket($ticket, $customer)) {
            abort(403, 'This ticket can no longer be edited.');
        }

        $categories = TicketCategory::query()
            ->where(function (Builder $q) use ($ticket) {
                $q->where('is_active', true)
                    ->orWhere('id', $ticket->category_id);
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'color', 'is_default', 'is_active'])
            ->map(fn(TicketCategory $category): array => [
                'id' => (int) $category->id,
                'name' => (string) $category->name . (! $category->is_active ? ' (Inactive)' : ''),
                'color' => $this->sanitizeColor($category->color, '#64748B'),
                'is_default' => (bool) $category->is_default,
            ])
            ->values();

        $priorities = collect(Ticket::priorities())
            ->map(fn(array $meta, string $value): array => [
                'value' => $value,
                'label' => $meta['label'],
                'color' => $meta['color'],
                'bg_class' => $meta['bg_class'],
                'bg_text' => $meta['bg_text'],
                'text_class' => $meta['text_class'],
            ])
            ->values()
            ->all();

        return [
            'ticket' => [
                'id' => (int) $ticket->id,
                'ticket_number' => (string) $ticket->ticket_number,
                'subject' => (string) $ticket->subject,
                'description' => (string) $ticket->description,
                'category_id' => (int) $ticket->category_id,
                'priority' => (string) $ticket->priority,
                'project' => [
                    'id' => (int) $ticket->project->id,
                    'name' => (string) $ticket->project->name,
                    'project_code' => (string) $ticket->project->project_code,
                ],
                'attachments' => $this->transformAttachments($ticket->attachments, (int) $ticket->id),
            ],
            'categories' => $categories,
            'priorities' => $priorities,
        ];
    }

    /**
     * Update an eligible customer-owned ticket inside a row-locked transaction.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, \Illuminate\Http\UploadedFile>  $attachments
     * @param  array<int, int|string>  $removedAttachmentIds
     * @return array<string, mixed>
     */
    public function updateTicket(Customer $customer, int $ticketId, array $data, array $attachments = [], array $removedAttachmentIds = []): array
    {
        $uploadedFiles = [];
        $filesToDeleteAfterCommit = [];

        try {
            $result = DB::transaction(function () use (
                $customer,
                $ticketId,
                $data,
                $attachments,
                $removedAttachmentIds,
                &$uploadedFiles,
                &$filesToDeleteAfterCommit
            ): array {
                $locked = Ticket::query()
                    ->forCustomer($customer)
                    ->whereKey($ticketId)
                    ->with([
                        'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                        'project.projectStatus:id,type,deleted_at',
                        'status:id,name,color,type,deleted_at',
                    ])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $this->canEditTicket($locked, $customer)) {
                    abort(403, 'This ticket can no longer be edited.');
                }

                $newCategoryId = (int) $data['category_id'];
                if ($newCategoryId !== (int) $locked->category_id) {
                    $validNewCategory = TicketCategory::query()
                        ->active()
                        ->whereKey($newCategoryId)
                        ->exists();

                    if (! $validNewCategory) {
                        throw ValidationException::withMessages([
                            'category_id' => ['The selected ticket category is invalid or inactive.'],
                        ]);
                    }
                }

                $newSubject = trim((string) $data['subject']);
                $newDescription = CoreTicketService::sanitizeHtml((string) $data['description']);
                if (CoreTicketService::extractPlainText($newDescription) === '') {
                    throw ValidationException::withMessages([
                        'description' => ['The ticket description must contain meaningful content.'],
                    ]);
                }

                $newPriority = (string) $data['priority'];
                if (! array_key_exists($newPriority, Ticket::priorities())) {
                    throw ValidationException::withMessages([
                        'priority' => ['The selected ticket priority is invalid.'],
                    ]);
                }

                $removedIds = collect($removedAttachmentIds)
                    ->filter(fn($id) => is_numeric($id) && (int) $id > 0)
                    ->map(fn($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $existingAttachments = Attachment::query()
                    ->where('link_type', Ticket::class)
                    ->where('link_id', $locked->getKey())
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->get();

                $attachmentsToRemove = empty($removedIds)
                    ? collect()
                    : $existingAttachments->whereIn('id', $removedIds);

                $retainedCount = $existingAttachments->count() - $attachmentsToRemove->count();
                if (($retainedCount + count($attachments)) > self::MAX_ATTACHMENTS) {
                    throw ValidationException::withMessages([
                        'attachments' => ['A ticket may have at most ' . self::MAX_ATTACHMENTS . ' initial attachments.'],
                    ]);
                }

                $categoryChanged = $newCategoryId !== (int) $locked->category_id;
                $subjectChanged = $newSubject !== (string) $locked->subject;
                $descriptionChanged = $newDescription !== (string) $locked->description;
                $priorityChanged = $newPriority !== (string) $locked->priority;
                $attachmentsChanged = $attachmentsToRemove->isNotEmpty() || ! empty($attachments);

                if (! $categoryChanged && ! $subjectChanged && ! $descriptionChanged && ! $priorityChanged && ! $attachmentsChanged) {
                    return [
                        'id' => (int) $locked->id,
                        'ticket_number' => (string) $locked->ticket_number,
                        'subject' => (string) $locked->subject,
                        'updated' => false,
                    ];
                }

                $oldCategoryId = (int) $locked->category_id;
                $oldSubject = (string) $locked->subject;
                $oldPriority = (string) $locked->priority;
                $now = now()->utc();

                $locked->category_id = $newCategoryId;
                $locked->subject = $newSubject;
                $locked->description = $newDescription;
                $locked->priority = $newPriority;
                $locked->last_public_activity_at = $now;
                $locked->last_internal_activity_at = $now;
                $locked->save();

                foreach ($attachmentsToRemove as $attachment) {
                    if ($attachment->file_path) {
                        $filesToDeleteAfterCommit[] = [
                            'disk' => $attachment->disk ?? $this->filesystemDisk,
                            'path' => $attachment->file_path,
                        ];
                    }
                    $attachment->delete();
                }

                foreach ($attachments as $file) {
                    $uploaded = $this->attachmentService->upload(
                        $file,
                        'tickets/' . $locked->getKey(),
                        $locked,
                        $this->filesystemDisk,
                        'private',
                        false,
                        'ticket_initial',
                        true,
                        null
                    );

                    if (! $uploaded) {
                        throw new RuntimeException('Failed to store ticket attachment.');
                    }

                    $uploadedFiles[] = [
                        'disk' => $uploaded->disk ?? $this->filesystemDisk,
                        'path' => $uploaded->file_path,
                    ];
                }

                if ($categoryChanged) {
                    $this->ticketActivityService->record(
                        ticket: $locked,
                        action: TicketActivity::ACTION_CATEGORY_CHANGED,
                        actor: $customer,
                        description: 'Ticket category updated',
                        oldValues: ['category_id' => $oldCategoryId],
                        newValues: ['category_id' => $newCategoryId],
                        isInternal: false,
                        createdAt: $now
                    );
                }

                if ($priorityChanged) {
                    $this->ticketActivityService->record(
                        ticket: $locked,
                        action: TicketActivity::ACTION_PRIORITY_CHANGED,
                        actor: $customer,
                        description: 'Ticket priority updated',
                        oldValues: ['priority' => $oldPriority],
                        newValues: ['priority' => $newPriority],
                        isInternal: false,
                        createdAt: $now
                    );
                }

                if ($subjectChanged || $descriptionChanged || $attachmentsChanged) {
                    $oldVals = [];
                    $newVals = [];
                    if ($subjectChanged) {
                        $oldVals['subject'] = $oldSubject;
                        $newVals['subject'] = $newSubject;
                    }
                    if ($descriptionChanged) {
                        $newVals['description_updated'] = true;
                    }
                    if ($attachmentsChanged) {
                        $newVals['attachments_updated'] = true;
                    }

                    $this->ticketActivityService->record(
                        ticket: $locked,
                        action: TicketActivity::ACTION_UPDATED,
                        actor: $customer,
                        description: 'Ticket details updated',
                        oldValues: ! empty($oldVals) ? $oldVals : null,
                        newValues: $newVals,
                        isInternal: false,
                        createdAt: $now
                    );
                }

                return [
                    'id' => (int) $locked->id,
                    'ticket_number' => (string) $locked->ticket_number,
                    'subject' => (string) $locked->subject,
                    'updated' => true,
                ];
            });

            if (! empty($filesToDeleteAfterCommit)) {
                DB::afterCommit(function () use ($filesToDeleteAfterCommit): void {
                    foreach ($filesToDeleteAfterCommit as $fileMeta) {
                        if (! empty($fileMeta['path'])) {
                            Storage::disk($fileMeta['disk'])->delete($fileMeta['path']);
                        }
                    }
                });
            }

            return $result;
        } catch (\Throwable $exception) {
            foreach ($uploadedFiles as $fileMeta) {
                if (! empty($fileMeta['path'])) {
                    Storage::disk($fileMeta['disk'])->delete($fileMeta['path']);
                }
            }

            throw $exception;
        }
    }

    /**
     * Retrieve complete customer-safe ticket details, paginated public conversation,
     * public activities, and unread acknowledgment context.
     *
     * @return array<string, mixed>
     */
    public function getTicketDetails(Customer $customer, int $ticketId, int $messagesPerPage = 20, int $messagesPage = 1): array
    {
        $ticket = $this->baseCustomerQuery($customer)
            ->with([
                'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                'project.projectStatus:id,type,deleted_at',
                'category:id,name,color,deleted_at',
                'status:id,name,color,type,deleted_at',
                'attachments' => function ($attachmentQuery) {
                    $attachmentQuery->where('is_active', true)->whereNull('deleted_at')->orderBy('id');
                },
            ])
            ->where('tickets.id', $ticketId)
            ->firstOrFail();

        $perPage = max(1, min(50, $messagesPerPage));
        $messagesPaginator = $ticket->publicMessages()
            ->whereIn('ticket_messages.message_type', [TicketMessage::TYPE_CUSTOMER_REPLY, TicketMessage::TYPE_STAFF_REPLY])
            ->chronological()
            ->with([
                'attachments' => function ($attachmentQuery) {
                    $attachmentQuery->where('is_active', true)->whereNull('deleted_at')->orderBy('id');
                },
            ])
            ->paginate($perPage, ['*'], 'messages_page', max(1, $messagesPage))
            ->withQueryString();

        $unreadMessageIds = [];
        $messages = $messagesPaginator->through(function (TicketMessage $message) use ($customer, $ticket, &$unreadMessageIds): array {
            $isCustomer = $message->message_type === TicketMessage::TYPE_CUSTOMER_REPLY
                && $message->author_type === Customer::class;

            if (! $isCustomer && $message->message_type === TicketMessage::TYPE_STAFF_REPLY && ! $message->is_read) {
                $unreadMessageIds[] = (int) $message->id;
            }

            return [
                'id' => (int) $message->id,
                'message_type' => (string) $message->message_type,
                'is_customer' => $isCustomer,
                'author_label' => $isCustomer ? ($customer->name ?: 'You') : 'Support Team',
                'body' => (string) $message->body,
                'created_at' => AppServiceProvider::formatAppDateTime($message->created_at, '—'),
                'attachments' => $this->transformAttachments($message->attachments, (int) $ticket->id),
            ];
        });

        $activities = $ticket->publicActivities()
            ->whereIn('ticket_activities.action', self::CUSTOMER_VISIBLE_ACTIONS)
            ->chronological()
            ->limit(100)
            ->get()
            ->map(fn(TicketActivity $activity): array => $this->transformPublicActivity($activity, $customer))
            ->values();

        $project = $ticket->project;
        if ($project && (int) $project->customer_id === (int) $customer->getKey() && ! $project->is_system) {
            $projectData = [
                'id' => $project->trashed() ? null : (int) $project->id,
                'name' => (string) $project->name,
                'project_code' => (string) $project->project_code,
                'is_restricted' => (bool) $project->trashed(),
            ];
        } else {
            $projectData = [
                'id' => null,
                'name' => 'Archived Project',
                'project_code' => '—',
                'is_restricted' => true,
            ];
        }

        $unreadInitial = ! $ticket->is_read && $ticket->created_by_type === User::class;
        $actions = $this->getLifecycleActions($ticket, $customer);

        return [
            'ticket' => [
                'id' => (int) $ticket->id,
                'ticket_number' => (string) $ticket->ticket_number,
                'subject' => (string) $ticket->subject,
                'description' => (string) $ticket->description,
                'project' => $projectData,
                'category' => $ticket->category ? [
                    'name' => (string) $ticket->category->name,
                    'color' => $this->sanitizeColor($ticket->category->color, '#64748B'),
                ] : null,
                'status' => $ticket->status ? [
                    'name' => (string) $ticket->status->name,
                    'color' => $this->sanitizeColor($ticket->status->color, '#6B7280'),
                    'type' => (string) $ticket->status->type,
                ] : null,
                'priority' => [
                    'value' => (string) $ticket->priority,
                    'label' => $ticket->priority_label,
                    'meta' => $ticket->priority_meta,
                ],
                'created_at' => AppServiceProvider::formatAppDateTime($ticket->created_at, '—'),
                'last_public_activity_at' => AppServiceProvider::formatAppDateTime(
                    $ticket->last_public_activity_at ?? $ticket->created_at,
                    '—'
                ),
                'attachments' => $this->transformAttachments($ticket->attachments, (int) $ticket->id),
                'can_edit' => $actions['can_edit'],
                'can_reply' => $actions['can_reply'],
                'can_cancel' => $actions['can_cancel'],
                'can_confirm_resolution' => $actions['can_confirm_resolution'],
                'can_reopen' => $actions['can_reopen'],
                'actions' => $actions,
            ],
            'actions' => $actions,
            'messages' => $messages,
            'activities' => $activities,
            'unread' => [
                'has_unread' => $unreadInitial || ! empty($unreadMessageIds),
                'acknowledge_initial' => $unreadInitial,
                'message_ids' => $unreadMessageIds,
            ],
        ];
    }

    /**
     * Validate shared customer account, ticket ownership, and project eligibility for lifecycle mutations.
     */
    protected function isCustomerAndProjectEligibleForLifecycle(Ticket $ticket, Customer $customer): bool
    {
        if ($ticket->trashed()) {
            return false;
        }

        if ((int) $ticket->customer_id !== (int) $customer->getKey()) {
            return false;
        }

        if (! $customer->is_active || ! $customer->login_enabled || $customer->trashed()) {
            return false;
        }

        $project = $ticket->project;
        if (
            ! $project
            || $project->trashed()
            || ! $project->is_active
            || $project->is_system
            || (int) $project->customer_id !== (int) $customer->getKey()
        ) {
            return false;
        }

        $projectStatus = $project->projectStatus;

        return $projectStatus !== null
            && ! $projectStatus->trashed()
            && in_array($projectStatus->type, self::ELIGIBLE_PROJECT_STATUS_TYPES, true);
    }

    /**
     * Determine whether the authenticated customer can post a reply to the ticket.
     */
    public function canReplyTicket(Ticket $ticket, Customer $customer): bool
    {
        if (! $this->isCustomerAndProjectEligibleForLifecycle($ticket, $customer)) {
            return false;
        }

        $status = $ticket->status;

        return $status !== null && in_array($status->type, self::REPLY_ELIGIBLE_STATUS_TYPES, true);
    }

    /**
     * Determine whether the authenticated customer can confirm resolution on a resolved ticket.
     */
    public function canConfirmResolution(Ticket $ticket, Customer $customer): bool
    {
        if (! $this->isCustomerAndProjectEligibleForLifecycle($ticket, $customer)) {
            return false;
        }

        if ($ticket->status?->type !== TicketStatus::TYPE_RESOLVED) {
            return false;
        }

        return $this->ticketLifecycleService->resolveTargetStatus(TicketStatus::TYPE_CLOSED) !== null;
    }

    /**
     * Determine whether the authenticated customer can reopen a resolved ticket.
     */
    public function canReopenTicket(Ticket $ticket, Customer $customer): bool
    {
        if (! $this->isCustomerAndProjectEligibleForLifecycle($ticket, $customer)) {
            return false;
        }

        if ($ticket->status?->type !== TicketStatus::TYPE_RESOLVED) {
            return false;
        }

        return $this->ticketLifecycleService->resolveTargetStatus(TicketStatus::TYPE_OPEN) !== null;
    }

    /**
     * Determine whether the authenticated customer can cancel an eligible unread open ticket.
     */
    public function canCancelTicket(Ticket $ticket, Customer $customer): bool
    {
        if (! $this->isCustomerAndProjectEligibleForLifecycle($ticket, $customer)) {
            return false;
        }

        if (! $this->canEditTicket($ticket, $customer)) {
            return false;
        }

        return $this->ticketLifecycleService->resolveTargetStatus(TicketStatus::TYPE_CANCELLED) !== null;
    }

    /**
     * Build customer-safe lifecycle action eligibility flags from service business rules.
     *
     * @return array{
     *     can_edit: bool,
     *     can_reply: bool,
     *     can_cancel: bool,
     *     can_confirm_resolution: bool,
     *     can_reopen: bool
     * }
     */
    public function getLifecycleActions(Ticket $ticket, Customer $customer): array
    {
        return [
            'can_edit' => $this->canEditTicket($ticket, $customer),
            'can_reply' => $this->canReplyTicket($ticket, $customer),
            'can_cancel' => $this->canCancelTicket($ticket, $customer),
            'can_confirm_resolution' => $this->canConfirmResolution($ticket, $customer),
            'can_reopen' => $this->canReopenTicket($ticket, $customer),
        ];
    }

    /**
     * Post a customer reply with optional private attachments inside a locked transaction.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, \Illuminate\Http\UploadedFile>  $attachments
     * @return array<string, mixed>
     */
    public function replyToTicket(Customer $customer, int $ticketId, array $data, array $attachments = []): array
    {
        $uploadedFiles = [];

        try {
            $result = DB::transaction(function () use ($customer, $ticketId, $data, $attachments, &$uploadedFiles): array {
                $locked = Ticket::query()
                    ->forCustomer($customer)
                    ->whereKey($ticketId)
                    ->with([
                        'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                        'project.projectStatus:id,type,deleted_at',
                        'status:id,name,color,type,deleted_at',
                    ])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $this->canReplyTicket($locked, $customer)) {
                    abort(403, 'You cannot reply to this ticket in its current state.');
                }

                $sanitizedBody = CoreTicketService::sanitizeHtml((string) ($data['body'] ?? ''));
                if (CoreTicketService::extractPlainText($sanitizedBody) === '') {
                    throw ValidationException::withMessages([
                        'body' => ['Please enter a reply message.'],
                    ]);
                }

                if (count($attachments) > self::MAX_ATTACHMENTS) {
                    throw ValidationException::withMessages([
                        'attachments' => ['You may upload at most ' . self::MAX_ATTACHMENTS . ' attachments per reply.'],
                    ]);
                }

                $now = now()->utc();

                $message = TicketMessage::create([
                    'ticket_id' => $locked->getKey(),
                    'author_type' => Customer::class,
                    'author_id' => $customer->getKey(),
                    'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
                    'body' => $sanitizedBody,
                    'is_internal' => false,
                ]);

                foreach ($attachments as $file) {
                    $uploaded = $this->attachmentService->upload(
                        $file,
                        'tickets/' . $locked->getKey() . '/messages/' . $message->getKey(),
                        $message,
                        $this->filesystemDisk,
                        'private',
                        false,
                        'ticket_reply',
                        true,
                        null
                    );

                    if (! $uploaded) {
                        throw new RuntimeException('Failed to store reply attachment.');
                    }

                    $uploadedFiles[] = [
                        'disk' => $uploaded->disk ?? $this->filesystemDisk,
                        'path' => $uploaded->file_path,
                    ];
                }

                $locked->last_customer_reply_at = $now;
                $locked->last_public_activity_at = $now;
                $locked->last_internal_activity_at = $now;
                $locked->save();

                $this->ticketActivityService->record(
                    ticket: $locked,
                    action: TicketActivity::ACTION_CUSTOMER_REPLIED,
                    actor: $customer,
                    description: 'Customer replied',
                    meta: ['message_id' => $message->getKey()],
                    isInternal: false,
                    createdAt: $now
                );

                $statusChangeData = null;
                if ($locked->status?->type === TicketStatus::TYPE_AWAITING_CUSTOMER) {
                    $oldStatusName = (string) ($locked->status?->name ?? 'Awaiting Customer');
                    $updatedTicket = $this->ticketLifecycleService->changeStatus(
                        ticket: $locked,
                        targetStatus: TicketStatus::TYPE_IN_PROGRESS,
                        actor: $customer,
                        options: [
                            'action' => TicketActivity::ACTION_STATUS_CHANGED,
                            'description' => 'Ticket status changed to In Progress after customer reply.',
                            'meta' => [
                                'trigger' => 'customer_reply',
                                'automatic' => true,
                            ],
                            'is_internal' => false,
                            'timestamp' => $now,
                        ]
                    );
                    $statusChangeData = [
                        'old_status' => $oldStatusName,
                        'new_status' => (string) ($updatedTicket->status?->name ?? 'In Progress'),
                    ];
                }

                return [
                    'message_id' => (int) $message->getKey(),
                    'ticket' => $locked,
                    'message_model' => $message,
                    'status_change' => $statusChangeData,
                ];
            });

            $this->notificationService->notifyTicketReply($result['ticket'], $result['message_model'], $customer);

            if (! empty($result['status_change'])) {
                $this->notificationService->notifyTicketStatusChanged(
                    $result['ticket'],
                    $customer,
                    $result['status_change']['old_status'],
                    $result['status_change']['new_status']
                );
            }

            return [
                'message_id' => $result['message_id'],
            ];
        } catch (\Throwable $exception) {
            foreach ($uploadedFiles as $fileMeta) {
                if (! empty($fileMeta['path'])) {
                    Storage::disk($fileMeta['disk'])->delete($fileMeta['path']);
                }
            }

            throw $exception;
        }
    }

    /**
     * Confirm resolution of a resolved customer ticket, transitioning it to Closed.
     *
     * @return array<string, mixed>
     */
    public function confirmResolution(Customer $customer, int $ticketId): array
    {
        $result = DB::transaction(function () use ($customer, $ticketId): array {
            $locked = $this->lockCustomerTicketForLifecycle($customer, $ticketId);

            if (
                ! $this->isCustomerAndProjectEligibleForLifecycle($locked, $customer)
                || $locked->status?->type !== TicketStatus::TYPE_RESOLVED
            ) {
                abort(403, 'You cannot confirm resolution for this ticket in its current state.');
            }

            $oldStatusName = (string) ($locked->status?->name ?? 'Resolved');
            $updated = $this->ticketLifecycleService->close($locked, $customer);
            $newStatusName = (string) ($updated->status?->name ?? 'Closed');

            return [
                'response' => $this->formatLifecycleResponse($updated, $customer),
                'ticket' => $updated,
                'old_status' => $oldStatusName,
                'new_status' => $newStatusName,
            ];
        });

        $this->notificationService->notifyTicketStatusChanged(
            $result['ticket'],
            $customer,
            $result['old_status'],
            $result['new_status']
        );

        return $result['response'];
    }

    /**
     * Reopen a resolved customer ticket with a required public reopening reason and optional attachments.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, \Illuminate\Http\UploadedFile>  $attachments
     * @return array<string, mixed>
     */
    public function reopenTicket(Customer $customer, int $ticketId, array $data, array $attachments = []): array
    {
        $uploadedFiles = [];

        try {
            $result = DB::transaction(function () use ($customer, $ticketId, $data, $attachments, &$uploadedFiles): array {
                $locked = $this->lockCustomerTicketForLifecycle($customer, $ticketId);

                if (
                    ! $this->isCustomerAndProjectEligibleForLifecycle($locked, $customer)
                    || $locked->status?->type !== TicketStatus::TYPE_RESOLVED
                ) {
                    abort(403, 'You cannot reopen this ticket in its current state.');
                }

                $sanitizedReason = CoreTicketService::sanitizeHtml((string) ($data['reason'] ?? ''));
                if (CoreTicketService::extractPlainText($sanitizedReason) === '') {
                    throw ValidationException::withMessages([
                        'reason' => ['Please enter a reason for reopening this ticket.'],
                    ]);
                }

                if (count($attachments) > self::MAX_ATTACHMENTS) {
                    throw ValidationException::withMessages([
                        'attachments' => ['You may upload at most ' . self::MAX_ATTACHMENTS . ' attachments when reopening.'],
                    ]);
                }

                $now = now()->utc();

                $oldStatusName = (string) ($locked->status?->name ?? 'Resolved');
                $updated = $this->ticketLifecycleService->reopen($locked, $customer, [
                    'timestamp' => $now,
                ]);
                $newStatusName = (string) ($updated->status?->name ?? 'Open');

                $message = TicketMessage::create([
                    'ticket_id' => $updated->getKey(),
                    'author_type' => Customer::class,
                    'author_id' => $customer->getKey(),
                    'message_type' => TicketMessage::TYPE_CUSTOMER_REPLY,
                    'body' => $sanitizedReason,
                    'is_internal' => false,
                    'is_read' => false,
                    'read_at' => null,
                ]);

                foreach ($attachments as $file) {
                    $uploaded = $this->attachmentService->upload(
                        $file,
                        'tickets/' . $updated->getKey() . '/messages/' . $message->getKey(),
                        $message,
                        $this->filesystemDisk,
                        'private',
                        false,
                        'ticket_reply',
                        true,
                        null
                    );

                    if (! $uploaded) {
                        throw new RuntimeException('Failed to store reopening attachment.');
                    }

                    $uploadedFiles[] = [
                        'disk' => $uploaded->disk ?? $this->filesystemDisk,
                        'path' => $uploaded->file_path,
                    ];
                }

                $updated->last_customer_reply_at = $now;
                $updated->save();

                $this->ticketActivityService->record(
                    ticket: $updated,
                    action: TicketActivity::ACTION_CUSTOMER_REPLIED,
                    actor: $customer,
                    description: 'Customer replied',
                    meta: ['message_id' => $message->getKey()],
                    isInternal: false,
                    createdAt: $now
                );

                return [
                    'response' => array_merge($this->formatLifecycleResponse($updated, $customer), [
                        'message_id' => (int) $message->getKey(),
                    ]),
                    'ticket' => $updated,
                    'old_status' => $oldStatusName,
                    'new_status' => $newStatusName,
                ];
            });

            $this->notificationService->notifyTicketStatusChanged(
                $result['ticket'],
                $customer,
                $result['old_status'],
                $result['new_status']
            );

            return $result['response'];
        } catch (\Throwable $exception) {
            foreach ($uploadedFiles as $fileMeta) {
                if (! empty($fileMeta['path'])) {
                    Storage::disk($fileMeta['disk'])->delete($fileMeta['path']);
                }
            }

            throw $exception;
        }
    }

    /**
     * Cancel an eligible unread open customer ticket without deleting it.
     *
     * @return array<string, mixed>
     */
    public function cancelTicket(Customer $customer, int $ticketId): array
    {
        $result = DB::transaction(function () use ($customer, $ticketId): array {
            $locked = $this->lockCustomerTicketForLifecycle($customer, $ticketId);

            if (
                ! $this->isCustomerAndProjectEligibleForLifecycle($locked, $customer)
                || ! $this->canEditTicket($locked, $customer)
            ) {
                abort(403, 'You cannot cancel this ticket in its current state.');
            }

            $oldStatusName = (string) ($locked->status?->name ?? 'Open');
            $updated = $this->ticketLifecycleService->cancel($locked, $customer);
            $newStatusName = (string) ($updated->status?->name ?? 'Cancelled');

            return [
                'response' => $this->formatLifecycleResponse($updated, $customer),
                'ticket' => $updated,
                'old_status' => $oldStatusName,
                'new_status' => $newStatusName,
            ];
        });

        $this->notificationService->notifyTicketStatusChanged(
            $result['ticket'],
            $customer,
            $result['old_status'],
            $result['new_status']
        );

        return $result['response'];
    }

    /**
     * Lock a customer-owned non-system-project ticket row for lifecycle transitions.
     */
    protected function lockCustomerTicketForLifecycle(Customer $customer, int $ticketId): Ticket
    {
        return $this->baseCustomerQuery($customer)
            ->whereKey($ticketId)
            ->with([
                'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                'project.projectStatus:id,type,deleted_at',
                'status:id,name,color,type,deleted_at',
            ])
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Build a customer-safe lifecycle response payload.
     *
     * @return array<string, mixed>
     */
    protected function formatLifecycleResponse(Ticket $ticket, Customer $customer): array
    {
        $ticket->loadMissing([
            'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
            'project.projectStatus:id,type,deleted_at',
            'status:id,name,color,type,deleted_at',
        ]);

        return [
            'ticket_id' => (int) $ticket->getKey(),
            'status' => $ticket->status ? [
                'name' => (string) $ticket->status->name,
                'color' => $this->sanitizeColor($ticket->status->color, '#6B7280'),
                'type' => (string) $ticket->status->type,
            ] : null,
            'actions' => $this->getLifecycleActions($ticket, $customer),
        ];
    }

    /**
     * Stream an authorised ticket or public-message attachment download to the customer.
     */
    public function downloadCustomerAttachment(Customer $customer, int $ticketId, int $attachmentId): StreamedResponse
    {
        $ticket = $this->findCustomerTicketOrFail($customer, $ticketId);

        $attachment = Attachment::query()
            ->whereKey($attachmentId)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->firstOrFail();

        $isAuthorized = false;

        if ($attachment->link_type === Ticket::class && (int) $attachment->link_id === (int) $ticket->getKey()) {
            $isAuthorized = true;
        } elseif ($attachment->link_type === TicketMessage::class) {
            $isAuthorized = TicketMessage::query()
                ->whereKey($attachment->link_id)
                ->where('ticket_id', $ticket->getKey())
                ->where('is_internal', false)
                ->where('message_type', '!=', TicketMessage::TYPE_INTERNAL_NOTE)
                ->whereNull('deleted_at')
                ->exists();
        }

        abort_unless($isAuthorized, 404);

        return $this->attachmentService->download($attachment, true);
    }

    /**
     * Remove an eligible initial ticket attachment while the ticket remains editable.
     *
     * @return array{deleted: bool}
     */
    public function destroyInitialAttachment(Customer $customer, int $ticketId, int $attachmentId): array
    {
        $fileToDelete = null;

        $result = DB::transaction(function () use ($customer, $ticketId, $attachmentId, &$fileToDelete): array {
            $locked = Ticket::query()
                ->forCustomer($customer)
                ->whereKey($ticketId)
                ->with([
                    'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                    'project.projectStatus:id,type,deleted_at',
                    'status:id,name,color,type,deleted_at',
                ])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canEditTicket($locked, $customer)) {
                abort(403, 'Attachments can no longer be removed from this ticket.');
            }

            $attachment = Attachment::query()
                ->whereKey($attachmentId)
                ->where('link_type', Ticket::class)
                ->where('link_id', $locked->getKey())
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->firstOrFail();

            if ($attachment->file_path) {
                $fileToDelete = [
                    'disk' => $attachment->disk ?? $this->filesystemDisk,
                    'path' => $attachment->file_path,
                ];
            }

            $attachment->delete();

            $now = now()->utc();
            $locked->last_public_activity_at = $now;
            $locked->last_internal_activity_at = $now;
            $locked->save();

            $this->ticketActivityService->record(
                ticket: $locked,
                action: TicketActivity::ACTION_UPDATED,
                actor: $customer,
                description: 'Ticket attachment removed',
                newValues: ['attachments_updated' => true],
                isInternal: false,
                createdAt: $now
            );

            return ['deleted' => true];
        });

        if ($fileToDelete && ! empty($fileToDelete['path'])) {
            DB::afterCommit(function () use ($fileToDelete): void {
                Storage::disk($fileToDelete['disk'])->delete($fileToDelete['path']);
            });
        }

        return $result;
    }

    /**
     * Idempotently acknowledge displayed unread customer-facing ticket communication
     * without mutating activity timestamps or updated_at.
     *
     * @param  array<int, int|string>  $messageIds
     * @return array{unread_count: int, ticket_has_unread: bool}
     */
    public function markAsRead(Customer $customer, int $ticketId, array $messageIds = [], bool $acknowledgeInitial = true): array
    {
        DB::transaction(function () use ($customer, $ticketId, $messageIds, $acknowledgeInitial): void {
            $locked = Ticket::query()
                ->forCustomer($customer)
                ->whereKey($ticketId)
                ->whereHas('project', function (Builder $projectQuery) {
                    $projectQuery->withTrashed()->where('projects.is_system', false);
                })
                ->lockForUpdate()
                ->firstOrFail();

            $now = now()->utc();

            if ($acknowledgeInitial && ! $locked->is_read && $locked->created_by_type === User::class) {
                DB::table('tickets')
                    ->where('id', $locked->getKey())
                    ->where('customer_id', $customer->getKey())
                    ->where('created_by_type', User::class)
                    ->where('is_read', false)
                    ->update([
                        'is_read' => true,
                        'read_at' => $now,
                    ]);
            }

            $validIds = collect($messageIds)
                ->filter(fn($id) => is_numeric($id) && (int) $id > 0)
                ->map(fn($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (! empty($validIds)) {
                DB::table('ticket_messages')
                    ->where('ticket_id', $locked->getKey())
                    ->whereIn('id', $validIds)
                    ->where('message_type', TicketMessage::TYPE_STAFF_REPLY)
                    ->where('is_internal', false)
                    ->where('is_read', false)
                    ->whereNull('deleted_at')
                    ->update([
                        'is_read' => true,
                        'read_at' => $now,
                    ]);
            }
        });

        $ticketStillUnread = $this->baseCustomerQuery($customer)
            ->whereKey($ticketId)
            ->where(function (Builder $q) {
                $q->where(function (Builder $initial) {
                    $initial->where('tickets.is_read', false)
                        ->where('tickets.created_by_type', User::class);
                })->orWhereHas('messages', function (Builder $m) {
                    $m->where('ticket_messages.message_type', TicketMessage::TYPE_STAFF_REPLY)
                        ->where('ticket_messages.is_internal', false)
                        ->where('ticket_messages.is_read', false);
                });
            })
            ->exists();

        return [
            'unread_count' => $this->getUnreadTicketCount($customer),
            'ticket_has_unread' => $ticketStillUnread,
        ];
    }

    /**
     * Map Attachment models to a customer-safe array without exposing raw storage paths or disks.
     *
     * @param  Collection<int, Attachment>  $attachments
     * @return array<int, array<string, mixed>>
     */
    protected function transformAttachments(Collection $attachments, int $ticketId): array
    {
        return $attachments->map(fn(Attachment $attachment): array => [
            'id' => (int) $attachment->id,
            'name' => (string) ($attachment->original_name ?: $attachment->file_name),
            'size_formatted' => $this->formatFileSize((int) $attachment->file_size),
            'file_type' => (string) ($attachment->file_type ?? ''),
            'download_url' => route('customer.tickets.attachments.download', [
                'ticket' => $ticketId,
                'attachment' => $attachment->id,
            ]),
            'delete_url' => route('customer.tickets.attachments.destroy', [
                'ticket' => $ticketId,
                'attachment' => $attachment->id,
            ]),
        ])->values()->all();
    }

    /**
     * Map a public TicketActivity to a customer-safe timeline entry without raw JSON or staff IDs.
     *
     * @return array<string, mixed>
     */
    protected function transformPublicActivity(TicketActivity $activity, Customer $customer): array
    {
        $actorLabel = $activity->actor_type === Customer::class
            ? ($customer->name ?: 'You')
            : ($activity->actor_type === User::class ? 'Support Team' : 'System');

        $label = match ($activity->action) {
            TicketActivity::ACTION_CREATED => 'Ticket created',
            TicketActivity::ACTION_UPDATED => 'Ticket details updated',
            TicketActivity::ACTION_CATEGORY_CHANGED => 'Category updated',
            TicketActivity::ACTION_PRIORITY_CHANGED => 'Priority updated',
            TicketActivity::ACTION_CUSTOMER_REPLIED => 'Customer replied',
            TicketActivity::ACTION_STAFF_REPLIED => 'Support Team replied',
            TicketActivity::ACTION_STATUS_CHANGED => ($activity->meta['trigger'] ?? null) === 'customer_reply'
                ? 'Ticket status updated after customer reply'
                : 'Status updated',
            TicketActivity::ACTION_RESOLVED => 'Ticket resolved',
            TicketActivity::ACTION_REOPENED => 'Ticket reopened',
            TicketActivity::ACTION_CLOSED => $activity->actor_type === Customer::class
                ? 'Ticket closed after customer confirmation.'
                : 'Ticket closed',
            TicketActivity::ACTION_CANCELLED => $activity->actor_type === Customer::class
                ? 'Ticket cancelled by customer.'
                : 'Ticket cancelled',
            default => 'Ticket updated',
        };

        return [
            'id' => (int) $activity->id,
            'action' => (string) $activity->action,
            'label' => $label,
            'actor_label' => $actorLabel,
            'created_at' => AppServiceProvider::formatAppDateTime($activity->created_at, '—'),
        ];
    }

    protected function formatFileSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }

        return number_format(max(1, $bytes) / 1024, 1) . ' KB';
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

        if (! empty($filters['status_group']) && is_string($filters['status_group'])) {
            $groupTypes = match ($filters['status_group']) {
                'open' => [TicketStatus::TYPE_OPEN, TicketStatus::TYPE_IN_PROGRESS, TicketStatus::TYPE_ON_HOLD],
                'awaiting_customer' => [TicketStatus::TYPE_AWAITING_CUSTOMER],
                'resolved' => [TicketStatus::TYPE_RESOLVED, TicketStatus::TYPE_CLOSED],
                default => null,
            };

            if ($groupTypes !== null) {
                $query->whereHas('status', function (Builder $statusQuery) use ($groupTypes) {
                    $statusQuery->withTrashed()->whereIn('type', $groupTypes);
                });
            }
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
                'meta' => $ticket->priority_meta,
            ],
            'created_at' => AppServiceProvider::formatAppDateTime($ticket->created_at, '—'),
            'last_public_activity_at' => AppServiceProvider::formatAppDateTime(
                $ticket->last_public_activity_at ?? $ticket->created_at,
                '—'
            ),
            'has_unread' => $hasUnreadInitial || $hasUnreadReply,
            'created_by_customer' => $ticket->created_by_type === Customer::class,
            'is_read' => (bool) $ticket->is_read,
            'can_edit' => $this->canEditTicket($ticket, $customer),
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
