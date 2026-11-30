<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketStoreRequest;
use App\Http\Requests\TicketUpdateRequest;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TicketController extends Controller
{
    public function __construct(
        protected TicketService $ticketService
    ) {}

    /**
     * Display a listing of accessible tickets.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->input('per_page', config('constants.per_page_count', 20));
        $tickets = $this->ticketService->list($request->user(), $request->all(), $perPage);

        return response()->json([
            'status' => true,
            'data' => $tickets,
        ], Response::HTTP_OK);
    }

    /**
     * Store a newly created ticket on behalf of a project's customer.
     */
    public function store(TicketStoreRequest $request): JsonResponse
    {
        $ticket = $this->ticketService->create($request->user(), $request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Ticket created successfully.',
            'data' => $ticket,
        ], Response::HTTP_CREATED);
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
}
