<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketAssignmentRequest;
use App\Http\Requests\TicketFilterRequest;
use App\Http\Requests\TicketMarkAsReadRequest;
use App\Http\Requests\TicketReplyRequest;
use App\Http\Requests\TicketStatusUpdateRequest;
use App\Http\Requests\TicketStoreRequest;
use App\Http\Requests\TicketUpdateRequest;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function __construct(
        protected TicketService $ticketService
    ) {}

    /**
     * Display a listing of accessible tickets or return AJAX partial HTML.
     */
    public function index(TicketFilterRequest $request): View|JsonResponse
    {
        $user = $request->user();
        $filters = $request->filterParams();

        $tickets = $this->ticketService->list($user, $filters, $filters['per_page']);
        $summary = $this->ticketService->getSummaryCounts($user);
        $filterOptions = $this->ticketService->getFilterOptions($user, $filters['project_id']);
        $unreadCount = $this->ticketService->getInternalUnreadTicketCount($user);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => [
                    'tickets' => $tickets,
                    'summary' => $summary,
                    'filters' => $filters,
                    'unread_count' => $unreadCount,
                    'summary_html' => view('tickets.partials.summary-cards', [
                        'summary' => $summary,
                        'filters' => $filters,
                    ])->render(),
                    'list_html' => view('tickets.partials.list', [
                        'tickets' => $tickets,
                        'perPage' => $filters['per_page'],
                        'filters' => $filters,
                    ])->render(),
                ],
            ], Response::HTTP_OK);
        }

        return view('tickets.index', [
            'pageTitle' => 'Tickets',
            'tickets' => $tickets,
            'summary' => $summary,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'perPage' => $filters['per_page'],
            'perPageOptions' => TicketService::ALLOWED_PER_PAGE,
            'unreadCount' => $unreadCount,
        ]);
    }

    /**
     * Retrieve Create Ticket modal dependencies.
     */
    public function create(Request $request): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->ticketService->getCreateDependencies($request->user()),
        ], Response::HTTP_OK);
    }

    /**
     * Lazy-search eligible projects for ticket creation.
     */
    public function searchProjects(Request $request): JsonResponse
    {
        $projects = $this->ticketService->searchEligibleProjects(
            $request->user(),
            $request->input('q', '')
        );

        return response()->json($projects, Response::HTTP_OK);
    }

    /**
     * Store a newly created ticket on behalf of a project's customer.
     */
    public function store(TicketStoreRequest $request): JsonResponse
    {
        $ticket = $this->ticketService->create(
            $request->user(),
            $request->validated(),
            $request->file('attachments', [])
        );

        return response()->json([
            'status' => true,
            'message' => 'Ticket created successfully.',
            'data' => $ticket,
        ], Response::HTTP_CREATED);
    }

    /**
     * Retrieve authorised Edit Ticket modal dependencies.
     */
    public function edit(Request $request, int $ticket): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->ticketService->getEditDependencies($request->user(), $ticket),
        ], Response::HTTP_OK);
    }

    /**
     * Update approved metadata on an accessible ticket.
     */
    public function update(TicketUpdateRequest $request, int $ticket): JsonResponse
    {
        $accessibleTicket = $this->ticketService->findAccessibleOrFail($request->user(), $ticket);
        $updated = $this->ticketService->updateMetadata($accessibleTicket, $request->user(), $request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Ticket updated successfully.',
            'data' => $updated,
        ], Response::HTTP_OK);
    }

    /**
     * Display an accessible ticket's details, conversation history, and activity timeline.
     */
    public function show(Request $request, int $ticket): View|JsonResponse
    {
        $user = $request->user();
        $messagesPage = max(1, $request->integer('messages_page', 1));
        $details = $this->ticketService->getTicketDetails($user, $ticket, 20, $messagesPage);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => [
                    'ticket' => $details['ticket'],
                    'actions' => $details['actions'],
                    'unread' => $details['unread'],
                    'messages_last_page' => $details['messages']->lastPage(),
                    'header_html' => view('tickets.partials.detail-header', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'info_html' => view('tickets.partials.ticket-information', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'description_html' => view('tickets.partials.description', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'conversation_html' => view('tickets.partials.conversation', [
                        'ticket' => $details['ticket'],
                        'messages' => $details['messages'],
                    ])->render(),
                    'reply_html' => view('tickets.partials.reply-form', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'timeline_html' => view('tickets.partials.activity-timeline', [
                        'activities' => $details['activities'],
                    ])->render(),
                ],
            ], Response::HTTP_OK);
        }

        return view('tickets.show', array_merge($details, [
            'pageTitle' => $details['ticket']['ticket_number'] . ' — ' . $details['ticket']['subject'],
        ]));
    }

    /**
     * Submit a public staff reply or private internal note on an accessible ticket.
     */
    public function reply(TicketReplyRequest $request, int $ticket): JsonResponse
    {
        $result = $this->ticketService->replyToTicket(
            $request->user(),
            $ticket,
            $request->validated(),
            $request->file('attachments', [])
        );

        return response()->json([
            'status' => true,
            'message' => $result['message_type'] === \App\Models\TicketMessage::TYPE_INTERNAL_NOTE
                ? 'Internal note added successfully.'
                : 'Reply sent successfully.',
            'data' => $result,
        ], Response::HTTP_CREATED);
    }

    /**
     * Idempotently acknowledge displayed unread customer communication for the internal team.
     */
    public function markAsRead(TicketMarkAsReadRequest $request, int $ticket): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->ticketService->markTicketAsRead(
            $request->user(),
            $ticket,
            $validated['message_ids'] ?? [],
            (bool) ($validated['acknowledge_initial'] ?? true)
        );

        return response()->json([
            'status' => true,
            'data' => $result,
        ], Response::HTTP_OK);
    }

    /**
     * Stream an authorised initial or conversation ticket attachment preview.
     */
    public function previewAttachment(Request $request, int $ticket, int $attachment): StreamedResponse
    {
        return $this->ticketService->previewTicketAttachment($request->user(), $ticket, $attachment);
    }

    /**
     * Retrieve eligible project members for manual ticket assignment.
     */
    public function assignmentOptions(Request $request, int $ticket): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->ticketService->getAssignmentDependencies($request->user(), $ticket),
        ], Response::HTTP_OK);
    }

    /**
     * Assign, reassign, or unassign an accessible ticket.
     */
    public function updateAssignment(TicketAssignmentRequest $request, int $ticket): JsonResponse
    {
        $assignedTo = $request->validated('assigned_to');
        $result = $this->ticketService->assignTicket(
            $request->user(),
            $ticket,
            $assignedTo !== null ? (int) $assignedTo : null
        );

        $message = match (true) {
            ! $result['changed'] => 'Ticket assignment unchanged.',
            $result['assigned_to'] === null => 'Ticket assignment removed.',
            default => 'Ticket assignment updated successfully.',
        };

        return response()->json([
            'status' => true,
            'message' => $message,
            'data' => $result,
        ], Response::HTTP_OK);
    }

    /**
     * Retrieve permitted target statuses for an accessible ticket.
     */
    public function statusOptions(Request $request, int $ticket): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->ticketService->getStatusDependencies($request->user(), $ticket),
        ], Response::HTTP_OK);
    }

    /**
     * Transition an accessible ticket to an authorised target status.
     */
    public function updateStatus(TicketStatusUpdateRequest $request, int $ticket): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->ticketService->updateTicketStatus(
            $request->user(),
            $ticket,
            (int) $validated['status_id'],
            $validated['reason'] ?? null
        );

        return response()->json([
            'status' => true,
            'message' => $result['changed'] ? 'Ticket status updated successfully.' : 'Ticket status unchanged.',
            'data' => $result,
        ], Response::HTTP_OK);
    }
}
