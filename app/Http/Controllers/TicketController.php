<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketFilterRequest;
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
     * Stream an authorised initial ticket attachment preview.
     */
    public function previewAttachment(Request $request, int $ticket, int $attachment): StreamedResponse
    {
        return $this->ticketService->previewInitialAttachment($request->user(), $ticket, $attachment);
    }
}
