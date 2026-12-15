<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketFilterRequest;
use App\Http\Requests\TicketStoreRequest;
use App\Models\Project;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ProjectTicketController extends Controller
{
    public function __construct(
        protected TicketService $ticketService
    ) {}

    /**
     * Render the Tickets tab view for the Project Details page.
     */
    public function renderTicketsTab(Project $project, ?Request $request = null): string
    {
        $user = $request?->user() ?? auth()->user();
        abort_unless($user && ($user->is_super_admin || $user->can('ticket.view')), Response::HTTP_FORBIDDEN);
        Gate::authorize('view', $project);

        $filters = app(TicketFilterRequest::class)->filterParams();
        $tickets = $this->ticketService
            ->list($user, $filters, $filters['per_page'], $project)
            ->withPath(route('projects.tickets.index', $project))
            ->withQueryString();

        $summary = $this->ticketService->getSummaryCounts($user, $project);
        $filterOptions = $this->ticketService->getFilterOptions($user, null, $project);
        $canCreateTicket = $this->ticketService->canCreateTicketForProject($user, $project);

        return view('projects.partials.tabs.tickets', [
            'project' => $project,
            'tickets' => $tickets,
            'summary' => $summary,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'perPage' => $filters['per_page'],
            'canCreateTicket' => $canCreateTicket,
        ])->render();
    }

    /**
     * Return project-scoped ticket summary and listing HTML via AJAX.
     */
    public function index(TicketFilterRequest $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->is_super_admin || $user->can('ticket.view')), Response::HTTP_FORBIDDEN);
        Gate::authorize('view', $project);

        $filters = $request->filterParams();
        $tickets = $this->ticketService
            ->list($user, $filters, $filters['per_page'], $project)
            ->withPath(route('projects.tickets.index', $project))
            ->withQueryString();

        $summary = $this->ticketService->getSummaryCounts($user, $project);

        return response()->json([
            'status' => true,
            'success' => true,
            'data' => [
                'summary' => $summary,
                'filters' => $filters,
                'summary_html' => view('projects.partials.tickets.summary-cards', [
                    'summary' => $summary,
                    'filters' => $filters,
                ])->render(),
                'list_html' => view('projects.partials.tickets.list', [
                    'project' => $project,
                    'tickets' => $tickets,
                    'perPage' => $filters['per_page'],
                    'filters' => $filters,
                ])->render(),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Store a ticket created from the Project Details Tickets tab with fixed project enforcement.
     */
    public function store(TicketStoreRequest $request, Project $project): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->is_super_admin || $user->can('ticket.create')), Response::HTTP_FORBIDDEN);
        Gate::authorize('view', $project);

        if ($request->filled('project_id') && (int) $request->input('project_id') !== (int) $project->id) {
            throw ValidationException::withMessages([
                'project_id' => ['Tickets created from this project tab must belong to the selected project.'],
            ]);
        }

        $validated = $request->validated();
        $validated['project_id'] = (int) $project->id;

        $ticket = $this->ticketService->create(
            $user,
            $validated,
            $request->file('attachments', [])
        );

        return response()->json([
            'status' => true,
            'message' => 'Ticket created successfully.',
            'data' => $ticket,
        ], Response::HTTP_CREATED);
    }
}
