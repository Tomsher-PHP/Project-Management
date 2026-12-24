<?php

namespace App\Http\Controllers;

use App\Exports\MilestoneReportExport;
use App\Exports\ProjectReportExport;
use App\Exports\SprintReportExport;
use App\Exports\TaskReportExport;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStatus;
use App\Models\ServiceType;
use App\Models\Task;
use App\Services\Reports\BreakWorkReportService;
use App\Services\Reports\DailyTimeReportService;
use App\Services\Reports\MilestoneReportService;
use App\Services\Reports\ProductivityReportService;
use App\Services\Reports\ProjectReportService;
use App\Services\Reports\SprintReportService;
use App\Services\Reports\TaskReportService;
use App\Services\Reports\TimeTrackingReportService;
use App\Services\TaskFilterService;
use App\Services\TaskQueryService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    protected string $pageTitle;
    protected string $subTitle;

    protected ProjectReportService $projectReportService;
    protected TaskReportService $taskReportService;
    protected TimeTrackingReportService $timeTrackingReportService;
    protected MilestoneReportService $milestoneReportService;
    protected SprintReportService $sprintReportService;

    public function __construct(
        ProjectReportService $projectReportService,
        TaskReportService $taskReportService,
        TimeTrackingReportService $timeTrackingReportService,
        MilestoneReportService $milestoneReportService,
        SprintReportService $sprintReportService,
    ) {
        $this->projectReportService = $projectReportService;
        $this->taskReportService = $taskReportService;
        $this->timeTrackingReportService = $timeTrackingReportService;
        $this->milestoneReportService = $milestoneReportService;
        $this->sprintReportService = $sprintReportService;
    }

    /** ============ Project::Project ============ */

    public function getProjectsByFlow(Request $request)
    {

        $flows = $request->project_flow;

        $projects = Project::query()
            ->accessibleBy(auth()->user());

        if (!empty($flows)) {
            $projects->whereIn('project_flow', $flows);
        }

        return response()->json([
            'projects' => $projects
                ->select('id', 'name')
                ->orderBy('name')
                ->get()
        ]);
    }

    // PROJECT REPORT
    public function project(Request $request)
    {
        $this->pageTitle = 'Project Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $selectedFlows = (array) $request->input('project_flow', []);

        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));
        $perPage = in_array($perPage, [5, 10, 15, 20, 30, 50, 100, 250, 500], true)
            ? $perPage
            : (int) config('constants.per_page_count');

        $projects = $this->projectReportService->getProjects($request, $perPage);

        $customers = Customer::active()->get();
        $statuses = ProjectStatus::active()->orderBy('sort_order', 'asc')->get();
        $priorities = config('project_constants.project_priorities');
        $types = config('project_constants.project_flows');
        $serviceTypes = ServiceType::active()->orderBy('sort_order', 'asc')->get();
        $projectCategories = ProjectCategory::orderBy('name', 'asc')->get();

        $selectedProjects = $this->projectReportService->getSelectedFilterProjects($request);

        $columns = $this->projectReportService->getColumnLabels();
        $columns['actions'] = 'Actions';
        $canViewCustomerColumns = $this->projectReportService->canViewCustomerColumns();

        $projectStats = $this->projectReportService->getStats($request);

        return view('reports.project', compact(
            'projects',
            'perPage',
            'customers',
            'statuses',
            'priorities',
            'types',
            'serviceTypes',
            'projectCategories',
            'selectedProjects',
            'columns',
            'canViewCustomerColumns',
            'projectStats'
        ));
    }

    public function projectFilterProjects(Request $request)
    {
        $projects = $this->projectReportService->getFilterProjects($request);

        return response()->json($projects->map(fn($project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
        ])->values());
    }

    // PROJECT REPORT EXPORT
    public function projectExport(Request $request)
    {
        $projects = $this->projectReportService->exportProjects($request);
        $columns = $this->projectReportService->resolveExportColumns($request);
        $generatedAt = now((string) config('constants.timezone', config('app.timezone')));

        return Excel::download(
            new ProjectReportExport(
                $projects,
                $columns,
                $request->all(),
                $generatedAt
            ),
            'project-report_' . $generatedAt . '.xlsx'
        );
    }

    /** ============ Project::Milestone ============ */

    // MILESTONE REPORT
    public function milestone(Request $request)
    {
        $this->pageTitle = 'Milestone Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));

        $milestones = $this->milestoneReportService->getMilestones($request, $perPage);
        $selectedProjects = $this->milestoneReportService->getSelectedProjects($request);
        $owners = $this->milestoneReportService->getOwners($request);
        $statuses = $this->milestoneReportService->getStatuses();
        $columns = $this->milestoneReportService->getColumnLabels();
        $milestoneStats = $this->milestoneReportService->getStats($request);

        return view('reports.milestone', compact(
            'milestones',
            'perPage',
            'selectedProjects',
            'owners',
            'statuses',
            'columns',
            'milestoneStats'
        ));
    }

    public function milestoneFilterProjects(Request $request)
    {
        $projects = $this->milestoneReportService->getProjects($request);

        return response()->json($projects->map(fn($project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
        ])->values());
    }

    // MILESTONE REPORT EXPORT
    public function milestoneExport(Request $request)
    {
        $this->milestoneReportService->normalizeRequestFilters($request);
        $milestones = $this->milestoneReportService->exportMilestones($request);
        $columns = $this->milestoneReportService->resolveExportColumns($request);
        $generatedAt = now((string) config('constants.timezone', config('app.timezone')));

        return Excel::download(
            new MilestoneReportExport(
                $milestones,
                $columns,
                $request->all(),
                $generatedAt
            ),
            'milestone-report_' . $generatedAt . '.xlsx'
        );
    }

    /** ============ Project::SPRINT ============ */

    // SPRINT REPORT
    public function sprint(Request $request)
    {
        $this->pageTitle = 'Sprint Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));

        $sprints = $this->sprintReportService->getSprints($request, $perPage);
        $selectedProjects = $this->sprintReportService->getSelectedProjects($request);
        $milestones = $this->sprintReportService->getMilestones($request);
        $statuses = $this->sprintReportService->getStatuses();
        $columns = $this->sprintReportService->getColumnLabels();
        $sprintStats = $this->sprintReportService->getStats($request);

        return view('reports.sprint', compact(
            'sprints',
            'perPage',
            'selectedProjects',
            'milestones',
            'statuses',
            'columns',
            'sprintStats'
        ));
    }

    public function sprintFilterProjects(Request $request)
    {
        $projects = $this->sprintReportService->getProjects($request);

        return response()->json($projects->map(fn($project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
        ])->values());
    }

    // SPRINT REPORT EXPORT
    public function sprintExport(Request $request)
    {
        $this->sprintReportService->normalizeRequestFilters($request);
        $sprints = $this->sprintReportService->exportSprints($request);
        $columns = $this->sprintReportService->resolveExportColumns($request);
        $generatedAt = now((string) config('constants.timezone', config('app.timezone')));

        return Excel::download(
            new SprintReportExport(
                $sprints,
                $columns,
                $request->all(),
                $generatedAt
            ),
            'sprint-report_' . $generatedAt . '.xlsx'
        );
    }

    /** ============ Project::Task ============ */

    // TASK REPORT
    public function taskReport(Request $request)
    {
        $this->pageTitle = 'Task Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));
        $this->taskReportService->normalizeRequestFilters($request);

        $tasks = $this->taskReportService->getTasks($request, $perPage);
        $selectedProjects = $this->taskReportService->getSelectedProjects($request);
        $projectMilestones = $this->taskReportService->getMilestones($request);
        $projectSprints = $this->taskReportService->getSprints($request);
        $assignees = $this->taskReportService->getAssignees($request);
        $teams = $this->taskReportService->getFilterTeams($request);
        $statuses = $this->taskReportService->getStatuses();
        $priorities = $this->taskReportService->getPriorityOptions();
        $taskTypeOptions = $this->taskReportService->getTaskTypes();
        $taskModeOptions = $this->taskReportService->getTaskModes();
        $columns = $this->taskReportService->getColumnLabels();
        $taskStats = $this->taskReportService->getStats($request);
        $hasMeaningfulFilters = $this->taskReportService->hasMeaningfulFilters($request);
        $excelExportLimit = $this->taskReportService->getExcelExportLimit();

        return view('reports.task', [
            'tasks' => $tasks,
            'perPage' => $perPage,
            'columns' => $columns,
            'taskStats' => $taskStats,
            'hasMeaningfulFilters' => $hasMeaningfulFilters,
            'excelExportLimit' => $excelExportLimit,
            'selectedProjects' => $selectedProjects,
            'projectMilestones' => $projectMilestones,
            'projectSprints' => $projectSprints,
            'assignees' => $assignees,
            'teams' => $teams,
            'statuses' => $statuses,
            'priorities' => $priorities,
            'taskTypeOptions' => $taskTypeOptions,
            'taskModeOptions' => $taskModeOptions,
        ]);
    }

    // TASK REPORT EXPORT
    public function taskReportExport(Request $request)
    {
        $redirectParams = collect($request->query())
            ->except(['visible_columns'])
            ->all();

        $this->taskReportService->normalizeRequestFilters($request);

        if (! $this->taskReportService->hasMeaningfulFilters($request)) {
            return redirect()
                ->route('reports.tasks', $redirectParams)
                ->with('warning', 'Please apply at least one filter before exporting the Task Report.');
        }

        $matchingCount = $this->taskReportService->countExportTasks($request);

        if ($matchingCount === 0) {
            return redirect()
                ->route('reports.tasks', $redirectParams)
                ->with('warning', 'No matching tasks are available to export.');
        }

        $excelLimit = $this->taskReportService->getExcelExportLimit();

        if ($matchingCount > $excelLimit) {
            return redirect()
                ->route('reports.tasks', $redirectParams)
                ->with('warning', sprintf(
                    'Excel export is limited to %s records, but your current filters match %s records. Please narrow your filters.',
                    number_format($excelLimit),
                    number_format($matchingCount)
                ));
        }

        $columns = $this->taskReportService->resolveExportColumns($request);
        $generatedAt = now((string) config('constants.timezone', config('app.timezone')));
        $tasks = $this->taskReportService->exportTasks($request, $columns);

        return Excel::download(
            new TaskReportExport(
                $tasks,
                $columns,
                $request->all(),
                $generatedAt
            ),
            'task-report_' . $generatedAt . '.xlsx'
        );
    }

    public function task(Request $request)
    {
        return $this->taskReport($request);
    }

    public function taskExport(Request $request)
    {
        return $this->taskReportExport($request);
    }

    public function taskFilterProjects(Request $request)
    {
        $this->taskReportService->normalizeRequestFilters($request);

        $projects = $this->taskReportService->getProjects($request);

        return response()->json($projects->map(fn($project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
        ])->values());
    }

    public function filterProjects(Request $request)
    {
        $reportType = (string) $request->input('report', 'tasks');
        $search = (string) $request->input('q', '');

        if ($reportType === 'tasks') {
            $baseQuery = app(TaskQueryService::class)->baseQuery($request->user());
            $projects = app(TaskFilterService::class)->searchProjects($baseQuery, $search);
        } elseif ($reportType === 'time_tracking') {
            $this->applyDefaultThisMonthDateFilter($request, 'start_date', 'end_date');
            $projects = app(TimeTrackingReportService::class)->getFilterProjects($request);
        } elseif ($reportType === 'task') {
            $this->taskReportService->normalizeRequestFilters($request);
            $projects = $this->taskReportService->getProjects($request);
        } elseif ($reportType === 'project') {
            $projects = $this->projectReportService->getFilterProjects($request);
        } elseif ($reportType === 'milestone') {
            $projects = $this->milestoneReportService->getProjects($request);
        } elseif ($reportType === 'sprint') {
            $projects = $this->sprintReportService->getProjects($request);
        } elseif ($reportType === 'productivity') {
            $this->applyDefaultThisMonthDateFilter($request, 'from_date', 'to_date');
            $projects = app(ProductivityReportService::class)->getFilterProjects($request);
        } else {
            $projects = collect();
        }

        return response()->json($projects->map(fn($project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
        ])->values());
    }

    public function filterMilestones(Request $request)
    {
        $reportType = (string) $request->input('report', 'time_tracking');

        if ($reportType === 'tasks') {
            $baseQuery = app(TaskQueryService::class)->baseQuery($request->user());
            $milestones = app(TaskFilterService::class)->getMilestonesForProjects($baseQuery, $request);
        } elseif ($reportType === 'task') {
            $this->taskReportService->normalizeRequestFilters($request);
            $milestones = $this->taskReportService->getMilestones($request);
        } elseif ($reportType === 'sprint') {
            $milestones = $this->sprintReportService->getMilestones($request);
        } else {
            $this->applyDefaultThisMonthDateFilter($request, 'start_date', 'end_date');
            $milestones = app(TimeTrackingReportService::class)->getFilterMilestones($request);
        }

        return response()->json([
            'milestones' => $milestones->values(),
        ]);
    }

    public function filterSprints(Request $request)
    {
        $reportType = (string) $request->input('report', 'time_tracking');

        if ($reportType === 'tasks') {
            $baseQuery = app(TaskQueryService::class)->baseQuery($request->user());
            $sprints = app(TaskFilterService::class)->getSprintsForMilestones($baseQuery, $request);
        } elseif ($reportType === 'task') {
            $this->taskReportService->normalizeRequestFilters($request);
            $sprints = $this->taskReportService->getSprints($request);
        } else {
            $this->applyDefaultThisMonthDateFilter($request, 'start_date', 'end_date');
            $sprints = app(TimeTrackingReportService::class)->getFilterSprints($request);
        }

        return response()->json([
            'sprints' => $sprints->values(),
        ]);
    }

    /** ============ Performance::Time Tracking ============ */

    // TIME TRACKING REPORT
    public function timeTracking(Request $request)
    {
        $this->pageTitle = 'Time Tracking Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $this->applyDefaultThisMonthDateFilter($request, 'start_date', 'end_date');

        $perPage = $request->input('per_page', config('constants.per_page_count'));

        $reportService = app(TimeTrackingReportService::class);

        $reports = $reportService->getReports($request, $perPage);
        $displayRows = $reportService->buildDisplayRows($reports, $request);

        $selectedProjects = $reportService->getSelectedFilterProjects($request);
        $projectMilestones = $reportService->getFilterMilestones($request);
        $projectSprints = $reportService->getFilterSprints($request);
        $users = $reportService->getFilterUsers($request);
        $teams = $reportService->getFilterTeams($request);

        $totalSeconds = $reportService->getTotalSeconds($request);

        $columns = $reportService->getColumnLabels();
        $canExport = $reportService->canExport($request);

        $requestStatuses = [
            Task::REQUEST_PENDING => 'Pending',
            Task::REQUEST_APPROVED => 'Approved',
            Task::REQUEST_REJECTED => 'Rejected',
        ];

        $dailyStats = [
            'total_hours' =>  formatSecondsToHMS($totalSeconds),

            'approved_entries' => $reports->getCollection()
                ->where('is_approved', true)
                ->count(),

            'pending_entries' => $reports->getCollection()
                ->where('is_approved', false)
                ->count(),

            'active_users' => $reports->getCollection()
                ->pluck('user_id')
                ->unique()
                ->count(),

            'project_count' => $reports->getCollection()
                ->pluck('task.project_id')
                ->filter()
                ->unique()
                ->count(),

            'task_count' => $reports->getCollection()
                ->pluck('task_id')
                ->filter()
                ->unique()
                ->count(),
        ];

        return view('reports.time-tracking', compact(
            'reports',
            'selectedProjects',
            'projectMilestones',
            'projectSprints',
            'users',
            'teams',
            'perPage',
            'displayRows',
            'totalSeconds',
            'columns',
            'canExport',
            'dailyStats',
            'requestStatuses'
        ));
    }

    // TIME TRACKING REPORT EXPORT
    public function timeTrackingExport(Request $request)
    {
        return app(TimeTrackingReportService::class)->export($request);
    }

    public function timeTrackingFilterProjects(Request $request)
    {
        $this->applyDefaultThisMonthDateFilter($request, 'start_date', 'end_date');

        $projects = app(TimeTrackingReportService::class)->getFilterProjects($request);

        return response()->json($projects->map(fn($project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
        ])->values());
    }

    /** ============ Performance::Break Work ============ */

    // BREAK-TO-WORK REPORT
    public function breakWork(Request $request)
    {
        $this->pageTitle = 'Break-to-Work Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $this->applyDefaultThisMonthDateFilter($request, 'start_date', 'end_date');

        $reportService = app(BreakWorkReportService::class);

        $perPage = $reportService->resolvePerPage($request);
        $reports = $reportService->getReports($request, $perPage);
        $dailyStats = $reportService->getSummaryStats($request);
        $columns = $reportService->getColumnLabels();
        $users = $reportService->getFilterUsers($request);
        $teams = $reportService->getFilterTeams($request);
        $teamUserDependencies = $reportService->getTeamUserDependencies($request);
        $canExport = $reportService->canExport($request);

        return view('reports.break-work', compact(
            'reports',
            'perPage',
            'dailyStats',
            'columns',
            'users',
            'teams',
            'teamUserDependencies',
            'canExport'
        ));
    }

    // BREAK-TO-WORK REPORT EXPORT
    public function breakWorkExport(Request $request)
    {
        return app(BreakWorkReportService::class)->export($request);
    }

    /** ============ Performance::Daily Time ============ */

    // Daily Time report
    public function dailyTime(Request $request)
    {
        $this->pageTitle = 'Daily Time Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $this->applyDefaultThisMonthDateFilter($request, 'from_date', 'to_date');

        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));
        $reportService = app(DailyTimeReportService::class);
        $reportService->normalizeRequestFilters($request);
        $reportData = $reportService->getReportData($request, $perPage);

        return view('reports.daily-time', array_merge($reportData, [
            'perPage' => $perPage,
        ]));
    }

    // Daily Time report export
    public function dailyTimeExport(Request $request)
    {
        $reportService = app(DailyTimeReportService::class);
        return $reportService->export($request);
    }

    /** ============ Performance::Productivity ============ */

    // Productivity report
    public function productivity(Request $request)
    {
        $this->pageTitle = 'Productivity Report';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);

        $this->applyDefaultThisMonthDateFilter($request, 'from_date', 'to_date');

        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));
        $reportService = app(ProductivityReportService::class);
        $reportService->normalizeRequestFilters($request);
        $reportData = $reportService->getReportData($request, $perPage);

        return view('reports.productivity', array_merge($reportData, [
            'perPage' => $perPage,
        ]));
    }

    // Productivity report export
    public function productivityExport(Request $request)
    {
        $reportService = app(ProductivityReportService::class);
        return $reportService->export($request);
    }

    public function productivityFilterProjects(Request $request)
    {
        $this->applyDefaultThisMonthDateFilter($request, 'from_date', 'to_date');

        $projects = app(ProductivityReportService::class)->getFilterProjects($request);

        return response()->json($projects->map(fn($project) => [
            'id' => $project->id,
            'value' => (string) $project->id,
            'name' => $project->name,
            'text' => $project->name,
        ])->values());
    }

    /**
     * Default the date range filter to the current month on initial page load
     * without overriding explicit empty or custom filter submissions.
     */
    protected function applyDefaultThisMonthDateFilter(Request $request, string $startKey = 'start_date', string $endKey = 'end_date'): void
    {
        if ($request->hasAny([$startKey, $endKey])) {
            return;
        }

        $timezone = (string) config('constants.timezone', config('app.timezone', 'UTC'));
        $now = now($timezone);

        $request->merge([
            $startKey => $now->copy()->startOfMonth()->toDateString(),
            $endKey => $now->copy()->endOfMonth()->toDateString(),
        ]);
    }
}
