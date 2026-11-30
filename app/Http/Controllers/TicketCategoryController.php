<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketCategoryRequest;
use App\Models\TicketCategory;
use App\Services\TicketCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TicketCategoryController extends Controller
{
    protected string $pageTitle;

    public function __construct(protected TicketCategoryService $ticketCategoryService)
    {
        $this->pageTitle = 'Ticket Categories';
        view()->share(['pageTitle' => $this->pageTitle]);
    }

    /**
     * Display a listing of ticket categories.
     */
    public function index(Request $request): View|JsonResponse
    {
        $perPage = (int) $request->input('per_page', config('constants.per_page_count', 10));
        $ticketCategories = $this->ticketCategoryService->list($request->all(), $perPage);
        $nextSortOrder = $this->ticketCategoryService->getNextSortOrder();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => $ticketCategories,
                'next_sort_order' => $nextSortOrder,
            ]);
        }

        return view('settings.ticket-categories.index', compact('ticketCategories', 'perPage', 'nextSortOrder'));
    }

    /**
     * Show the form for creating a new ticket category.
     */
    public function create(Request $request): View|JsonResponse
    {
        $nextSortOrder = $this->ticketCategoryService->getNextSortOrder();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'next_sort_order' => $nextSortOrder,
            ]);
        }

        return view('settings.ticket-categories.create', compact('nextSortOrder'));
    }

    /**
     * Store a newly created ticket category.
     */
    public function store(TicketCategoryRequest $request): JsonResponse
    {
        $ticketCategory = $this->ticketCategoryService->create($request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Ticket category created successfully.',
            'data' => $ticketCategory,
        ]);
    }

    /**
     * Show the form for editing the specified ticket category.
     */
    public function edit(Request $request, TicketCategory $ticketCategory): View|JsonResponse
    {
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'data' => $ticketCategory,
            ]);
        }

        return view('settings.ticket-categories.edit', compact('ticketCategory'));
    }

    /**
     * Update the specified ticket category.
     */
    public function update(TicketCategoryRequest $request, TicketCategory $ticketCategory): JsonResponse
    {
        $data = $request->validated();

        if (
            array_key_exists('is_active', $data)
            && (bool) $data['is_active'] !== (bool) $ticketCategory->is_active
            && ! $request->user()?->can('ticket_settings.status_change')
        ) {
            abort(403, 'You do not have permission to change the active status.');
        }

        $updated = $this->ticketCategoryService->update($ticketCategory, $data);

        return response()->json([
            'status' => true,
            'message' => 'Ticket category updated successfully.',
            'data' => $updated,
        ]);
    }

    /**
     * Soft-delete the specified ticket category.
     */
    public function destroy(Request $request, TicketCategory $ticketCategory): JsonResponse|RedirectResponse
    {
        try {
            $this->ticketCategoryService->delete($ticketCategory);
        } catch (ValidationException $e) {
            if ($request->wantsJson() || $request->ajax()) {
                throw $e;
            }

            $message = collect($e->errors())->flatten()->first() ?? 'Ticket category cannot be deleted.';

            return redirect()
                ->route('settings.ticket-categories.index')
                ->with('error', $message);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'message' => 'Ticket category deleted successfully.',
            ]);
        }

        return redirect()
            ->route('settings.ticket-categories.index')
            ->with('success', 'Ticket category deleted successfully.');
    }

    /**
     * Toggle active/inactive status of a ticket category.
     */
    public function toggleStatus(Request $request): JsonResponse
    {
        $request->validate([
            'id' => ['required', 'integer', 'exists:ticket_categories,id'],
        ]);

        $ticketCategory = $this->ticketCategoryService->toggleStatus((int) $request->input('id'));

        return response()->json([
            'success' => true,
            'is_active' => $ticketCategory->is_active,
            'message' => 'Status updated successfully',
        ], Response::HTTP_OK);
    }
}
