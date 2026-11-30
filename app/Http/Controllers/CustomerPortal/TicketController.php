<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerPortal\TicketFilterRequest;
use App\Http\Requests\CustomerPortal\TicketStoreRequest;
use App\Models\Customer;
use App\Services\CustomerPortal\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService
    ) {}

    /**
     * Retrieve customer tickets, summary counts, filter options, and unread count.
     */
    public function index(TicketFilterRequest $request): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $filters = $request->filterParams();

        return response()->json([
            'status' => true,
            'data' => [
                'tickets' => $this->ticketService->getTickets($customer, $filters),
                'summary' => $this->ticketService->getTicketSummary($customer),
                'filters' => $filters,
                'filter_options' => $this->ticketService->getFilterOptions($customer),
                'sorting' => [
                    'sort_by' => $filters['sort_by'],
                    'sort_dir' => $filters['sort_dir'],
                    'allowed_columns' => TicketService::ALLOWED_SORT_COLUMNS,
                ],
                'per_page_options' => TicketService::ALLOWED_PER_PAGE,
                'unread_count' => $this->ticketService->getUnreadTicketCount($customer),
            ],
        ], Response::HTTP_OK);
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

    private function authenticatedCustomer(): Customer
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');

        /** @var Customer $customer */
        $customer = Auth::guard($guard)->user();

        return $customer;
    }
}
