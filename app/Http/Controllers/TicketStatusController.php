<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketStatusRequest;
use App\Models\TicketStatus;
use App\Services\TicketStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TicketStatusController extends Controller
{
    protected string $pageTitle;

    public function __construct(protected TicketStatusService $ticketStatusService)
    {
        $this->pageTitle = 'Ticket Statuses';
        view()->share(['pageTitle' => $this->pageTitle]);
    }

    /**
     * Display a listing of ticket statuses.
     */
    public function index(Request $request): View|JsonResponse
    {
        $perPage = (int) $request->input('per_page', config('constants.per_page_count', 10));
        $types = TicketStatus::types();
        $ticketStatuses = $this->ticketStatusService->list($request->all(), $perPage);
        $nextSortOrder = $this->ticketStatusService->getNextSortOrder();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => $ticketStatuses,
                'next_sort_order' => $nextSortOrder,
                'types' => $types,
            ]);
        }

        return view('settings.ticket-statuses.index', compact('ticketStatuses', 'perPage', 'nextSortOrder', 'types'));
    }

    /**
     * Show the form for creating a new ticket status.
     */
    public function create(Request $request): View|JsonResponse
    {
        $types = TicketStatus::types();
        $nextSortOrder = $this->ticketStatusService->getNextSortOrder();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'next_sort_order' => $nextSortOrder,
                'types' => $types,
            ]);
        }

        return view('settings.ticket-statuses.create', compact('nextSortOrder', 'types'));
    }

    /**
     * Store a newly created ticket status.
     */
    public function store(TicketStatusRequest $request): JsonResponse
    {
        $ticketStatus = $this->ticketStatusService->create($request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Ticket status created successfully.',
            'data' => $ticketStatus,
        ]);
    }

    /**
     * Show the form for editing the specified ticket status.
     */
    public function edit(Request $request, TicketStatus $ticketStatus): View|JsonResponse
    {
        $types = TicketStatus::types();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => $ticketStatus,
                'types' => $types,
            ]);
        }

        return view('settings.ticket-statuses.edit', compact('ticketStatus', 'types'));
    }

    /**
     * Update the specified ticket status.
     */
    public function update(TicketStatusRequest $request, TicketStatus $ticketStatus): JsonResponse
    {
        $data = $request->validated();

        if (
            array_key_exists('is_active', $data)
            && (bool) $data['is_active'] !== (bool) $ticketStatus->is_active
            && ! $request->user()?->can('ticket_settings.status_change')
        ) {
            abort(403, 'You do not have permission to change the active status.');
        }

        $updated = $this->ticketStatusService->update($ticketStatus, $data);

        return response()->json([
            'status' => true,
            'message' => 'Ticket status updated successfully.',
            'data' => $updated,
        ]);
    }

    /**
     * Soft-delete the specified ticket status.
     */
    public function destroy(Request $request, TicketStatus $ticketStatus): JsonResponse|RedirectResponse
    {
        try {
            $this->ticketStatusService->delete($ticketStatus);
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                throw $e;
            }

            $message = collect($e->errors())->flatten()->first() ?? 'Ticket status cannot be deleted.';

            return redirect()
                ->route('settings.ticket-statuses.index')
                ->with('error', $message);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'message' => 'Ticket status deleted successfully.',
            ]);
        }

        return redirect()
            ->route('settings.ticket-statuses.index')
            ->with('success', 'Ticket status deleted successfully.');
    }

    /**
     * Toggle active/inactive status of a ticket status.
     */
    public function toggleStatus(Request $request): JsonResponse
    {
        $request->validate([
            'id' => ['required', 'integer', 'exists:ticket_statuses,id'],
        ]);

        $ticketStatus = $this->ticketStatusService->toggleStatus((int) $request->input('id'));

        return response()->json([
            'success' => true,
            'is_active' => $ticketStatus->is_active,
            'message' => 'Status updated successfully',
        ], Response::HTTP_OK);
    }
}
