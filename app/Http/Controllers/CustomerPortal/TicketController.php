<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerPortal\TicketFilterRequest;
use App\Http\Requests\CustomerPortal\TicketStoreRequest;
use App\Http\Requests\CustomerPortal\TicketUpdateRequest;
use App\Models\Customer;
use App\Services\CustomerPortal\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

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
        $ticket = $this->ticketService->createTicket($customer, $request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Ticket created successfully.',
            'data' => $ticket,
        ], Response::HTTP_CREATED);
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
        $updated = $this->ticketService->updateTicket($customer, $ticket, $request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Ticket updated successfully.',
            'data' => $updated,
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
