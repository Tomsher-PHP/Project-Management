<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketStatus;
use App\Models\TicketTask;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\CustomerPortal\TicketNotificationService as CustomerTicketNotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketService
{
    public const ALLOWED_PER_PAGE = [10, 15, 20, 25, 30, 50, 100];

    public const ALLOWED_SORT_COLUMNS = [
        'ticket_number',
        'subject',
        'customer.name',
        'project.name',
        'category.name',
        'priority',
        'assignee.name',
        'status.name',
        'last_internal_activity_at',
    ];

    /**
     * Allowlisted sortable columns for ticket listing.
     *
     * @var array<int, string>
     */
    private const SORTABLE_COLUMNS = self::ALLOWED_SORT_COLUMNS;

    /**
     * Project status types eligible for new ticket creation.
     *
     * @var array<int, string>
     */
    private const ELIGIBLE_PROJECT_STATUS_TYPES = [
        ProjectStatus::TYPE_OPEN,
        ProjectStatus::TYPE_IN_PROGRESS,
        ProjectStatus::TYPE_COMPLETED,
    ];

    /**
     * Ticket status types that disallow creating new tasks.
     *
     * @var array<int, string>
     */
    public const TASK_CREATION_RESTRICTED_STATUS_TYPES = [
        TicketStatus::TYPE_RESOLVED,
        TicketStatus::TYPE_CLOSED,
        TicketStatus::TYPE_CANCELLED,
    ];

    /**
     * Assignment role priority order for automatic initial assignment.
     *
     * @var array<int, string>
     */
    private const INITIAL_ASSIGNMENT_ROLES = [
        'team_leader',
        'coordinator',
        'manager',
    ];

    protected string $filesystemDisk;

    public function __construct(
        protected TicketActivityService $ticketActivityService,
        protected AttachmentService $attachmentService,
        protected TicketLifecycleService $ticketLifecycleService,
        protected NotificationService $notificationService,
        protected TaskServices $taskServices
    ) {
        $this->filesystemDisk = (string) config('filesystems.default', 'public');
    }

    /**
     * Base query for tickets accessible to the given internal employee.
     */
    public function accessibleQuery(User $user, ?Project $project = null): Builder
    {
        $query = Ticket::query()->accessibleBy($user);

        if ($project !== null) {
            $query->where('tickets.project_id', $project->getKey());
        }

        return $query;
    }

    /**
     * Find an accessible ticket by ID or fail with 404.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findAccessibleOrFail(User $user, int $ticketId): Ticket
    {
        return $this->accessibleQuery($user)
            ->with([
                'customer:id,name,customer_code',
                'project:id,name,project_code,status_id',
                'category:id,name,color',
                'status:id,name,color,type',
                'assignee:id,name',
            ])
            ->where('tickets.id', $ticketId)
            ->firstOrFail();
    }

    /**
     * List accessible tickets with search, allowlisted filters, sorting, and pagination.
     *
     * @param  array<string, mixed>  $filters
     */
    public function list(User $user, array $filters = [], ?int $perPage = null, ?Project $project = null): LengthAwarePaginator
    {
        $resolvedPerPage = $perPage ?? (int) config('constants.per_page_count', 20);
        if ($resolvedPerPage < 1) {
            $resolvedPerPage = (int) config('constants.per_page_count', 20);
        }

        if ($project !== null) {
            unset($filters['project_id'], $filters['customer_id']);
        }

        $query = $this->accessibleQuery($user, $project)
            ->select('tickets.*')
            ->with([
                'customer:id,name,customer_code',
                'project:id,name,project_code,status_id',
                'category:id,name,color',
                'status:id,name,color,type',
                'assignee:id,name',
            ])
            ->withExists([
                'messages as has_unread_customer_reply' => function (Builder $messageQuery) {
                    $messageQuery->where('ticket_messages.message_type', TicketMessage::TYPE_CUSTOMER_REPLY)
                        ->where('ticket_messages.is_internal', false)
                        ->where('ticket_messages.is_read', false)
                        ->whereNull('ticket_messages.deleted_at');
                },
            ]);

        if (! empty($filters['search']) && is_string($filters['search'])) {
            $query->filter([
                'search' => trim($filters['search']),
                'search_condition' => $filters['search_condition'] ?? 'contains',
            ]);
        }

        $this->applyListingFilters($query, $filters);
        $this->applyListingSorting($query, $filters);

        return $query->paginate($resolvedPerPage)->withQueryString();
    }

    /**
     * Compute accessible ticket summary counts grouped by TicketStatus static type.
     *
     * @return array<string, int>
     */
    public function getSummaryCounts(User $user, ?Project $project = null): array
    {
        $countsByType = $this->accessibleQuery($user, $project)
            ->join('ticket_statuses', 'tickets.status_id', '=', 'ticket_statuses.id')
            ->selectRaw('ticket_statuses.type as status_type, COUNT(tickets.id) as aggregate_count')
            ->groupBy('ticket_statuses.type')
            ->pluck('aggregate_count', 'status_type');

        $summary = [
            'total' => 0,
            TicketStatus::TYPE_OPEN => (int) ($countsByType[TicketStatus::TYPE_OPEN] ?? 0),
            TicketStatus::TYPE_IN_PROGRESS => (int) ($countsByType[TicketStatus::TYPE_IN_PROGRESS] ?? 0),
            TicketStatus::TYPE_AWAITING_CUSTOMER => (int) ($countsByType[TicketStatus::TYPE_AWAITING_CUSTOMER] ?? 0),
            TicketStatus::TYPE_ON_HOLD => (int) ($countsByType[TicketStatus::TYPE_ON_HOLD] ?? 0),
            TicketStatus::TYPE_RESOLVED => (int) ($countsByType[TicketStatus::TYPE_RESOLVED] ?? 0),
            TicketStatus::TYPE_CLOSED => (int) ($countsByType[TicketStatus::TYPE_CLOSED] ?? 0),
            TicketStatus::TYPE_CANCELLED => (int) ($countsByType[TicketStatus::TYPE_CANCELLED] ?? 0),
        ];

        $summary['total'] = array_sum($summary);

        return $summary;
    }

    /**
     * Count accessible tickets with unread customer communication for the internal team.
     */
    public function getInternalUnreadTicketCount(User $user): int
    {
        $request = request();
        $cacheKey = 'internal_ticket_unread_count_' . $user->getKey();

        if ($request && $request->attributes->has($cacheKey)) {
            return (int) $request->attributes->get($cacheKey);
        }

        $count = (int) $this->accessibleQuery($user)
            ->where(function (Builder $unreadQuery) {
                $unreadQuery->where(function (Builder $initialQuery) {
                    $initialQuery->where('tickets.created_by_type', Customer::class)
                        ->where('tickets.is_read', false);
                })->orWhereHas('messages', function (Builder $messageQuery) {
                    $messageQuery->where('ticket_messages.message_type', TicketMessage::TYPE_CUSTOMER_REPLY)
                        ->where('ticket_messages.is_internal', false)
                        ->where('ticket_messages.is_read', false)
                        ->whereNull('ticket_messages.deleted_at');
                });
            })
            ->count();

        if ($request) {
            $request->attributes->set($cacheKey, $count);
        }

        return $count;
    }

    /**
     * Prepare scoped filter dropdown options for the administrator ticket listing.
     *
     * @return array<string, mixed>
     */
    public function getFilterOptions(User $user, ?int $selectedProjectId = null, ?Project $fixedProject = null): array
    {
        $customers = [];
        if ($fixedProject === null) {
            $accessibleCustomerIds = $this->accessibleQuery($user)
                ->distinct()
                ->pluck('tickets.customer_id');

            $accessibleProjectCustomerIds = Project::query()
                ->accessibleBy($user)
                ->whereNotNull('customer_id')
                ->distinct()
                ->pluck('customer_id');

            $customerIds = $accessibleCustomerIds->merge($accessibleProjectCustomerIds)->unique()->filter()->values();

            $customers = Customer::query()
                ->whereIn('id', $customerIds)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        }

        $usedCategoryIds = $this->accessibleQuery($user, $fixedProject)->distinct()->pluck('tickets.category_id');
        $categories = TicketCategory::query()
            ->where(function (Builder $q) use ($usedCategoryIds) {
                $q->where('is_active', true)->orWhereIn('id', $usedCategoryIds);
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        $usedStatusIds = $this->accessibleQuery($user, $fixedProject)->distinct()->pluck('tickets.status_id');
        $statuses = TicketStatus::query()
            ->where(function (Builder $q) use ($usedStatusIds) {
                $q->where('is_active', true)->orWhereIn('id', $usedStatusIds);
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        $usedAssigneeIds = $this->accessibleQuery($user, $fixedProject)->whereNotNull('tickets.assigned_to')->distinct()->pluck('tickets.assigned_to');
        $assignees = User::query()
            ->where(function (Builder $q) use ($usedAssigneeIds) {
                $q->where(function (Builder $active) {
                    $active->where('is_active', true)->where('delete_status', 0)->whereNull('deleted_at');
                })->orWhereIn('id', $usedAssigneeIds);
            })
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        $selectedProject = null;
        if ($fixedProject === null && $selectedProjectId) {
            $project = Project::query()
                ->accessibleBy($user)
                ->whereKey($selectedProjectId)
                ->first(['id', 'name', 'project_code']);

            if ($project) {
                $selectedProject = [
                    'id' => (int) $project->id,
                    'name' => (string) $project->name,
                    'project_code' => (string) $project->project_code,
                ];
            }
        }

        return [
            'customers' => $customers,
            'categories' => $categories,
            'statuses' => $statuses,
            'priorities' => Ticket::priorityLabels(),
            'assignees' => $assignees,
            'selected_project' => $selectedProject,
        ];
    }

    /**
     * Determine whether an employee can create a ticket for the given project.
     */
    public function canCreateTicketForProject(User $user, Project $project): bool
    {
        if (! $user->is_active || $user->delete_status || $user->trashed()) {
            return false;
        }

        if (! $user->is_super_admin && ! $user->can('ticket.create')) {
            return false;
        }

        if ($project->trashed() || ! $project->is_active || $project->is_system) {
            return false;
        }

        $project->loadMissing(['projectStatus', 'customer']);

        $projectStatus = $project->projectStatus;
        if (
            ! $projectStatus
            || $projectStatus->trashed()
            || ! in_array($projectStatus->type, self::ELIGIBLE_PROJECT_STATUS_TYPES, true)
        ) {
            return false;
        }

        $customer = $project->customer;
        if (! $customer || $customer->trashed() || ! $customer->is_active) {
            return false;
        }

        return $user->is_super_admin
            || $user->can('project.view_all_projects')
            || $project->hasActiveMember($user);
    }

    /**
     * Search eligible projects for administrator ticket creation.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function searchEligibleProjects(User $user, ?string $search = null): Collection
    {
        $term = trim((string) $search);

        return Project::query()
            ->accessibleBy($user)
            ->where('projects.is_active', true)
            ->where('projects.is_system', false)
            ->whereNull('projects.deleted_at')
            ->whereHas('projectStatus', function (Builder $statusQuery) {
                $statusQuery->whereNull('deleted_at')
                    ->whereIn('type', self::ELIGIBLE_PROJECT_STATUS_TYPES);
            })
            ->whereHas('customer', function (Builder $customerQuery) {
                $customerQuery->where('is_active', true)
                    ->whereNull('deleted_at');
            })
            ->when($term !== '', function (Builder $q) use ($term) {
                $q->where(function (Builder $sub) use ($term) {
                    $sub->where('projects.name', 'like', "%{$term}%")
                        ->orWhere('projects.project_code', 'like', "%{$term}%");
                });
            })
            ->with('customer:id,name,customer_code')
            ->orderBy('projects.name')
            ->limit(50)
            ->get(['projects.id', 'projects.name', 'projects.project_code', 'projects.customer_id'])
            ->map(function (Project $project): array {
                return [
                    'id' => (int) $project->id,
                    'value' => (string) $project->id,
                    'name' => (string) $project->name,
                    'text' => (string) $project->name,
                    'subtype' => $project->project_code ?: '--',
                    'project_code' => $project->project_code ?: '--',
                    'customer_name' => (string) ($project->customer?->name ?? '—'),
                ];
            });
    }

    /**
     * Retrieve Create Ticket modal dependencies.
     *
     * @return array<string, mixed>
     */
    public function getCreateDependencies(User $user): array
    {
        $categories = TicketCategory::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default']);

        $defaultCategory = $categories->firstWhere('is_default', true);

        return [
            'categories' => $categories->map(fn(TicketCategory $c): array => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'is_default' => (bool) $c->is_default,
            ])->values(),
            'default_category_id' => $defaultCategory ? (int) $defaultCategory->id : null,
            'priorities' => Ticket::priorityLabels(),
            'default_priority' => Ticket::DEFAULT_PRIORITY,
        ];
    }

    /**
     * Retrieve authorised Edit Ticket modal dependencies and read-only context.
     *
     * @return array<string, mixed>
     */
    public function getEditDependencies(User $user, int $ticketId): array
    {
        $ticket = $this->accessibleQuery($user)
            ->with([
                'customer:id,name,customer_code',
                'project:id,name,project_code,status_id',
                'category:id,name,color,is_active,deleted_at',
                'status:id,name,color,type',
                'attachments' => function ($attachmentQuery) {
                    $attachmentQuery->where('is_active', true)->whereNull('deleted_at')->orderBy('id');
                },
            ])
            ->where('tickets.id', $ticketId)
            ->firstOrFail();

        $categories = TicketCategory::query()
            ->where(function (Builder $q) use ($ticket) {
                $q->where(function (Builder $active) {
                    $active->where('is_active', true)->whereNull('deleted_at');
                })->orWhere('id', $ticket->category_id);
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'is_active', 'deleted_at']);

        return [
            'ticket' => [
                'id' => (int) $ticket->id,
                'ticket_number' => (string) $ticket->ticket_number,
                'subject' => (string) $ticket->subject,
                'description' => self::sanitizeHtml((string) $ticket->description),
                'category_id' => (int) $ticket->category_id,
                'priority' => (string) $ticket->priority,
                'project_name' => (string) ($ticket->project?->name ?? '—'),
                'project_code' => (string) ($ticket->project?->project_code ?? '—'),
                'customer_name' => (string) ($ticket->customer?->name ?? '—'),
                'attachments' => $ticket->attachments->map(function ($attachment) use ($ticket): array {
                    $mime = strtolower((string) $attachment->file_type);

                    return [
                        'id' => (int) $attachment->id,
                        'file_name' => (string) $attachment->file_name,
                        'file_size' => (int) $attachment->file_size,
                        'mime_type' => (string) $attachment->file_type,
                        'is_previewable' => str_starts_with($mime, 'image/')
                            || $mime === 'application/pdf'
                            || $mime === 'text/plain',
                        'preview_url' => route('tickets.attachments.preview', ['ticket' => $ticket->id, 'attachment' => $attachment->id]),
                    ];
                })->values(),
            ],
            'categories' => $categories->map(fn(TicketCategory $c): array => [
                'id' => (int) $c->id,
                'name' => (string) $c->name . ((! $c->is_active || $c->trashed()) ? ' (Inactive)' : ''),
            ])->values(),
            'priorities' => Ticket::priorityLabels(),
        ];
    }

    /**
     * Stream an authorised ticket or conversation-message attachment preview for an internal employee.
     */
    public function previewInitialAttachment(User $user, int $ticketId, int $attachmentId): StreamedResponse
    {
        return $this->previewTicketAttachment($user, $ticketId, $attachmentId);
    }

    /**
     * Stream an authorised attachment belonging to an accessible ticket or its non-deleted messages.
     */
    public function previewTicketAttachment(User $user, int $ticketId, int $attachmentId): StreamedResponse
    {
        $ticket = $this->findAccessibleOrFail($user, $ticketId);

        $attachment = Attachment::query()
            ->whereKey($attachmentId)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->where(function (Builder $parentQuery) use ($ticket) {
                $parentQuery->where(function (Builder $ticketParent) use ($ticket) {
                    $ticketParent->where('link_type', Ticket::class)
                        ->where('link_id', $ticket->getKey());
                })->orWhere(function (Builder $messageParent) use ($ticket) {
                    $messageParent->where('link_type', TicketMessage::class)
                        ->whereIn('link_id', function ($subQuery) use ($ticket) {
                            $subQuery->select('id')
                                ->from('ticket_messages')
                                ->where('ticket_id', $ticket->getKey())
                                ->whereNull('deleted_at');
                        });
                });
            })
            ->firstOrFail();

        return $this->attachmentService->download($attachment, true);
    }

    /**
     * Retrieve complete administrator ticket details, paginated conversation,
     * public/internal activities, reply eligibility, and internal unread context.
     *
     * @return array<string, mixed>
     */
    public function getTicketDetails(User $user, int $ticketId, int $messagesPerPage = 20, int $messagesPage = 1): array
    {
        $ticket = $this->accessibleQuery($user)
            ->with([
                'customer:id,name,customer_code,is_active,deleted_at',
                'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                'project.projectStatus:id,type,deleted_at',
                'project.customer:id,is_active,deleted_at',
                'category:id,name,color,deleted_at',
                'status:id,name,color,type,deleted_at',
                'createdBy',
                'attachments' => function ($attachmentQuery) {
                    $attachmentQuery->where('is_active', true)->whereNull('deleted_at')->orderBy('id');
                },
            ])
            ->where('tickets.id', $ticketId)
            ->firstOrFail();

        $perPage = max(1, min(50, $messagesPerPage));
        $messagesPaginator = $ticket->messages()
            ->whereIn('ticket_messages.message_type', [
                TicketMessage::TYPE_CUSTOMER_REPLY,
                TicketMessage::TYPE_STAFF_REPLY,
                TicketMessage::TYPE_INTERNAL_NOTE,
            ])
            ->chronological()
            ->with([
                'author',
                'attachments' => function ($attachmentQuery) {
                    $attachmentQuery->where('is_active', true)->whereNull('deleted_at')->orderBy('id');
                },
            ])
            ->paginate($perPage, ['*'], 'messages_page', max(1, $messagesPage))
            ->withQueryString();

        $unreadCustomerMessageIds = [];
        $messages = $messagesPaginator->through(function (TicketMessage $message) use ($ticket, &$unreadCustomerMessageIds): array {
            if (
                $message->message_type === TicketMessage::TYPE_CUSTOMER_REPLY
                && ! $message->is_internal
                && ! $message->is_read
            ) {
                $unreadCustomerMessageIds[] = (int) $message->id;
            }

            $authorName = $message->author?->name;
            if (! $authorName) {
                $authorName = $message->author_type === Customer::class ? 'Customer' : 'Support Staff';
            }

            return [
                'id' => (int) $message->id,
                'message_type' => (string) $message->message_type,
                'type_label' => $message->type_label,
                'is_internal' => (bool) $message->is_internal,
                'is_customer' => $message->message_type === TicketMessage::TYPE_CUSTOMER_REPLY,
                'author_name' => (string) $authorName,
                'body' => (string) $message->body,
                'created_at' => AppServiceProvider::formatAppDateTime($message->created_at, '—'),
                'attachments' => $this->transformAdministratorAttachments($message->attachments, (int) $ticket->id),
            ];
        });

        $activities = $this->getTicketActivities($ticket);
        $relatedTasks = $this->getRelatedTasksForTicket($ticket, $user);

        $createdBy = $ticket->createdBy;
        $creatorTypeLabel = $ticket->created_by_type === Customer::class ? 'Customer' : 'Employee';
        $creatorName = $createdBy?->name ?: ($ticket->created_by_type === Customer::class ? 'Customer' : 'System');

        $replyEligibility = $this->getReplyEligibility($ticket, $user);
        $canEdit = ($user->is_super_admin || $user->can('ticket.edit')) && ! $ticket->trashed();
        $canManageStatus = $this->canManageStatus($ticket, $user);
        $canCreateTask = $this->canCreateTaskForTicket($ticket, $user);
        $statusOptions = $canManageStatus ? $this->formatStatusTransitionOptions($ticket, $user) : [];
        $unreadInitial = ! $ticket->is_read && $ticket->created_by_type === Customer::class;

        $canViewProject = $ticket->project !== null
            && ! $ticket->project->trashed()
            && ! $ticket->project->is_system
            && ($user->is_super_admin || ($user->can('project.view') && $user->can('view', $ticket->project)));

        $actions = [
            'can_edit' => $canEdit,
            'can_reply' => $replyEligibility['can_public_reply'] || $replyEligibility['can_internal_note'],
            'can_manage_status' => $canManageStatus,
            'can_create_task' => $canCreateTask,
        ];

        return [
            'ticket' => [
                'id' => (int) $ticket->id,
                'ticket_number' => (string) $ticket->ticket_number,
                'subject' => (string) $ticket->subject,
                'description' => self::sanitizeHtml((string) $ticket->description),
                'customer' => [
                    'name' => (string) ($ticket->customer?->name ?? '—'),
                    'customer_code' => (string) ($ticket->customer?->customer_code ?? '—'),
                ],
                'project' => [
                    'id' => $ticket->project ? (int) $ticket->project->id : null,
                    'name' => (string) ($ticket->project?->name ?? '—'),
                    'project_code' => (string) ($ticket->project?->project_code ?? '—'),
                    'can_view' => $canViewProject,
                ],
                'category' => $ticket->category ? [
                    'name' => (string) $ticket->category->name,
                    'color' => (string) ($ticket->category->color ?: '#64748B'),
                ] : null,
                'status' => $ticket->status ? [
                    'id' => (int) $ticket->status->id,
                    'name' => (string) $ticket->status->name,
                    'color' => (string) ($ticket->status->color ?: '#6B7280'),
                    'type' => (string) $ticket->status->type,
                ] : null,
                'priority' => [
                    'value' => (string) $ticket->priority,
                    'label' => $ticket->priority_label,
                    'meta' => $ticket->priority_meta,
                ],
                'created_by_name' => (string) $creatorName,
                'created_by_type_label' => $creatorTypeLabel,
                'created_at' => AppServiceProvider::formatAppDateTime($ticket->created_at, '—'),
                'last_internal_activity_at' => AppServiceProvider::formatAppDateTime(
                    $ticket->last_internal_activity_at ?? $ticket->created_at,
                    '—'
                ),
                'attachments' => $this->transformAdministratorAttachments($ticket->attachments, (int) $ticket->id),
                'can_edit' => $canEdit,
                'can_public_reply' => $replyEligibility['can_public_reply'],
                'can_internal_note' => $replyEligibility['can_internal_note'],
                'can_reply' => $actions['can_reply'],
                'can_manage_status' => $canManageStatus,
                'can_create_task' => $canCreateTask,
                'status_options' => $statusOptions,
                'actions' => $actions,
            ],
            'actions' => $actions,
            'messages' => $messages,
            'activities' => $activities,
            'related_tasks' => $relatedTasks,
            'unread' => [
                'has_unread' => $unreadInitial || ! empty($unreadCustomerMessageIds),
                'acknowledge_initial' => $unreadInitial,
                'message_ids' => $unreadCustomerMessageIds,
            ],
        ];
    }

    /**
     * Retrieve accessible non-deleted tasks associated with a ticket.
     *
     * @return Collection<int, Task>
     */
    protected function getRelatedTasksForTicket(Ticket $ticket, User $user): Collection
    {
        if (! $user->is_super_admin && ! $user->canAny(['task.view', 'task.view_all_tasks'])) {
            return collect();
        }

        return $ticket->tasks()
            ->whereNull('tasks.deleted_at')
            ->accessibleBy($user)
            ->with([
                'status:id,name,color,is_completed',
                'currentAssignee',
            ])
            ->orderByDesc('ticket_tasks.created_at')
            ->orderByDesc('tasks.id')
            ->get([
                'tasks.id',
                'tasks.code',
                'tasks.name',
                'tasks.status_id',
                'tasks.priority',
                'tasks.current_assignee_id',
                'tasks.due_date_time',
                'tasks.project_id',
            ]);
    }

    /**
     * Determine whether an internal employee can post a public reply or internal note on a ticket.
     *
     * @return array{can_public_reply: bool, can_internal_note: bool}
     */
    public function getReplyEligibility(Ticket $ticket, User $user): array
    {
        if (! $user->is_super_admin && ! $user->can('ticket.reply')) {
            return ['can_public_reply' => false, 'can_internal_note' => false];
        }

        if (! $user->is_active || $user->delete_status || $user->trashed() || $ticket->trashed()) {
            return ['can_public_reply' => false, 'can_internal_note' => false];
        }

        $project = $ticket->project;
        if (! $project || $project->trashed() || ! $project->is_active || $project->is_system) {
            return ['can_public_reply' => false, 'can_internal_note' => false];
        }

        $projectStatus = $project->projectStatus;
        if (
            ! $projectStatus
            || $projectStatus->trashed()
            || ! in_array($projectStatus->type, self::ELIGIBLE_PROJECT_STATUS_TYPES, true)
        ) {
            return ['can_public_reply' => false, 'can_internal_note' => false];
        }

        $statusType = (string) ($ticket->status?->type ?? '');

        $canInternalNote = in_array($statusType, [
            TicketStatus::TYPE_OPEN,
            TicketStatus::TYPE_IN_PROGRESS,
            TicketStatus::TYPE_AWAITING_CUSTOMER,
            TicketStatus::TYPE_ON_HOLD,
            TicketStatus::TYPE_RESOLVED,
        ], true);

        $projectCustomer = $project->customer;
        $customerMatchesProject = $projectCustomer !== null
            && ! $projectCustomer->trashed()
            && $projectCustomer->is_active
            && (int) $project->customer_id === (int) $ticket->customer_id;

        $canPublicReply = $customerMatchesProject && in_array($statusType, [
            TicketStatus::TYPE_OPEN,
            TicketStatus::TYPE_IN_PROGRESS,
            TicketStatus::TYPE_AWAITING_CUSTOMER,
            TicketStatus::TYPE_ON_HOLD,
        ], true);

        return [
            'can_public_reply' => $canPublicReply,
            'can_internal_note' => $canInternalNote,
        ];
    }

    /**
     * Create a public staff reply or private internal note inside a locked transaction.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, \Illuminate\Http\UploadedFile>  $attachments
     * @return array<string, mixed>
     */
    public function replyToTicket(User $user, int $ticketId, array $data, array $attachments = []): array
    {
        if (! $user->is_super_admin && ! $user->can('ticket.reply')) {
            abort(403, 'You are not authorised to reply to tickets.');
        }

        $messageType = (string) ($data['message_type'] ?? '');
        if (! in_array($messageType, [TicketMessage::TYPE_STAFF_REPLY, TicketMessage::TYPE_INTERNAL_NOTE], true)) {
            throw ValidationException::withMessages([
                'message_type' => ['Unsupported message type selected.'],
            ]);
        }

        $sanitizedBody = self::sanitizeHtml((string) ($data['body'] ?? ''));
        if (self::extractPlainText($sanitizedBody) === '') {
            throw ValidationException::withMessages([
                'body' => ['Please enter a message before submitting.'],
            ]);
        }

        if (count($attachments) > 5) {
            throw ValidationException::withMessages([
                'attachments' => ['You may upload at most 5 attachments per message.'],
            ]);
        }

        $uploadedFiles = [];

        try {
            $result = DB::transaction(function () use ($user, $ticketId, $messageType, $sanitizedBody, $attachments, &$uploadedFiles): array {
                $locked = $this->accessibleQuery($user)
                    ->whereKey($ticketId)
                    ->with([
                        'project:id,name,project_code,customer_id,status_id,is_active,is_system,deleted_at',
                        'project.projectStatus:id,type,deleted_at',
                        'project.customer:id,is_active,deleted_at',
                        'status:id,name,color,type,deleted_at',
                    ])
                    ->lockForUpdate()
                    ->firstOrFail();

                $eligibility = $this->getReplyEligibility($locked, $user);
                $isInternal = $messageType === TicketMessage::TYPE_INTERNAL_NOTE;

                if ($isInternal && ! $eligibility['can_internal_note']) {
                    abort(403, 'Internal notes are not permitted for this ticket in its current state.');
                }

                if (! $isInternal && ! $eligibility['can_public_reply']) {
                    abort(403, 'Public replies are not permitted for this ticket in its current state.');
                }

                $now = now()->utc();

                $message = TicketMessage::create([
                    'ticket_id' => $locked->getKey(),
                    'author_type' => User::class,
                    'author_id' => $user->getKey(),
                    'message_type' => $messageType,
                    'body' => $sanitizedBody,
                    'is_internal' => $isInternal,
                    'is_read' => $isInternal,
                    'read_at' => null,
                ]);

                if ($isInternal) {
                    $message->is_read = true;
                    $message->save();
                }

                foreach ($attachments as $file) {
                    $uploaded = $this->attachmentService->upload(
                        $file,
                        'tickets/' . $locked->getKey() . '/messages/' . $message->getKey(),
                        $message,
                        $this->filesystemDisk,
                        'private',
                        false,
                        $isInternal ? 'ticket_internal_note' : 'ticket_reply',
                        true,
                        (int) $user->getKey()
                    );

                    if (! $uploaded) {
                        throw new RuntimeException('Failed to store conversation attachment.');
                    }

                    $uploadedFiles[] = [
                        'disk' => $uploaded->disk ?? $this->filesystemDisk,
                        'path' => $uploaded->file_path,
                    ];
                }

                if ($isInternal) {
                    $locked->last_internal_activity_at = $now;
                } else {
                    if ($locked->first_staff_response_at === null) {
                        $locked->first_staff_response_at = $now;
                    }
                    $locked->last_staff_reply_at = $now;
                    $locked->last_public_activity_at = $now;
                    $locked->last_internal_activity_at = $now;
                }
                $locked->save();

                $this->ticketActivityService->record(
                    ticket: $locked,
                    action: $isInternal ? TicketActivity::ACTION_INTERNAL_NOTE_ADDED : TicketActivity::ACTION_STAFF_REPLIED,
                    actor: $user,
                    description: $isInternal ? 'Internal note added' : 'Support Team replied',
                    meta: ['message_id' => $message->getKey()],
                    isInternal: $isInternal,
                    createdAt: $now
                );

                $this->dispatchCustomerPortalNotification(
                    (int) $locked->getKey(),
                    CustomerNotification::TYPE_TICKET_REPLY,
                    fn(CustomerTicketNotificationService $service) => $service->notifyTicketReply($locked, $message, $user)
                );

                return [
                    'message_id' => (int) $message->getKey(),
                    'message_type' => $messageType,
                    'ticket' => $locked,
                    'message_model' => $message,
                ];
            });

            $this->notificationService->notifyTicketReply($result['ticket'], $result['message_model'], $user);

            return [
                'message_id' => $result['message_id'],
                'message_type' => $result['message_type'],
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
     * Idempotently acknowledge displayed unread customer communication without mutating activity timestamps.
     *
     * @param  array<int, int>  $messageIds
     * @return array{unread_count: int}
     */
    public function markTicketAsRead(User $user, int $ticketId, array $messageIds = [], bool $acknowledgeInitial = true): array
    {
        DB::transaction(function () use ($user, $ticketId, $messageIds, $acknowledgeInitial): void {
            $locked = $this->accessibleQuery($user)
                ->whereKey($ticketId)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now()->utc();

            if ($acknowledgeInitial && $locked->created_by_type === Customer::class && ! $locked->is_read) {
                DB::table('tickets')
                    ->where('id', $locked->getKey())
                    ->where('created_by_type', Customer::class)
                    ->where('is_read', false)
                    ->update([
                        'is_read' => true,
                        'read_at' => $now,
                    ]);
            }

            $normalizedIds = array_values(array_unique(array_filter(array_map('intval', $messageIds), fn(int $id): bool => $id > 0)));
            if (! empty($normalizedIds)) {
                DB::table('ticket_messages')
                    ->where('ticket_id', $locked->getKey())
                    ->whereIn('id', $normalizedIds)
                    ->where('message_type', TicketMessage::TYPE_CUSTOMER_REPLY)
                    ->where('is_internal', false)
                    ->where('is_read', false)
                    ->whereNull('deleted_at')
                    ->update([
                        'is_read' => true,
                        'read_at' => $now,
                    ]);
            }
        });

        $request = request();
        if ($request) {
            $request->attributes->remove('internal_ticket_unread_count_' . $user->getKey());
        }

        return [
            'unread_count' => $this->getInternalUnreadTicketCount($user),
        ];
    }

    /**
     * Validate shared employee, ticket, and project eligibility for assignment and status mutations.
     */
    protected function isProjectAndUserEligibleForTicketMutation(Ticket $ticket, User $user): bool
    {
        if (! $user->is_active || $user->delete_status || $user->trashed() || $ticket->trashed()) {
            return false;
        }

        $project = $ticket->project;
        if (! $project || $project->trashed() || ! $project->is_active || $project->is_system) {
            return false;
        }

        $projectStatus = $project->projectStatus;

        return $projectStatus !== null
            && ! $projectStatus->trashed()
            && in_array($projectStatus->type, self::ELIGIBLE_PROJECT_STATUS_TYPES, true);
    }

    /**
     * Determine whether an internal employee can create tasks against a ticket.
     */
    public function canCreateTaskForTicket(Ticket $ticket, User $user): bool
    {
        if (! $user->is_super_admin && ! $user->can('task.create')) {
            return false;
        }

        if (! $user->is_super_admin && ! $user->can('ticket.view_all')) {
            if (! $user->can('ticket.view')) {
                return false;
            }

            if (! $ticket->project || ! $ticket->project->hasActiveMember((int) $user->getKey())) {
                return false;
            }
        }

        if (! $this->isProjectAndUserEligibleForTicketMutation($ticket, $user)) {
            return false;
        }

        $status = $ticket->status;
        if (! $status || $status->trashed()) {
            return false;
        }

        $statusType = (string) $status->type;
        if (! array_key_exists($statusType, TicketStatus::types())) {
            return false;
        }

        return ! in_array($statusType, self::TASK_CREATION_RESTRICTED_STATUS_TYPES, true);
    }

    /**
     * Create one or more tasks for an eligible ticket inside a locked transaction.
     *
     * @param  array<string, mixed>  $validated
     * @return Collection<int, Task>
     */
    public function createTaskForTicket(User $user, int $ticketId, array $validated): Collection
    {
        if (! $user->is_super_admin && ! $user->can('task.create')) {
            abort(403, 'You are not authorised to create tasks.');
        }

        if (! $user->is_super_admin && ! $user->canAny(['ticket.view', 'ticket.view_all'])) {
            abort(403, 'You are not authorised to access this ticket.');
        }

        $requestType = ($validated['request_type'] ?? Task::REQUEST_TYPE_ASSIGNED) === Task::REQUEST_TYPE_SELF
            ? Task::REQUEST_TYPE_SELF
            : Task::REQUEST_TYPE_ASSIGNED;

        $createdTasks = DB::transaction(function () use ($user, $ticketId, $validated): Collection {
            $lockedTicket = $this->accessibleQuery($user)
                ->whereKey($ticketId)
                ->with([
                    'project:id,name,project_code,project_flow,status_id,default_billable,default_task_estimate_seconds,is_active,is_system,deleted_at',
                    'project.projectStatus:id,type,deleted_at',
                    'status:id,name,type,deleted_at',
                ])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->isProjectAndUserEligibleForTicketMutation($lockedTicket, $user)) {
                throw ValidationException::withMessages([
                    'ticket' => ['Tasks cannot be created for this ticket in its current project state.'],
                ]);
            }

            $status = $lockedTicket->status;
            $statusType = (string) ($status?->type ?? '');

            if (! $status || $status->trashed() || ! array_key_exists($statusType, TicketStatus::types())) {
                throw ValidationException::withMessages([
                    'status' => ['Tasks cannot be created because the ticket status is invalid or unavailable.'],
                ]);
            }

            if (in_array($statusType, self::TASK_CREATION_RESTRICTED_STATUS_TYPES, true)) {
                throw ValidationException::withMessages([
                    'status' => ['Tasks cannot be created for resolved, closed, or cancelled tickets.'],
                ]);
            }

            $project = $lockedTicket->project;

            unset($validated['code'], $validated['project_id']);
            $validated['project_id'] = (int) $project->getKey();

            $submittedAssigneeIds = [];
            if (array_key_exists('current_assignee_ids', $validated) && is_array($validated['current_assignee_ids'])) {
                $submittedAssigneeIds = array_values(array_unique(array_filter(
                    array_map(static fn ($v) => is_numeric($v) ? (int) $v : null, $validated['current_assignee_ids']),
                    static fn ($v) => $v !== null
                )));
            } elseif (! empty($validated['current_assignee_id'])) {
                $submittedAssigneeIds = [(int) $validated['current_assignee_id']];
            }

            if (! empty($submittedAssigneeIds)) {
                $eligibleCount = $project->activeMembers()
                    ->whereIn('users.id', $submittedAssigneeIds)
                    ->where('users.is_active', true)
                    ->count();

                if ($eligibleCount !== count($submittedAssigneeIds)) {
                    throw ValidationException::withMessages([
                        'current_assignee_ids' => ['Selected assignees must be active members of the ticket project.'],
                    ]);
                }
            }

            if (! filled($validated['name'] ?? null)) {
                $validated['name'] = sprintf('%s - %s', $lockedTicket->ticket_number, $lockedTicket->subject);
            }

            if (! array_key_exists('description', $validated)) {
                $validated['description'] = $lockedTicket->description;
            }

            $nextSequence = (int) $lockedTicket->last_task_sequence;
            $codeResolver = function () use ($lockedTicket, &$nextSequence): string {
                do {
                    $nextSequence++;
                    $candidate = sprintf('%s-%02d', $lockedTicket->ticket_number, $nextSequence);
                } while (Task::withTrashed()->where('code', $candidate)->exists());

                return $candidate;
            };

            $tasks = $this->taskServices->createQuickTask(
                project: $project,
                validated: $validated,
                codeResolver: $codeResolver,
                dispatchNotifications: false
            );

            $now = now()->utc();
            $lockedTicket->last_task_sequence = $nextSequence;
            $lockedTicket->last_internal_activity_at = $now;
            $lockedTicket->save();

            foreach ($tasks as $task) {
                TicketTask::create([
                    'ticket_id' => (int) $lockedTicket->getKey(),
                    'task_id' => (int) $task->getKey(),
                    'linked_by' => (int) $user->getKey(),
                    'created_at' => $now,
                ]);

                $this->ticketActivityService->record(
                    ticket: $lockedTicket,
                    action: TicketActivity::ACTION_TASK_CREATED,
                    actor: $user,
                    description: sprintf('Created task %s (%s).', $task->code, $task->name),
                    newValues: [
                        'task_id' => (int) $task->getKey(),
                        'task_code' => (string) $task->code,
                        'task_name' => (string) $task->name,
                    ],
                    meta: [
                        'task_id' => (int) $task->getKey(),
                        'task_code' => (string) $task->code,
                    ],
                    isInternal: true,
                    createdAt: $now,
                );
            }

            return $tasks;
        });

        $this->taskServices->dispatchQuickTaskNotifications($createdTasks, $requestType);

        return $createdTasks;
    }

    /**
     * Determine whether an employee can manage status transitions for a ticket.
     */
    public function canManageStatus(Ticket $ticket, User $user): bool
    {
        if (! $user->is_super_admin && ! $user->can('ticket.edit')) {
            return false;
        }

        if (! $this->isProjectAndUserEligibleForTicketMutation($ticket, $user)) {
            return false;
        }

        if (! $ticket->status || $ticket->status->trashed()) {
            return false;
        }

        return $this->getAvailableStatusTransitions($ticket, $user)->isNotEmpty();
    }

    /**
     * Retrieve active TicketStatus records permitted by the administrator transition matrix.
     *
     * @return Collection<int, TicketStatus>
     */
    public function getAvailableStatusTransitions(Ticket $ticket, User $user): Collection
    {
        $currentStatus = $ticket->status;
        if (! $currentStatus) {
            return collect();
        }

        $allowedTypes = $this->ticketLifecycleService->allowedTargetTypesFor(
            (string) $currentStatus->type,
            $user,
            true
        );

        if (empty($allowedTypes)) {
            return collect();
        }

        return TicketStatus::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereIn('type', $allowedTypes)
            ->whereKeyNot($currentStatus->getKey())
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'type', 'color']);
    }

    /**
     * Format permitted target status options with confirmation and reason requirements.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function formatStatusTransitionOptions(Ticket $ticket, User $user): array
    {
        $currentStatus = $ticket->status;
        if (! $currentStatus) {
            return [];
        }

        $currentType = (string) $currentStatus->type;

        return $this->getAvailableStatusTransitions($ticket, $user)->map(function (TicketStatus $status) use ($currentType): array {
            $targetType = (string) $status->type;
            $isReopen = $this->ticketLifecycleService->isReopeningTransition($currentType, $targetType);
            $requiresReason = $isReopen || $targetType === TicketStatus::TYPE_CANCELLED;

            $confirmationMessage = null;
            if ($targetType === TicketStatus::TYPE_RESOLVED && $currentType !== TicketStatus::TYPE_RESOLVED) {
                $confirmationMessage = 'Mark this ticket as resolved? The customer can confirm the resolution or reopen the ticket.';
            } elseif ($targetType === TicketStatus::TYPE_CLOSED) {
                $confirmationMessage = 'Close this ticket? The customer will no longer be able to reply or reopen it.';
            } elseif ($targetType === TicketStatus::TYPE_CANCELLED) {
                $confirmationMessage = 'Cancel this ticket? A cancelled ticket cannot be reopened.';
            } elseif ($isReopen) {
                $confirmationMessage = 'Reopen this ticket and make it active again?';
            }

            return [
                'id' => (int) $status->id,
                'name' => (string) $status->name,
                'type' => $targetType,
                'color' => (string) ($status->color ?: '#6B7280'),
                'requires_reason' => $requiresReason,
                'requires_confirmation' => $confirmationMessage !== null,
                'confirmation_message' => $confirmationMessage,
            ];
        })->values()->all();
    }

    /**
     * Transition an accessible ticket to an authorised target TicketStatus via TicketLifecycleService.
     *
     * @return array<string, mixed>
     */
    public function updateTicketStatus(User $user, int $ticketId, int $statusId, ?string $reason = null): array
    {
        if (! $user->is_super_admin && ! $user->can('ticket.edit')) {
            abort(403, 'You are not authorised to change ticket status.');
        }

        $result = DB::transaction(function () use ($user, $ticketId, $statusId, $reason): array {
            $locked = $this->accessibleQuery($user)
                ->whereKey($ticketId)
                ->with([
                    'project:id,name,project_code,status_id,is_active,is_system,deleted_at',
                    'project.projectStatus:id,type,deleted_at',
                    'status:id,name,color,type,deleted_at',
                ])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->isProjectAndUserEligibleForTicketMutation($locked, $user)) {
                abort(403, 'Status cannot be changed for this ticket in its current project state.');
            }

            $targetStatus = TicketStatus::query()
                ->whereKey($statusId)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->first();

            if (! $targetStatus) {
                throw ValidationException::withMessages([
                    'status_id' => ['The selected ticket status is invalid or inactive.'],
                ]);
            }

            $currentStatus = $locked->status;
            if ($currentStatus && (int) $currentStatus->getKey() === (int) $targetStatus->getKey()) {
                return [
                    'ticket_id' => (int) $locked->getKey(),
                    'status_id' => (int) $currentStatus->getKey(),
                    'status_name' => (string) $currentStatus->name,
                    'status_type' => (string) $currentStatus->type,
                    'changed' => false,
                ];
            }

            if ($currentStatus && ! $this->ticketLifecycleService->canTransitionStatus($currentStatus, $targetStatus, $user)) {
                throw ValidationException::withMessages([
                    'status_id' => ['This ticket cannot be transitioned to the selected status.'],
                ]);
            }

            $fromType = (string) ($currentStatus?->type ?? '');
            $toType = (string) $targetStatus->type;
            $requiresReason = $this->ticketLifecycleService->isReopeningTransition($fromType, $toType)
                || $toType === TicketStatus::TYPE_CANCELLED;

            $trimmedReason = trim((string) $reason);
            if ($requiresReason && $trimmedReason === '') {
                throw ValidationException::withMessages([
                    'reason' => ['Please provide a reason for this status change.'],
                ]);
            }

            $updated = $this->ticketLifecycleService->changeStatus(
                ticket: $locked,
                targetStatus: $targetStatus,
                actor: $user,
                options: [
                    'meta' => $trimmedReason !== '' ? ['internal_reason' => $trimmedReason] : null,
                ]
            );

            $activityId = TicketActivity::query()
                ->where('ticket_id', $updated->getKey())
                ->latest('id')
                ->value('id');
            $isReopening = $this->ticketLifecycleService->isReopeningTransition($fromType, $toType);

            if ($currentStatus instanceof TicketStatus) {
                $notificationType = $isReopening
                    ? CustomerNotification::TYPE_TICKET_REOPENED
                    : CustomerNotification::TYPE_TICKET_STATUS_CHANGED;

                $this->dispatchCustomerPortalNotification(
                    (int) $updated->getKey(),
                    $notificationType,
                    function (CustomerTicketNotificationService $service) use ($updated, $user, $currentStatus, $targetStatus, $activityId, $isReopening): void {
                        if ($isReopening) {
                            $service->notifyTicketReopened(
                                $updated,
                                $user,
                                $currentStatus,
                                $targetStatus,
                                $activityId ? (int) $activityId : null
                            );

                            return;
                        }

                        $service->notifyTicketStatusChanged(
                            $updated,
                            $user,
                            $currentStatus,
                            $targetStatus,
                            $activityId ? (int) $activityId : null
                        );
                    }
                );
            }

            return [
                'ticket_id' => (int) $updated->getKey(),
                'status_id' => (int) $targetStatus->getKey(),
                'status_name' => (string) $targetStatus->name,
                'status_type' => $toType,
                'changed' => true,
                'ticket' => $updated,
                'old_status_name' => (string) ($currentStatus?->name ?? 'Open'),
            ];
        });

        if (! empty($result['changed']) && isset($result['ticket'])) {
            $this->notificationService->notifyTicketStatusChanged(
                $result['ticket'],
                $user,
                $result['old_status_name'],
                $result['status_name']
            );
        }

        unset($result['ticket'], $result['old_status_name']);

        return $result;
    }

    /**
     * Transform public and internal ticket activities for the administrator timeline.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getTicketActivities(Ticket $ticket): Collection
    {
        $activities = $ticket->activities()
            ->with('actor')
            ->orderByDesc('ticket_activities.created_at')
            ->orderByDesc('ticket_activities.id')
            ->limit(150)
            ->get();

        $categoryIds = collect();
        foreach ($activities as $activity) {
            if ($activity->action === TicketActivity::ACTION_CATEGORY_CHANGED) {
                if (isset($activity->old_values['category_id'])) {
                    $categoryIds->push((int) $activity->old_values['category_id']);
                }
                if (isset($activity->new_values['category_id'])) {
                    $categoryIds->push((int) $activity->new_values['category_id']);
                }
            }
        }

        $categoryNames = $categoryIds->isNotEmpty()
            ? TicketCategory::withTrashed()->whereIn('id', $categoryIds->unique())->pluck('name', 'id')
            : collect();

        $userIds = collect();
        foreach ($activities as $activity) {
            if (in_array($activity->action, [TicketActivity::ACTION_ASSIGNED, TicketActivity::ACTION_REASSIGNED, TicketActivity::ACTION_UNASSIGNED], true)) {
                if (isset($activity->old_values['assigned_to'])) {
                    $userIds->push((int) $activity->old_values['assigned_to']);
                }
                if (isset($activity->new_values['assigned_to'])) {
                    $userIds->push((int) $activity->new_values['assigned_to']);
                }
            }
        }

        $userNames = $userIds->isNotEmpty()
            ? User::withTrashed()->whereIn('id', $userIds->unique())->pluck('name', 'id')
            : collect();

        $priorities = Ticket::priorityLabels();

        return $activities->map(function (TicketActivity $activity) use ($categoryNames, $userNames, $priorities): array {
            $actorName = $activity->actor?->name ?? 'System';
            $old = $activity->old_values ?? [];
            $new = $activity->new_values ?? [];

            $label = match ($activity->action) {
                TicketActivity::ACTION_CREATED => 'Ticket created',
                TicketActivity::ACTION_UPDATED => 'Ticket subject updated',
                TicketActivity::ACTION_CATEGORY_CHANGED => sprintf(
                    'Category changed from %s to %s',
                    $categoryNames[$old['category_id'] ?? 0] ?? 'Unknown',
                    $categoryNames[$new['category_id'] ?? 0] ?? 'Unknown'
                ),
                TicketActivity::ACTION_PRIORITY_CHANGED => sprintf(
                    'Priority changed from %s to %s',
                    $priorities[$old['priority'] ?? ''] ?? ucfirst((string) ($old['priority'] ?? '—')),
                    $priorities[$new['priority'] ?? ''] ?? ucfirst((string) ($new['priority'] ?? '—'))
                ),
                TicketActivity::ACTION_ASSIGNED => isset($new['assigned_to'])
                    ? 'Ticket assigned to ' . ($userNames[(int) $new['assigned_to']] ?? 'Staff')
                    : 'Ticket assigned',
                TicketActivity::ACTION_REASSIGNED => sprintf(
                    'Ticket reassigned from %s to %s',
                    isset($old['assigned_to']) ? ($userNames[(int) $old['assigned_to']] ?? 'Staff') : 'Unassigned',
                    isset($new['assigned_to']) ? ($userNames[(int) $new['assigned_to']] ?? 'Staff') : 'Staff'
                ),
                TicketActivity::ACTION_UNASSIGNED => isset($old['assigned_to'])
                    ? ($userNames[(int) $old['assigned_to']] ?? 'Employee') . ' was unassigned from the ticket'
                    : 'Ticket unassigned',
                TicketActivity::ACTION_CUSTOMER_REPLIED => 'Customer replied',
                TicketActivity::ACTION_STAFF_REPLIED => 'Staff replied',
                TicketActivity::ACTION_INTERNAL_NOTE_ADDED => 'Internal note added',
                TicketActivity::ACTION_STATUS_CHANGED => sprintf(
                    'Status changed from %s to %s',
                    $old['status_name'] ?? 'Unknown',
                    $new['status_name'] ?? 'Unknown'
                ),
                TicketActivity::ACTION_RESOLVED => 'Ticket marked as resolved',
                TicketActivity::ACTION_REOPENED => 'Ticket reopened',
                TicketActivity::ACTION_CLOSED => 'Ticket closed',
                TicketActivity::ACTION_CANCELLED => 'Ticket cancelled',
                default => TicketActivity::actions()[$activity->action] ?? 'Ticket updated',
            };

            return [
                'id' => (int) $activity->id,
                'action' => (string) $activity->action,
                'label' => $label,
                'actor_name' => (string) $actorName,
                'reason' => isset($activity->meta['internal_reason']) ? (string) $activity->meta['internal_reason'] : null,
                'is_internal' => (bool) $activity->is_internal,
                'created_at' => AppServiceProvider::formatAppDateTime($activity->created_at, '—'),
            ];
        })->values();
    }

    /**
     * Transform attachments into safe administrator view DTOs.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function transformAdministratorAttachments(Collection $attachments, int $ticketId): array
    {
        return $attachments->map(function (Attachment $attachment) use ($ticketId): array {
            $bytes = (int) $attachment->file_size;
            $sizeFormatted = $bytes >= 1048576
                ? number_format($bytes / 1048576, 1) . ' MB'
                : ($bytes >= 1024 ? number_format($bytes / 1024, 1) . ' KB' : $bytes . ' B');

            return [
                'id' => (int) $attachment->id,
                'file_name' => (string) $attachment->file_name,
                'size_formatted' => $sizeFormatted,
                'mime_type' => (string) $attachment->file_type,
                'preview_url' => route('tickets.attachments.preview', [
                    'ticket' => $ticketId,
                    'attachment' => $attachment->id,
                ]),
            ];
        })->values()->all();
    }

    /**
     * Create a ticket on behalf of a project's customer.
     *
     * Designed to support both internal User creators and future Customer Portal creators.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function create(Model $creator, array $data, array $attachments = []): Ticket
    {
        $project = $this->resolveEligibleProject($creator, (int) ($data['project_id'] ?? 0));
        $customer = $this->resolveEligibleCustomer($project);
        $category = $this->resolveCategory(isset($data['category_id']) ? (int) $data['category_id'] : null);
        $status = $this->resolveDefaultOpenStatus();
        $priority = $this->resolvePriority($data['priority'] ?? null);

        $sanitizedDescription = self::sanitizeHtml((string) ($data['description'] ?? ''));
        if (self::extractPlainText($sanitizedDescription) === '') {
            throw ValidationException::withMessages([
                'description' => ['The ticket description must contain meaningful content.'],
            ]);
        }

        $subject = trim((string) ($data['subject'] ?? ''));
        if ($subject === '') {
            throw ValidationException::withMessages([
                'subject' => ['The ticket subject is required.'],
            ]);
        }

        $assignee = null;
        $now = now()->utc();
        $uploadedFiles = [];

        try {
            $createdTicket = DB::transaction(function () use (
                $creator,
                $project,
                $customer,
                $category,
                $status,
                $priority,
                $subject,
                $sanitizedDescription,
                $assignee,
                $now,
                $attachments,
                &$uploadedFiles
            ): Ticket {
                $ticket = new Ticket();
                $ticket->ticket_number = $this->generateTemporaryReference();
                $ticket->customer_id = $customer->getKey();
                $ticket->project_id = $project->getKey();
                $ticket->category_id = $category->getKey();
                $ticket->status_id = $status->getKey();
                $ticket->subject = $subject;
                $ticket->description = $sanitizedDescription;
                $ticket->priority = $priority;
                $ticket->assigned_to = $assignee?->getKey();
                $ticket->created_by_type = get_class($creator);
                $ticket->created_by_id = $creator->getKey();
                $ticket->is_read = false;
                $ticket->read_at = null;
                $ticket->first_staff_response_at = null;
                $ticket->last_customer_reply_at = null;
                $ticket->last_staff_reply_at = null;
                $ticket->last_public_activity_at = $now;
                $ticket->last_internal_activity_at = $now;
                $ticket->resolved_at = null;
                $ticket->closed_at = null;
                $ticket->cancelled_at = null;
                $ticket->save();

                $ticket->ticket_number = $this->formatTicketNumber((int) $ticket->getKey());
                $ticket->save();

                $addedBy = $creator instanceof User ? (int) $creator->getKey() : null;
                foreach ($attachments as $file) {
                    $uploaded = $this->attachmentService->upload(
                        $file,
                        'tickets/' . $ticket->getKey(),
                        $ticket,
                        $this->filesystemDisk,
                        'private',
                        false,
                        'ticket_initial',
                        true,
                        $addedBy
                    );

                    if (! $uploaded) {
                        throw new RuntimeException('Failed to store ticket attachment.');
                    }

                    $uploadedFiles[] = [
                        'disk' => $uploaded->disk ?? $this->filesystemDisk,
                        'path' => $uploaded->file_path,
                    ];
                }

                $this->ticketActivityService->record(
                    ticket: $ticket,
                    action: TicketActivity::ACTION_CREATED,
                    actor: $creator,
                    description: 'Ticket created',
                    newValues: [
                        'ticket_number' => $ticket->ticket_number,
                        'category_id' => $category->getKey(),
                        'status_id' => $status->getKey(),
                        'priority' => $priority,
                    ],
                    isInternal: false,
                    createdAt: $now
                );

                if ($assignee !== null) {
                    $this->ticketActivityService->record(
                        ticket: $ticket,
                        action: TicketActivity::ACTION_ASSIGNED,
                        actor: $creator,
                        description: 'Ticket assigned',
                        newValues: [
                            'assigned_to' => $assignee->getKey(),
                        ],
                        isInternal: true,
                        createdAt: $now
                    );
                }

                $freshTicket = $ticket->fresh([
                    'customer:id,name,customer_code',
                    'project:id,name,project_code,status_id',
                    'category:id,name,color',
                    'status:id,name,color,type',
                    'assignee:id,name',
                ]);

                $this->dispatchCustomerPortalNotification(
                    (int) $freshTicket->getKey(),
                    CustomerNotification::TYPE_TICKET_CREATED,
                    fn(CustomerTicketNotificationService $service) => $service->notifyTicketCreated($freshTicket, $creator)
                );

                return $freshTicket;
            });

            $this->notificationService->notifyTicketCreated($createdTicket, $creator);

            return $createdTicket;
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
     * Update approved ticket metadata fields (subject, category_id, priority).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateMetadata(Ticket $ticket, User $actor, array $data): Ticket
    {
        if (! $this->accessibleQuery($actor)->whereKey($ticket->getKey())->exists()) {
            abort(403, 'You are not authorised to access this ticket.');
        }

        return DB::transaction(function () use ($ticket, $actor, $data): Ticket {
            $locked = Ticket::query()
                ->whereKey($ticket->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $newSubject = array_key_exists('subject', $data)
                ? trim((string) $data['subject'])
                : $locked->subject;

            $newCategoryId = array_key_exists('category_id', $data)
                ? $this->resolveCategory((int) $data['category_id'])->getKey()
                : (int) $locked->category_id;

            $newPriority = array_key_exists('priority', $data)
                ? $this->resolvePriority((string) $data['priority'])
                : (string) $locked->priority;

            $subjectChanged = $newSubject !== $locked->subject;
            $categoryChanged = $newCategoryId !== (int) $locked->category_id;
            $priorityChanged = $newPriority !== (string) $locked->priority;

            if (! $subjectChanged && ! $categoryChanged && ! $priorityChanged) {
                return $locked->fresh([
                    'customer:id,name,customer_code',
                    'project:id,name,project_code,status_id',
                    'category:id,name,color',
                    'status:id,name,color,type',
                    'assignee:id,name',
                ]);
            }

            $oldSubject = $locked->subject;
            $oldCategoryId = (int) $locked->category_id;
            $oldPriority = (string) $locked->priority;
            $now = now()->utc();

            $locked->subject = $newSubject;
            $locked->category_id = $newCategoryId;
            $locked->priority = $newPriority;
            $locked->last_internal_activity_at = $now;
            $locked->last_public_activity_at = $now;
            $locked->save();

            if ($subjectChanged) {
                $this->ticketActivityService->record(
                    ticket: $locked,
                    action: TicketActivity::ACTION_UPDATED,
                    actor: $actor,
                    description: 'Ticket subject updated',
                    oldValues: ['subject' => $oldSubject],
                    newValues: ['subject' => $newSubject],
                    isInternal: false,
                    createdAt: $now
                );
            }

            if ($categoryChanged) {
                $this->ticketActivityService->record(
                    ticket: $locked,
                    action: TicketActivity::ACTION_CATEGORY_CHANGED,
                    actor: $actor,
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
                    actor: $actor,
                    description: 'Ticket priority updated',
                    oldValues: ['priority' => $oldPriority],
                    newValues: ['priority' => $newPriority],
                    isInternal: false,
                    createdAt: $now
                );
            }

            return $locked->fresh([
                'customer:id,name,customer_code',
                'project:id,name,project_code,status_id',
                'category:id,name,color',
                'status:id,name,color,type',
                'assignee:id,name',
            ]);
        });
    }

    /**
     * Sanitize rich-text HTML content using the PMS HTMLPurifier convention.
     */
    public static function sanitizeHtml(string $content): string
    {
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('HTML.DefinitionID', 'ticket-quill-html');
        $config->set('HTML.DefinitionRev', 1);
        $config->set('HTML.Allowed', implode(',', [
            'p[class]',
            'br',
            'strong',
            'b',
            'em',
            'i',
            'u',
            's',
            'span[class]',
            'ol[class]',
            'ul[class]',
            'li[class|data-list]',
            'a[href|title|target|rel]',
            'h1[class]',
            'h2[class]',
            'h3[class]',
            'h4[class]',
            'h5[class]',
            'h6[class]',
            'blockquote[class]',
            'code',
            'pre[class]',
            'table[class]',
            'thead',
            'tbody',
            'tfoot',
            'tr',
            'th[colspan|rowspan]',
            'td[colspan|rowspan|data-row]',
            'colgroup',
            'col[width]',
        ]));
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Attr.AllowedRel', ['noopener', 'noreferrer']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('Attr.AllowedClasses', [
            'ql-align-center',
            'ql-align-right',
            'ql-align-justify',
            'ql-indent-1',
            'ql-indent-2',
            'ql-indent-3',
            'ql-indent-4',
            'ql-indent-5',
            'ql-indent-6',
            'ql-indent-7',
            'ql-indent-8',
            'ql-table-better',
        ]);

        if ($def = $config->maybeGetRawHTMLDefinition()) {
            $def->addAttribute('li', 'data-list', 'Enum#bullet,ordered,checked,unchecked');
            $def->addAttribute('td', 'data-row', 'Text');
        }

        return trim((new \HTMLPurifier($config))->purify($content));
    }

    /**
     * Extract normalized plain text from HTML content to check for meaningful body text.
     */
    public static function extractPlainText(string $html): string
    {
        $decoded = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace("\xc2\xa0", ' ', $decoded));
    }

    /**
     * Apply allowlisted listing filters.
     *
     * @param  array<string, mixed>  $filters
     */
    protected function applyListingFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['customer_id']) && is_numeric($filters['customer_id'])) {
            $query->forCustomer((int) $filters['customer_id']);
        }

        if (! empty($filters['project_id']) && is_numeric($filters['project_id'])) {
            $query->forProject((int) $filters['project_id']);
        }

        if (! empty($filters['category_id']) && is_numeric($filters['category_id'])) {
            $query->where('tickets.category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['status_id']) && is_numeric($filters['status_id'])) {
            $query->where('tickets.status_id', (int) $filters['status_id']);
        }

        if (! empty($filters['status_type']) && is_string($filters['status_type']) && array_key_exists($filters['status_type'], TicketStatus::types())) {
            $query->ofStatusType($filters['status_type']);
        }

        if (! empty($filters['priority']) && is_string($filters['priority']) && array_key_exists($filters['priority'], Ticket::priorities())) {
            $query->ofPriority($filters['priority']);
        }

        $unassigned = filter_var($filters['unassigned'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $assignment = $filters['assignment'] ?? null;
        if ($unassigned === true || $assignment === 'unassigned') {
            $query->unassigned();
        } elseif ($assignment === 'assigned') {
            $query->whereNotNull('tickets.assigned_to');
        } elseif (! empty($filters['assigned_to']) && is_numeric($filters['assigned_to'])) {
            $query->assignedTo((int) $filters['assigned_to']);
        }

        $readStatus = $filters['read_status'] ?? null;
        if ($readStatus === 'unread') {
            $query->where(function (Builder $unreadQuery) {
                $unreadQuery->where(function (Builder $initialQuery) {
                    $initialQuery->where('tickets.created_by_type', Customer::class)
                        ->where('tickets.is_read', false);
                })->orWhereHas('messages', function (Builder $messageQuery) {
                    $messageQuery->where('ticket_messages.message_type', TicketMessage::TYPE_CUSTOMER_REPLY)
                        ->where('ticket_messages.is_internal', false)
                        ->where('ticket_messages.is_read', false)
                        ->whereNull('ticket_messages.deleted_at');
                });
            });
        } elseif ($readStatus === 'read') {
            $query->where(function (Builder $readQuery) {
                $readQuery->where(function (Builder $initialQuery) {
                    $initialQuery->where('tickets.created_by_type', '!=', Customer::class)
                        ->orWhere('tickets.is_read', true);
                })->whereDoesntHave('messages', function (Builder $messageQuery) {
                    $messageQuery->where('ticket_messages.message_type', TicketMessage::TYPE_CUSTOMER_REPLY)
                        ->where('ticket_messages.is_internal', false)
                        ->where('ticket_messages.is_read', false)
                        ->whereNull('ticket_messages.deleted_at');
                });
            });
        }

        if (! empty($filters['created_from']) && is_string($filters['created_from'])) {
            $query->whereDate('tickets.created_at', '>=', $filters['created_from']);
        }

        if (! empty($filters['created_to']) && is_string($filters['created_to'])) {
            $query->whereDate('tickets.created_at', '<=', $filters['created_to']);
        }
    }

    /**
     * Apply safe allowlisted database-level sorting.
     *
     * @param  array<string, mixed>  $filters
     */
    protected function applyListingSorting(Builder $query, array $filters): void
    {
        $sortBy = $filters['sort_by'] ?? null;
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        if (! is_string($sortBy) || ! in_array($sortBy, self::ALLOWED_SORT_COLUMNS, true)) {
            $query->orderByRaw('COALESCE(tickets.last_internal_activity_at, tickets.created_at) DESC')
                ->orderByDesc('tickets.id');

            return;
        }

        match ($sortBy) {
            'customer.name' => $query
                ->leftJoin('customers as sort_customers', 'tickets.customer_id', '=', 'sort_customers.id')
                ->orderBy('sort_customers.name', $sortDir)
                ->orderByDesc('tickets.id'),
            'project.name' => $query
                ->leftJoin('projects as sort_projects', 'tickets.project_id', '=', 'sort_projects.id')
                ->orderBy('sort_projects.name', $sortDir)
                ->orderByDesc('tickets.id'),
            'category.name' => $query
                ->leftJoin('ticket_categories as sort_categories', 'tickets.category_id', '=', 'sort_categories.id')
                ->orderBy('sort_categories.name', $sortDir)
                ->orderByDesc('tickets.id'),
            'assignee.name' => $query
                ->leftJoin('users as sort_assignees', 'tickets.assigned_to', '=', 'sort_assignees.id')
                ->orderByRaw('CASE WHEN tickets.assigned_to IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('sort_assignees.name', $sortDir)
                ->orderByDesc('tickets.id'),
            'status.name' => $query
                ->leftJoin('ticket_statuses as sort_statuses', 'tickets.status_id', '=', 'sort_statuses.id')
                ->orderBy('sort_statuses.name', $sortDir)
                ->orderByDesc('tickets.id'),
            'priority' => $query
                ->orderByRaw(
                    "CASE tickets.priority WHEN 'low' THEN 1 WHEN 'medium' THEN 2 WHEN 'high' THEN 3 WHEN 'urgent' THEN 4 ELSE 5 END "
                        . ($sortDir === 'asc' ? 'ASC' : 'DESC')
                )
                ->orderByDesc('tickets.id'),
            'last_internal_activity_at' => $query
                ->orderByRaw('COALESCE(tickets.last_internal_activity_at, tickets.created_at) ' . ($sortDir === 'asc' ? 'ASC' : 'DESC'))
                ->orderByDesc('tickets.id'),
            default => $query
                ->orderBy('tickets.' . $sortBy, $sortDir)
                ->orderByDesc('tickets.id'),
        };
    }

    /**
     * Validate that the selected project is active, non-system, in an eligible status,
     * and accessible to the creator.
     */
    protected function resolveEligibleProject(Model $creator, int $projectId): Project
    {
        $project = Project::query()
            ->with(['projectStatus', 'customer'])
            ->find($projectId);

        if (! $project || ! $project->is_active) {
            throw ValidationException::withMessages([
                'project_id' => ['The selected project is invalid or inactive.'],
            ]);
        }

        if ($project->is_system) {
            throw ValidationException::withMessages([
                'project_id' => ['Tickets cannot be created for system projects.'],
            ]);
        }

        $projectStatus = $project->projectStatus;
        if (
            ! $projectStatus
            || $projectStatus->trashed()
            || ! in_array($projectStatus->type, self::ELIGIBLE_PROJECT_STATUS_TYPES, true)
        ) {
            throw ValidationException::withMessages([
                'project_id' => ['Tickets cannot be created for archived or cancelled projects.'],
            ]);
        }

        if ($creator instanceof User) {
            if (! $creator->is_active || $creator->delete_status || $creator->trashed()) {
                abort(403, 'Inactive employees cannot create tickets.');
            }

            $hasProjectAccess = $creator->is_super_admin
                || $creator->can('project.view_all_projects')
                || $project->hasActiveMember($creator);

            if (! $hasProjectAccess) {
                abort(403, 'You do not have access to the selected project.');
            }
        } elseif ($creator instanceof Customer) {
            if (! $creator->is_active || ! $creator->login_enabled || $creator->trashed() || (int) $project->customer_id !== (int) $creator->getKey()) {
                abort(403, 'You do not have access to the selected project.');
            }
        } else {
            abort(403, 'Unsupported ticket creator.');
        }

        return $project;
    }

    /**
     * Validate and return the customer derived from the selected project.
     */
    protected function resolveEligibleCustomer(Project $project): Customer
    {
        if (! $project->customer_id) {
            throw ValidationException::withMessages([
                'project_id' => ['The selected project does not have an associated customer.'],
            ]);
        }

        $customer = $project->customer;
        if (! $customer || $customer->trashed() || ! $customer->is_active) {
            throw ValidationException::withMessages([
                'project_id' => ['The customer associated with the selected project is inactive or unavailable.'],
            ]);
        }

        return $customer;
    }

    /**
     * Resolve an active selected category or fall back to the active default category.
     */
    protected function resolveCategory(?int $categoryId): TicketCategory
    {
        if ($categoryId !== null && $categoryId > 0) {
            $category = TicketCategory::query()
                ->active()
                ->find($categoryId);

            if (! $category) {
                throw ValidationException::withMessages([
                    'category_id' => ['The selected ticket category is invalid or inactive.'],
                ]);
            }

            return $category;
        }

        $defaultCategory = TicketCategory::query()
            ->active()
            ->default()
            ->first();

        if (! $defaultCategory) {
            throw ValidationException::withMessages([
                'category_id' => ['No active default ticket category is configured.'],
            ]);
        }

        return $defaultCategory;
    }

    /**
     * Resolve the active default open status from Ticket Settings.
     */
    protected function resolveDefaultOpenStatus(): TicketStatus
    {
        $defaultStatus = TicketStatus::query()
            ->active()
            ->default()
            ->ofType(TicketStatus::TYPE_OPEN)
            ->first();

        if (! $defaultStatus) {
            throw ValidationException::withMessages([
                'status_id' => ['No active default open ticket status is configured.'],
            ]);
        }

        return $defaultStatus;
    }

    /**
     * Validate and resolve ticket priority.
     */
    protected function resolvePriority(?string $priority): string
    {
        if ($priority === null || $priority === '') {
            return Ticket::DEFAULT_PRIORITY;
        }

        if (! array_key_exists($priority, Ticket::priorities())) {
            throw ValidationException::withMessages([
                'priority' => ['The selected ticket priority is invalid.'],
            ]);
        }

        return $priority;
    }

    /**
     * Automatically resolve the initial assignee from active project members:
     * 1. Active Team Leader
     * 2. Active Coordinator
     * 3. Active Manager
     * 4. Unassigned (null)
     */
    protected function resolveInitialAssignee(Project $project): ?User
    {
        $eligibleMembers = $project->activeMembers()
            ->where('users.is_active', true)
            ->where('users.delete_status', false)
            ->whereNull('users.deleted_at')
            ->orderBy('project_members.id')
            ->get();

        foreach (self::INITIAL_ASSIGNMENT_ROLES as $role) {
            $candidate = $eligibleMembers->first(function (User $member) use ($role): bool {
                if (($member->pivot->project_role ?? null) !== $role) {
                    return false;
                }

                return $member->is_super_admin || $member->canAny(['ticket.view', 'ticket.view_all']);
            });

            if ($candidate instanceof User) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Generate a collision-safe temporary reference within VARCHAR(30).
     */
    protected function generateTemporaryReference(): string
    {
        do {
            $candidate = 'TMP-' . Str::upper(Str::random(22));
        } while (Ticket::withTrashed()->where('ticket_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * Format the immutable ticket number from the auto-incrementing primary key.
     */
    protected function formatTicketNumber(int $ticketId): string
    {
        return sprintf('TKT-%06d', $ticketId);
    }

    /**
     * Safely resolve and execute Customer Portal ticket notification callbacks after commit.
     */
    private function dispatchCustomerPortalNotification(int $ticketId, string $notificationType, callable $callback,): void
    {
        DB::afterCommit(function () use ($ticketId, $notificationType, $callback): void {
            try {
                $service = app(CustomerTicketNotificationService::class);
                $callback($service);
            } catch (\Throwable $exception) {
                Log::error('Customer portal ticket notification callback failed.', [
                    'ticket_id' => $ticketId,
                    'type' => $notificationType,
                    'exception_class' => $exception::class,
                ]);
            }
        });
    }
}
