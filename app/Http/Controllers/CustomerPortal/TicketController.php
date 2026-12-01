<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerPortal\TicketFilterRequest;
use App\Http\Requests\CustomerPortal\TicketMarkAsReadRequest;
use App\Http\Requests\CustomerPortal\TicketReopenRequest;
use App\Http\Requests\CustomerPortal\TicketReplyRequest;
use App\Http\Requests\CustomerPortal\TicketStoreRequest;
use App\Http\Requests\CustomerPortal\TicketUpdateRequest;
use App\Models\Customer;
use App\Services\CustomerPortal\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService
    ) {}

    /**
     * Render the customer ticket listing page or return AJAX/JSON listing data.
     */
    public function index(TicketFilterRequest $request): View|JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $filters = $request->filterParams();

        $tickets = $this->ticketService->getTickets($customer, $filters);
        $summary = $this->ticketService->getTicketSummary($customer);
        $filterOptions = $this->ticketService->getFilterOptions($customer);
        $hasAnyTickets = $this->ticketService->hasAnyTickets($customer);
        $unreadCount = $this->ticketService->getUnreadTicketCount($customer);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => [
                    'tickets' => $tickets,
                    'summary' => $summary,
                    'filters' => $filters,
                    'filter_options' => $filterOptions,
                    'sorting' => [
                        'sort_by' => $filters['sort_by'],
                        'sort_dir' => $filters['sort_dir'],
                        'allowed_columns' => TicketService::ALLOWED_SORT_COLUMNS,
                    ],
                    'per_page_options' => TicketService::ALLOWED_PER_PAGE,
                    'unread_count' => $unreadCount,
                    'summary_html' => view('customer-portal.tickets.partials.summary-cards', [
                        'summary' => $summary,
                        'filters' => $filters,
                    ])->render(),
                    'list_html' => view('customer-portal.tickets.partials.list', [
                        'tickets' => $tickets,
                        'hasAnyTickets' => $hasAnyTickets,
                        'filters' => $filters,
                    ])->render(),
                ],
            ], Response::HTTP_OK);
        }

        return view('customer-portal.tickets.index', [
            'tickets' => $tickets,
            'summary' => $summary,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'hasAnyTickets' => $hasAnyTickets,
            'perPageOptions' => TicketService::ALLOWED_PER_PAGE,
            'unreadCount' => $unreadCount,
        ]);
    }

    /**
     * Retrieve ticket creation form dependencies for the authenticated customer.
     */
    public function create(Request $request): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $preselectedProjectId = $request->filled('project_id') && is_numeric($request->input('project_id'))
            ? (int) $request->input('project_id')
            : null;

        return response()->json([
            'status' => true,
            'data' => $this->ticketService->getCreateDependencies($customer, $preselectedProjectId),
        ], Response::HTTP_OK);
    }

    /**
     * Create a new ticket for the authenticated customer.
     */
    public function store(TicketStoreRequest $request): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $ticket = $this->ticketService->createTicket(
            $customer,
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
     * Render customer-owned ticket details, public conversation, and public activities.
     */
    public function show(Request $request, int $ticket): View|JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $messagesPage = max(1, $request->integer('messages_page', 1));
        $details = $this->ticketService->getTicketDetails($customer, $ticket, 20, $messagesPage);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => [
                    'ticket' => $details['ticket'],
                    'actions' => $details['actions'],
                    'unread' => $details['unread'],
                    'messages_last_page' => $details['messages']->lastPage(),
                    'actions_html' => view('customer-portal.tickets.partials.lifecycle-actions', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'info_html' => view('customer-portal.tickets.partials.ticket-information', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'description_html' => view('customer-portal.tickets.partials.description', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'conversation_html' => view('customer-portal.tickets.partials.conversation', [
                        'ticket' => $details['ticket'],
                        'messages' => $details['messages'],
                    ])->render(),
                    'reply_html' => view('customer-portal.tickets.partials.reply-form', [
                        'ticket' => $details['ticket'],
                    ])->render(),
                    'timeline_html' => view('customer-portal.tickets.partials.activity-timeline', [
                        'activities' => $details['activities'],
                    ])->render(),
                ],
            ], Response::HTTP_OK);
        }

        return view('customer-portal.tickets.show', $details);
    }

    /**
     * Retrieve authorised Edit Ticket modal dependencies.
     */
    public function edit(int $ticket): JsonResponse
    {
        $customer = $this->authenticatedCustomer();

        return response()->json([
            'status' => true,
            'data' => $this->ticketService->getEditDependencies($customer, $ticket),
        ], Response::HTTP_OK);
    }

    /**
     * Update an eligible customer-owned ticket.
     */
    public function update(TicketUpdateRequest $request, int $ticket): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $updated = $this->ticketService->updateTicket(
            $customer,
            $ticket,
            $request->validated(),
            $request->file('attachments', []),
            $request->input('removed_attachment_ids', [])
        );

        return response()->json([
            'status' => true,
            'message' => 'Ticket updated successfully.',
            'data' => $updated,
        ], Response::HTTP_OK);
    }

    /**
     * Process a customer reply with optional private attachments.
     */
    public function reply(TicketReplyRequest $request, int $ticket): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $result = $this->ticketService->replyToTicket(
            $customer,
            $ticket,
            $request->validated(),
            $request->file('attachments', [])
        );

        return response()->json([
            'status' => true,
            'message' => 'Reply sent successfully.',
            'data' => $result,
        ], Response::HTTP_CREATED);
    }

    /**
     * Confirm resolution of a resolved customer ticket, transitioning it to Closed.
     */
    public function confirmResolution(int $ticket): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $result = $this->ticketService->confirmResolution($customer, $ticket);

        return response()->json([
            'status' => true,
            'message' => 'Ticket resolution confirmed.',
            'data' => $result,
        ], Response::HTTP_OK);
    }

    /**
     * Reopen a resolved customer ticket with a required reopening reason and optional attachments.
     */
    public function reopen(TicketReopenRequest $request, int $ticket): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $result = $this->ticketService->reopenTicket(
            $customer,
            $ticket,
            $request->validated(),
            $request->file('attachments', [])
        );

        return response()->json([
            'status' => true,
            'message' => 'Ticket reopened successfully.',
            'data' => $result,
        ], Response::HTTP_OK);
    }

    /**
     * Cancel an eligible unread open customer ticket.
     */
    public function cancel(int $ticket): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $result = $this->ticketService->cancelTicket($customer, $ticket);

        return response()->json([
            'status' => true,
            'message' => 'Ticket cancelled successfully.',
            'data' => $result,
        ], Response::HTTP_OK);
    }

    /**
     * Stream an authorised ticket or public-message attachment download.
     */
    public function downloadAttachment(int $ticket, int $attachment): StreamedResponse
    {
        $customer = $this->authenticatedCustomer();

        return $this->ticketService->downloadCustomerAttachment($customer, $ticket, $attachment);
    }

    /**
     * Remove an eligible initial ticket attachment while the ticket remains editable.
     */
    public function destroyAttachment(int $ticket, int $attachment): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $result = $this->ticketService->destroyInitialAttachment($customer, $ticket, $attachment);

        return response()->json([
            'status' => true,
            'message' => 'Attachment removed successfully.',
            'data' => $result,
        ], Response::HTTP_OK);
    }

    /**
     * Idempotently acknowledge displayed unread customer-facing ticket communication.
     */
    public function markAsRead(TicketMarkAsReadRequest $request, int $ticket): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $validated = $request->validated();

        $result = $this->ticketService->markAsRead(
            $customer,
            $ticket,
            $validated['message_ids'] ?? [],
            (bool) ($validated['acknowledge_initial'] ?? true)
        );

        return response()->json([
            'status' => true,
            'data' => $result,
        ], Response::HTTP_OK);
    }

    private function authenticatedCustomer(): Customer
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');

        /** @var Customer $customer */
        $customer = Auth::guard($guard)->user();

        return $customer;
    }
}
