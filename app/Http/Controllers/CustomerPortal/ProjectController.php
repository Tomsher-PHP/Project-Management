<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerPortal\ProjectFilterRequest;
use App\Models\Customer;
use App\Services\CustomerPortal\ProjectService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectService $projectService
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
}
