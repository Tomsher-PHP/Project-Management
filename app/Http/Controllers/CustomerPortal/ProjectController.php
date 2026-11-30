<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerPortal\ProjectFilterRequest;
use App\Models\Customer;
use App\Services\CustomerPortal\ProjectService;
use App\Services\CustomerPortal\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectService $projectService,
        private readonly TicketService $ticketService
    ) {}

    public function index(ProjectFilterRequest $request): View
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');
        /** @var Customer $customer */
        $customer = Auth::guard($guard)->user();

        $filters = $request->filterParams();

        return view('customer-portal.projects.index', [
            'projects' => $this->projectService->getProjects($customer, $filters),
            'summary' => $this->projectService->getProjectSummary($customer),
            'filterOptions' => $this->projectService->getFilterOptions($customer),
            'hasAnyProjects' => $this->projectService->hasAnyProjects($customer),
            'filters' => $filters,
            'perPageOptions' => ProjectService::ALLOWED_PER_PAGE,
        ]);
    }

    public function show(Request $request, int $project): View
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');
        /** @var Customer $customer */
        $customer = Auth::guard($guard)->user();

        $projectDetails = $this->projectService->getProjectDetails($customer, $project);
        $backQueryParams = $this->projectService->extractSafeListQueryParams($request->query());

        return view('customer-portal.projects.show', [
            'project' => $projectDetails,
            'backUrl' => route('customer.projects.index', $backQueryParams),
        ]);
    }

    public function tab(Request $request, int $project, string $tab): JsonResponse
    {
        $allowedTabs = ['overview', 'timelines', 'history', 'tickets'];
        abort_unless(in_array($tab, $allowedTabs, true), Response::HTTP_NOT_FOUND);

        $guard = (string) config('customer_portal.authentication.guard', 'customer');
        /** @var Customer $customer */
        $customer = Auth::guard($guard)->user();

        $projectDetails = $this->projectService->getProjectDetails($customer, $project);

        $html = match ($tab) {
            'overview' => view('customer-portal.projects.partials.tabs.overview', [
                'project' => $projectDetails,
            ])->render(),
            'timelines' => view('customer-portal.projects.partials.tabs.timelines', [
                'project' => $projectDetails,
                'projectTimelines' => $this->projectService->getCustomerTimelines($customer, $project),
            ])->render(),
            'history' => view('customer-portal.projects.partials.tabs.history', [
                'project' => $projectDetails,
                ...$this->projectService->getCustomerHistory($customer, $project),
            ])->render(),
            'tickets' => view('customer-portal.projects.partials.tabs.tickets', [
                'project' => $projectDetails,
                'tickets' => $this->ticketService->getProjectTickets($customer, $project, [
                    'page' => $request->integer('page', 1),
                    'per_page' => $request->integer('per_page', TicketService::DEFAULT_PER_PAGE),
                ]),
                'canCreateTicket' => $this->ticketService->isProjectEligibleForTickets($customer, $project),
            ])->render(),
        };

        return response()->json([
            'status' => true,
            'tab' => $tab,
            'html' => $html,
        ], Response::HTTP_OK);
    }
}
