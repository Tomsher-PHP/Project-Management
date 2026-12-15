<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerPortal\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService,
    ) {}

    public function index(): View
    {
        $customer = $this->authenticatedCustomer();
        $filterOptions = $this->dashboardService->getBarChartFilterOptions($customer);
        $urgentTickets = $this->dashboardService->getUrgentTicketNotifications($customer);

        return view('customer-portal.dashboard.index', [
            'customer' => $customer,
            'projectStatuses' => $filterOptions['projectStatuses'],
            'projectCategories' => $filterOptions['projectCategories'],
            'urgentTickets' => $urgentTickets,
        ]);
    }

    public function summary(): JsonResponse
    {
        $customer = $this->authenticatedCustomer();

        return response()->json([
            'success' => true,
            'data' => $this->dashboardService->getSummaryCounts($customer),
        ]);
    }

    public function projectsCount(Request $request): JsonResponse
    {
        $customer = $this->authenticatedCustomer();

        $projectFlow = $request->input('project_flow');
        $projectFlow = is_string($projectFlow) ? trim($projectFlow) : null;

        $categoryIds = $this->parseIntArrayInput($request->input('project_category_ids') ?? $request->input('project_category_id'));
        $statusIds = $this->parseIntArrayInput($request->input('status_id') ?? $request->input('status_ids'));

        $month = $request->input('month');
        $month = ($month !== null && is_numeric($month)) ? (int) $month : null;

        $chartData = $this->dashboardService->getProjectsCountChartData(
            $customer,
            $statusIds,
            $month,
            $projectFlow,
            $categoryIds
        );

        return response()->json([
            'success' => true,
            'data' => $chartData,
        ]);
    }

    public function projectsByStatus(): JsonResponse
    {
        $customer = $this->authenticatedCustomer();

        return response()->json([
            'success' => true,
            'data' => $this->dashboardService->getProjectsByStatus($customer),
        ]);
    }

    public function projectsByServiceType(): JsonResponse
    {
        $customer = $this->authenticatedCustomer();
        $data = $this->dashboardService->getProjectsByServiceType($customer);

        $data['html'] = view('customer-portal.dashboard.partials.render.service-types', [
            'items' => $data['items'] ?? [],
            'totalProjects' => $data['total_projects'] ?? 0,
        ])->render();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function parseIntArrayInput(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $raw)));
    }

    private function authenticatedCustomer(): Customer
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');

        /** @var Customer $customer */
        $customer = Auth::guard($guard)->user();

        return $customer;
    }
}
