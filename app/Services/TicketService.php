<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketCategory;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TicketService
{
    /**
     * Allowlisted sortable columns for ticket listing.
     *
     * @var array<int, string>
     */
    private const SORTABLE_COLUMNS = [
        'ticket_number',
        'subject',
        'priority',
        'created_at',
        'updated_at',
        'last_public_activity_at',
        'last_internal_activity_at',
    ];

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
     * Assignment role priority order for automatic initial assignment.
     *
     * @var array<int, string>
     */
    private const INITIAL_ASSIGNMENT_ROLES = [
        'team_leader',
        'coordinator',
        'manager',
    ];

    public function __construct(
        protected TicketActivityService $ticketActivityService,
        protected AttachmentService $attachmentService
    ) {}

    /**
     * Base query for tickets accessible to the given internal employee.
     */
    public function accessibleQuery(User $user): Builder
    {
        return Ticket::query()->accessibleBy($user);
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
    public function list(User $user, array $filters = [], ?int $perPage = null): LengthAwarePaginator
    {
        $resolvedPerPage = $perPage ?? (int) config('constants.per_page_count', 20);
        if ($resolvedPerPage < 1) {
            $resolvedPerPage = (int) config('constants.per_page_count', 20);
        }

        $query = $this->accessibleQuery($user)
            ->with([
                'customer:id,name,customer_code',
                'project:id,name,project_code,status_id',
                'category:id,name,color',
                'status:id,name,color,type',
                'assignee:id,name',
            ]);

        if (! empty($filters['search']) && is_string($filters['search'])) {
            $query->filter([
                'search' => trim($filters['search']),
                'search_condition' => $filters['search_condition'] ?? 'contains',
            ]);
        }

        $this->applyListingFilters($query, $filters);

        $sortBy = $filters['sort_by'] ?? null;
        if (is_string($sortBy) && in_array($sortBy, self::SORTABLE_COLUMNS, true)) {
            $query->sort([
                'sort_by' => $sortBy,
                'sort_dir' => $filters['sort_dir'] ?? 'asc',
            ])->orderByDesc('tickets.id');
        } else {
            $query->orderByRaw('COALESCE(tickets.last_internal_activity_at, tickets.created_at) DESC')
                ->orderByDesc('tickets.id');
        }

        return $query->paginate($resolvedPerPage)->withQueryString();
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

        $assignee = $this->resolveInitialAssignee($project);
        $now = now()->utc();
        $uploadedFiles = [];

        try {
            return DB::transaction(function () use (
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
                        'local',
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
                        'disk' => $uploaded->disk ?? 'local',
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

                return $ticket->fresh([
                    'customer:id,name,customer_code',
                    'project:id,name,project_code,status_id',
                    'category:id,name,color',
                    'status:id,name,color,type',
                    'assignee:id,name',
                ]);
            });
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
        if ($unassigned === true) {
            $query->unassigned();
        } elseif (! empty($filters['assigned_to']) && is_numeric($filters['assigned_to'])) {
            $query->assignedTo((int) $filters['assigned_to']);
        }

        if (! empty($filters['created_from']) && is_string($filters['created_from'])) {
            $query->whereDate('tickets.created_at', '>=', $filters['created_from']);
        }

        if (! empty($filters['created_to']) && is_string($filters['created_to'])) {
            $query->whereDate('tickets.created_at', '<=', $filters['created_to']);
        }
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

                return $member->is_super_admin || $member->can('ticket.view');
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
}
