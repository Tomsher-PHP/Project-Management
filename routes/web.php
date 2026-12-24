<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgileMilestoneController;
use App\Http\Controllers\AgileSprintController;
use App\Http\Controllers\AppraisalCategoryController;
use App\Http\Controllers\AppraisalController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BreakRequestController;
use App\Http\Controllers\BroadcastCategoryController;
use App\Http\Controllers\BroadcastController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\CommonController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerImportController;
use App\Http\Controllers\CustomerRestoreController;
use App\Http\Controllers\DailyWorkReportPreviewController;
use App\Http\Controllers\DailyWorkReportSettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataSyncSettingsController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DesignationController;
use App\Http\Controllers\FeatureSettingsAuthController;
use App\Http\Controllers\FeatureUpdateController;
use App\Http\Controllers\FeatureUpdateUserStatusController;
use App\Http\Controllers\HandoffController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\HostingProviderController;
use App\Http\Controllers\HostingServiceController;
use App\Http\Controllers\IndustryController;
use App\Http\Controllers\KPIController;
use App\Http\Controllers\LeaveCancellationRequestController;
use App\Http\Controllers\LeaveChangeRequestController;
use App\Http\Controllers\LeaveNotificationSettingController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MeetingSettingsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProjectAnalyticsController;
use App\Http\Controllers\ProjectCategoryController;
use App\Http\Controllers\ProjectChecklistController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectHostingController;
use App\Http\Controllers\ProjectImportController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectMilestoneController;
use App\Http\Controllers\ProjectNotificationSettingController;
use App\Http\Controllers\ProjectPaymentController;
use App\Http\Controllers\ProjectReportSettingsController;
use App\Http\Controllers\ProjectRestoreController;
use App\Http\Controllers\ProjectSmoAdditionalRequirementController;
use App\Http\Controllers\ProjectSmoCalendarAllocationController;
use App\Http\Controllers\ProjectSmoCalendarController;
use App\Http\Controllers\ProjectSmoContentConfigurationController;
use App\Http\Controllers\ProjectSmoHistoryController;
use App\Http\Controllers\ProjectSmoPostsController;
use App\Http\Controllers\ProjectSmoSettingController;
use App\Http\Controllers\ProjectSmoWorkflowController;
use App\Http\Controllers\ProjectSprintController;
use App\Http\Controllers\ProjectStageController;
use App\Http\Controllers\ProjectStatusController;
use App\Http\Controllers\ProjectTaskController;
use App\Http\Controllers\ProjectTicketController;
use App\Http\Controllers\ProjectTimelineController;
use App\Http\Controllers\ProjectTrackingController;
use App\Http\Controllers\QuickNoteController;
use App\Http\Controllers\LeaveReportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\ScheduleShiftController;
use App\Http\Controllers\ScheduleTaskController;
use App\Http\Controllers\ServerHostingNotificationSettingController;
use App\Http\Controllers\ServiceTypeController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SmoSettingsController;
use App\Http\Controllers\SprintGroupController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskRequestController;
use App\Http\Controllers\TaskSettingsController;
use App\Http\Controllers\TaskTimeExtendController;
use App\Http\Controllers\TaskTimeLogChangeRequestController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TechnologyController;
use App\Http\Controllers\TicketCategoryController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketStatusController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserHierarchyController;
use App\Http\Controllers\UserLeaveBalanceImportController;
use App\Http\Controllers\UserLoginActivityController;
use App\Http\Controllers\UserRestoreController;
use App\Http\Controllers\UserWorkspaceController;
use App\Http\Middleware\FeatureSettingsAuth;
use App\Http\Middleware\SharePendingFeatureUpdates;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;


Route::get('/', function () {
    // goto dashboard if authenticated, else show welcome page
    if (auth()->check()) {
        $user = Auth::user();

        if ($user && ($user->is_super_admin || $user->can('dashboard.view'))) {
            return redirect()->route('dashboard');
        }

        return redirect()->route('user.workspace');
    }
    return redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');

// Reset password Routes
Route::post('/forgot-password', [AuthController::class, 'sendOtp'])->name('forgot.password');
Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->name('verify.otp');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('reset.password');

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware([
    'auth',
    SharePendingFeatureUpdates::class,
])->group(function () {

    // Dashboard Routes
    Route::get('/dashboard', [DashboardController::class, 'dashboard'])->middleware('permission.type:dashboard.view')->name('dashboard');
    Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->middleware('permission.type:dashboard.view')->name('dashboard.summary');
    Route::get('/dashboard/worked-time', [DashboardController::class, 'workedTime'])->middleware('permission.type:dashboard.view')->name('dashboard.worked-time');
    Route::get('/dashboard/running-tasks', [DashboardController::class, 'runningTasks'])->middleware('permission.type:dashboard.view')->name('dashboard.running-tasks');
    Route::get('/dashboard/tile-details', [DashboardController::class, 'tileDetails'])->middleware('permission.type:dashboard.view')->name('dashboard.tile-details');
    Route::get('/dashboard/projects-count', [DashboardController::class, 'projectsCount'])->middleware('permission.type:dashboard.view')->name('dashboard.projects-count');

    // User workspace route
    Route::get('/user-workspace', [UserWorkspaceController::class, 'index'])->name('user.workspace');
    Route::get('/workspace/daily-timeline/refresh', [UserWorkspaceController::class, 'refreshDailyTimeline'])->name('workspace.daily-timeline.refresh');

    Route::prefix('project-analytics')->group(function () {
        Route::get('/', [ProjectAnalyticsController::class, 'index'])->name('project.analytics');
        Route::get('/summary', [ProjectAnalyticsController::class, 'summary'])->name('project.analytics.summary');
        Route::get('/tile-details', [ProjectAnalyticsController::class, 'tileDetails'])->name('project.analytics.tile-details');
        Route::get('/search-projects', [ProjectAnalyticsController::class, 'searchProjects'])->name('project.analytics.search-projects');
        Route::get('/projects-by-service-type', [ProjectAnalyticsController::class, 'projectsByServiceType'])->name('project.analytics.projects-by-service-type');
        Route::get('/projects-by-flow', [ProjectAnalyticsController::class, 'projectsByFlow'])->name('project.analytics.projects-by-flow');
        Route::get('/projects-by-status', [ProjectAnalyticsController::class, 'projectsByStatus'])->name('project.analytics.projects-by-status');
        Route::get('/projects-by-stage', [ProjectAnalyticsController::class, 'projectsByStage'])->name('project.analytics.projects-by-stage');
        Route::get('/upcoming-timelines', [ProjectAnalyticsController::class, 'upcomingTimelines'])->name('project.analytics.upcoming-timelines');
        Route::get('/project-details', [ProjectAnalyticsController::class, 'projectDetails'])->name('project.analytics.project-details');
        Route::get('/project-overview', [ProjectAnalyticsController::class, 'projectOverview'])->name('project.analytics.project-overview');
        Route::get('/chart/task-status', [ProjectAnalyticsController::class, 'taskStatusChart'])->name('project.analytics.chart.task-status');
        Route::get('/chart/task-priority', [ProjectAnalyticsController::class, 'taskPriorityChart'])->name('project.analytics.chart.task-priority');
        Route::get('/parent-projects', [ProjectAnalyticsController::class, 'parentProjectsOverview'])->name('project.analytics.parent-projects');
        Route::get('/parent-projects/{project}/children', [ProjectAnalyticsController::class, 'childProjectsOverview'])->name('project.analytics.parent-projects.children');
        Route::get('/expiring-hosting', [ProjectAnalyticsController::class, 'expiringHosting'])->name('project.analytics.expiring-hosting');
        Route::get('/expired-hosting', [ProjectAnalyticsController::class, 'expiredHosting'])->name('project.analytics.expired-hosting');
        Route::get('/project-hosting', [ProjectAnalyticsController::class, 'projectHosting'])->name('project.analytics.project-hosting');
    });

    // Role & Permission Routes
    Route::patch('/roles/toggle-status', [RolePermissionController::class, 'toggleStatus'])->name('roles.toggleStatus')->middleware('permission.type:role.edit');
    Route::resource('roles', RolePermissionController::class)->middleware('permission.type:role.view')->only(['index']);
    Route::resource('roles', RolePermissionController::class)->middleware('permission.type:role.create')->only(['create', 'store']);
    Route::resource('roles', RolePermissionController::class)->middleware('permission.type:role.edit')->only(['edit', 'update']);
    Route::post('/get-permissions-by-user-type', [RolePermissionController::class, 'getPermissionsByUserType'])->name('roles.permissions.byUserType');

    // User Management Routes
    Route::post('/users/notification-settings', [UserController::class, 'updateNotificationSettings'])->name('users.notification.settings');
    Route::post('/users/general-settings', [UserController::class, 'updateGeneralSettings'])->name('users.general.settings');
    Route::post('/users/change-password', [UserController::class, 'changePassword'])->name('users.change.password');
    Route::get('/users/{user}/shifts', [UserController::class, 'shifts'])->name('users.shifts');
    Route::post('/users/{user}/initial-shift', [UserController::class, 'storeInitialShift'])->name('users.initial-shift.store');
    Route::get('/users/{user}/shift-calendar', [UserController::class, 'shiftCalendarData'])->name('users.shift-calendar');

    Route::put('/users/{user}/modal-update', [UserController::class, 'updateModal'])->name('users.modal.update');
    Route::patch('/users/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggleStatus')->middleware('permission.type:user.edit');
    Route::get('/users/export', [UserController::class, 'exportExcel'])->name('users.export')->middleware(['permission.type:user.view', 'permission.type:user.export']);
    Route::resource('manage-users', UserController::class)->middleware('permission.type:user.view')->only(['index'])->names(['index' => 'users.index']);
    Route::resource('users', UserController::class)->middleware('permission.type:user.create')->only(['create', 'store']);
    Route::resource('users', UserController::class)->middleware('can:view,user')->only(['show']);
    Route::resource('users', UserController::class)->middleware(['permission.type:user.edit', 'can:update,user'])->only(['edit', 'update']);
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy')->middleware(['permission.type:user.delete', 'can:delete,user']);

    // User restore routes
    Route::get('/restore/users', [UserRestoreController::class, 'restoreIndex'])->middleware('permission.type:user.restore')->name('users.restore.index');
    Route::post('/restore/users/bulk', [UserRestoreController::class, 'bulkRestore'])->middleware('permission.type:user.restore')->name('users.restore.bulk');
    Route::post('/restore/users/{id}', [UserRestoreController::class, 'restore'])->middleware('permission.type:user.restore')->name('users.restore');

    // Settings Routes
    Route::prefix('settings')->as('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');

        // Department Routes
        Route::patch('/departments/toggle-status', [DepartmentController::class, 'toggleStatus'])->middleware('permission.type:department.edit')->name('department.toggleStatus');
        Route::resource('departments', DepartmentController::class)->middleware('permission.type:department.view')->only(['index']);
        Route::resource('departments', DepartmentController::class)->middleware('permission.type:department.create')->only(['store']);
        Route::resource('departments', DepartmentController::class)->middleware('permission.type:department.edit')->only(['update']);
        Route::resource('departments', DepartmentController::class)->middleware('permission.type:department.delete')->only(['destroy']);

        // Designation Routes
        Route::patch('/designations/toggle-status', [DesignationController::class, 'toggleStatus'])->middleware('permission.type:designation.edit')->name('designation.toggleStatus');
        Route::resource('designations', DesignationController::class)->middleware('permission.type:designation.view')->only(['index']);
        Route::resource('designations', DesignationController::class)->middleware('permission.type:designation.create')->only(['store']);
        Route::resource('designations', DesignationController::class)->middleware('permission.type:designation.edit')->only(['update']);
        Route::resource('designations', DesignationController::class)->middleware('permission.type:designation.delete')->only(['destroy']);

        // Shift Routes
        Route::get('/shifts/{shift}/check-assignment', [ShiftController::class, 'checkAssignment'])->name('shifts.checkAssignment');
        Route::patch('/shifts/toggle-status', [ShiftController::class, 'toggleStatus'])->name('shift.toggleStatus')->middleware('permission.type:shift.edit');
        Route::resource('shifts', ShiftController::class)->middleware('permission.type:shift.view')->only(['index']);
        Route::resource('shifts', ShiftController::class)->middleware('permission.type:shift.create')->only(['create', 'store']);
        Route::resource('shifts', ShiftController::class)->middleware('permission.type:shift.edit')->only(['edit', 'update']);
        Route::resource('shifts', ShiftController::class)->middleware('permission.type:shift.delete')->only(['destroy']);

        // Technology Routes
        Route::patch('/technologies/toggle-status', [TechnologyController::class, 'toggleStatus'])->middleware('permission.type:technology.edit')->name('technology.toggleStatus');
        Route::resource('technologies', TechnologyController::class)->middleware('permission.type:technology.view')->only(['index']);
        Route::resource('technologies', TechnologyController::class)->middleware('permission.type:technology.create')->only(['store']);
        Route::resource('technologies', TechnologyController::class)->middleware('permission.type:technology.edit')->only(['update']);
        Route::resource('technologies', TechnologyController::class)->middleware('permission.type:technology.delete')->only(['destroy']);

        // Project Category Routes
        Route::patch('/project-categories/toggle-status', [ProjectCategoryController::class, 'toggleStatus'])->middleware('permission.type:project_settings.edit')->name('project_category.toggleStatus');
        Route::resource('project-categories', ProjectCategoryController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::resource('project-categories', ProjectCategoryController::class)->middleware('permission.type:project_settings.create')->only(['store']);
        Route::resource('project-categories', ProjectCategoryController::class)->middleware('permission.type:project_settings.edit')->only(['update']);
        Route::resource('project-categories', ProjectCategoryController::class)->middleware('permission.type:project_settings.delete')->only(['destroy']);

        // Industry Routes
        Route::patch('/industries/toggle-status', [IndustryController::class, 'toggleStatus'])->middleware('permission.type:industry.edit')->name('industry.toggleStatus');
        Route::resource('industries', IndustryController::class)->middleware('permission.type:industry.view')->only(['index']);
        Route::resource('industries', IndustryController::class)->middleware('permission.type:industry.create')->only(['store']);
        Route::resource('industries', IndustryController::class)->middleware('permission.type:industry.edit')->only(['update']);
        Route::resource('industries', IndustryController::class)->middleware('permission.type:industry.delete')->only(['destroy']);

        // Project Status Routes
        Route::patch('/project-statuses/toggle-status', [ProjectStatusController::class, 'toggleStatus'])->middleware('permission.type:project_settings.edit')->name('project_status.toggleStatus');
        Route::resource('project-statuses', ProjectStatusController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::resource('project-statuses', ProjectStatusController::class)->middleware('permission.type:project_settings.create')->only(['store']);
        Route::resource('project-statuses', ProjectStatusController::class)->middleware('permission.type:project_settings.edit')->only(['update']);
        Route::resource('project-statuses', ProjectStatusController::class)->middleware('permission.type:project_settings.delete')->only(['destroy']);

        // Project Stage Routes
        Route::patch('/project-stages/toggle-status', [ProjectStageController::class, 'toggleStatus'])->middleware('permission.type:project_settings.edit')->name('project_stage.toggleStatus');
        Route::post('/project-stages/templates', [ProjectStageController::class, 'storeTemplate'])->middleware('permission.type:project_settings.create')->name('project_stages.templates.store');
        Route::put('/project-stages/templates/{stageTemplate}', [ProjectStageController::class, 'updateTemplate'])->middleware('permission.type:project_settings.edit')->name('project_stages.templates.update');
        Route::delete('/project-stages/templates/{stageTemplate}', [ProjectStageController::class, 'destroyTemplate'])->middleware('permission.type:project_settings.delete')->name('project_stages.templates.destroy');
        Route::patch('/project-stages/templates/{stageTemplate}/toggle-status', [ProjectStageController::class, 'toggleTemplateStatus'])->middleware('permission.type:project_settings.edit')->name('project_stages.templates.toggleStatus');
        Route::put('/project-stages/templates/{stageTemplate}/items', [ProjectStageController::class, 'syncTemplateItems'])->middleware('permission.type:project_settings.edit')->name('project_stages.templates.syncItems');
        Route::resource('project-stages', ProjectStageController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::resource('project-stages', ProjectStageController::class)->middleware('permission.type:project_settings.create')->only(['store']);
        Route::resource('project-stages', ProjectStageController::class)->middleware('permission.type:project_settings.edit')->only(['update']);
        Route::resource('project-stages', ProjectStageController::class)->middleware('permission.type:project_settings.delete')->only(['destroy']);

        // Agile milestone Routes
        Route::patch('/agile-milestones/toggle-status', [AgileMilestoneController::class, 'toggleStatus'])->middleware('permission.type:project_settings.edit')->name('agile_milestone.toggleStatus');
        Route::resource('agile-milestones', AgileMilestoneController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::resource('agile-milestones', AgileMilestoneController::class)->middleware('permission.type:project_settings.create')->only(['store']);
        Route::resource('agile-milestones', AgileMilestoneController::class)->middleware('permission.type:project_settings.edit')->only(['update']);
        Route::resource('agile-milestones', AgileMilestoneController::class)->middleware('permission.type:project_settings.delete')->only(['destroy']);

        // Agile sprint Routes
        Route::patch('/agile-sprints/toggle-status', [AgileSprintController::class, 'toggleStatus'])->middleware('permission.type:project_settings.edit')->name('agile_sprint.toggleStatus');
        Route::resource('agile-sprints', AgileSprintController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::resource('agile-sprints', AgileSprintController::class)->middleware('permission.type:project_settings.create')->only(['store']);
        Route::resource('agile-sprints', AgileSprintController::class)->middleware('permission.type:project_settings.edit')->only(['update']);
        Route::resource('agile-sprints', AgileSprintController::class)->middleware('permission.type:project_settings.delete')->only(['destroy']);

        // Sprint group Routes
        Route::patch('/sprint-groups/toggle-status', [SprintGroupController::class, 'toggleStatus'])->middleware('permission.type:project_settings.edit')->name('sprint_group.toggleStatus');
        Route::resource('sprint-groups', SprintGroupController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::resource('sprint-groups', SprintGroupController::class)->middleware('permission.type:project_settings.create')->only(['store']);
        Route::resource('sprint-groups', SprintGroupController::class)->middleware('permission.type:project_settings.edit')->only(['update']);
        Route::resource('sprint-groups', SprintGroupController::class)->middleware('permission.type:project_settings.delete')->only(['destroy']);

        // Service Type Routes
        Route::patch('/service-types/toggle-status', [ServiceTypeController::class, 'toggleStatus'])->middleware('permission.type:project_settings.edit')->name('service_type.toggleStatus');
        Route::resource('service-types', ServiceTypeController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::resource('service-types', ServiceTypeController::class)->middleware('permission.type:project_settings.create')->only(['store']);
        Route::resource('service-types', ServiceTypeController::class)->middleware('permission.type:project_settings.edit')->only(['update']);
        Route::resource('service-types', ServiceTypeController::class)->middleware('permission.type:project_settings.delete')->only(['destroy']);

        // Project Notifications Routes
        Route::resource('project-notifications', ProjectNotificationSettingController::class)->middleware('permission.type:project_settings.view')->only(['index']);
        Route::post('project-notifications', [ProjectNotificationSettingController::class, 'store'])->middleware('permission.type:project_settings.create')->name('project-notifications.store');
        Route::put('project-notifications/{project_notification}', [ProjectNotificationSettingController::class, 'update'])->middleware('permission.type:project_settings.edit')->name('project-notifications.update');
        Route::post('project-notifications/project-create', [ProjectNotificationSettingController::class, 'storeProjectCreate'])->middleware('permission.type:project_settings.create')->name('project-notifications.project-create.store');
        Route::put('project-notifications/project-create/{project_notification}', [ProjectNotificationSettingController::class, 'updateProjectCreate'])->middleware('permission.type:project_settings.edit')->name('project-notifications.project-create.update');

        // Server & Hosting Routes
        Route::patch('/hosting-providers/toggle-status', [HostingProviderController::class, 'toggleStatus'])->middleware('permission.type:server_hosting.edit')->name('hosting-providers.toggleStatus');
        Route::resource('hosting-providers', HostingProviderController::class)->middleware('permission.type:server_hosting.view')->only(['index']);
        Route::resource('hosting-providers', HostingProviderController::class)->middleware('permission.type:server_hosting.create')->only(['store']);
        Route::resource('hosting-providers', HostingProviderController::class)->middleware('permission.type:server_hosting.edit')->only(['update']);
        Route::resource('hosting-providers', HostingProviderController::class)->middleware('permission.type:server_hosting.delete')->only(['destroy']);

        Route::patch('/hosting-services/toggle-status', [HostingServiceController::class, 'toggleStatus'])->middleware('permission.type:server_hosting.edit')->name('hosting-services.toggleStatus');
        Route::resource('hosting-services', HostingServiceController::class)->middleware('permission.type:server_hosting.view')->only(['index']);
        Route::resource('hosting-services', HostingServiceController::class)->middleware('permission.type:server_hosting.create')->only(['store']);
        Route::resource('hosting-services', HostingServiceController::class)->middleware('permission.type:server_hosting.edit')->only(['update']);
        Route::resource('hosting-services', HostingServiceController::class)->middleware('permission.type:server_hosting.delete')->only(['destroy']);

        // Server & Hosting Notifications Routes
        Route::resource('server-hosting-notifications', ServerHostingNotificationSettingController::class)->middleware('permission.type:server_hosting.view')->only(['index']);
        Route::post('server-hosting-notifications', [ServerHostingNotificationSettingController::class, 'store'])->middleware('permission.type:server_hosting.create')->name('server-hosting-notifications.store');
        Route::put('server-hosting-notifications/{server_hosting_notification}', [ServerHostingNotificationSettingController::class, 'update'])->middleware('permission.type:server_hosting.edit')->name('server-hosting-notifications.update');

        // Task settings routes
        Route::patch('/task-statuses/toggle-status', [TaskSettingsController::class, 'toggleStatusTaskStatus'])->middleware('permission.type:task_settings.edit')->name('task_status.toggleStatus');
        Route::resource('task-statuses', TaskSettingsController::class)->middleware('permission.type:task_settings.view')->only(['index']);
        Route::resource('task-statuses', TaskSettingsController::class)->middleware('permission.type:task_settings.create')->only(['store']);
        Route::resource('task-statuses', TaskSettingsController::class)->middleware('permission.type:task_settings.edit')->only(['update']);
        Route::resource('task-statuses', TaskSettingsController::class)->middleware('permission.type:task_settings.delete')->only(['destroy']);

        Route::patch('/task-types/toggle-status', [TaskSettingsController::class, 'toggleStatusTaskType'])->middleware('permission.type:task_settings.edit')->name('task_type.toggleStatus');
        Route::resource('task-types', TaskSettingsController::class)->middleware('permission.type:task_settings.view')->only(['index']);
        Route::resource('task-types', TaskSettingsController::class)->middleware('permission.type:task_settings.create')->only(['store']);
        Route::resource('task-types', TaskSettingsController::class)->middleware('permission.type:task_settings.edit')->only(['update']);
        Route::resource('task-types', TaskSettingsController::class)->middleware('permission.type:task_settings.delete')->only(['destroy']);

        Route::patch('/task-modes/toggle-status', [TaskSettingsController::class, 'toggleStatusTaskMode'])->middleware('permission.type:task_settings.edit')->name('task_mode.toggleStatus');
        Route::resource('task-modes', TaskSettingsController::class)->middleware('permission.type:task_settings.view')->only(['index']);
        Route::resource('task-modes', TaskSettingsController::class)->middleware('permission.type:task_settings.create')->only(['store']);
        Route::resource('task-modes', TaskSettingsController::class)->middleware('permission.type:task_settings.edit')->only(['update']);
        Route::resource('task-modes', TaskSettingsController::class)->middleware('permission.type:task_settings.delete')->only(['destroy']);

        // Configuration Routes
        Route::get('configurations', [ConfigurationController::class, 'edit'])->middleware('permission.type:configuration.view')->name('configurations.edit');
        Route::put('configurations', [ConfigurationController::class, 'update'])->middleware('permission.type:configuration.edit')->name('configurations.update');

        // KPI templates routes
        Route::patch('/kpis/toggle-status', [KPIController::class, 'toggleStatusKPI'])->middleware('permission.type:kpi.edit')->name('kpi.toggleStatus');
        Route::resource('kpis', KPIController::class)->middleware('permission.type:kpi.view')->only(['index']);
        Route::resource('kpis', KPIController::class)->middleware('permission.type:kpi.create')->only(['store']);
        Route::resource('kpis', KPIController::class)->middleware('permission.type:kpi.edit')->only(['update']);
        Route::resource('kpis', KPIController::class)->middleware('permission.type:kpi.delete')->only(['destroy']);

        // Checklists templates routes
        Route::patch('/checklists/toggle-status', [ChecklistController::class, 'toggleStatusChecklist'])->middleware('permission.type:checklist_template.edit')->name('checklist.toggleStatus');
        Route::resource('checklists', ChecklistController::class)->middleware('permission.type:checklist_template.view')->only(['index']);
        Route::resource('checklists', ChecklistController::class)->middleware('permission.type:checklist_template.create')->only(['store']);
        Route::resource('checklists', ChecklistController::class)->middleware('permission.type:checklist_template.edit')->only(['update']);
        Route::resource('checklists', ChecklistController::class)->middleware('permission.type:checklist_template.delete')->only(['destroy']);

        // Appraisal categories routes
        Route::get('/appraisal/units', [AppraisalCategoryController::class, 'units'])->middleware('permission.type:appraisal_settings.view')->name('appraisal.units');
        Route::patch('/appraisal/toggle-status', [AppraisalCategoryController::class, 'toggleStatus'])->middleware('permission.type:appraisal_settings.edit')->name('appraisal.toggleStatus');
        Route::patch('/appraisal/toggle-default', [AppraisalCategoryController::class, 'toggleDefault'])->middleware('permission.type:appraisal_settings.edit')->name('appraisal.toggleDefault');
        Route::resource('appraisal', AppraisalCategoryController::class)->middleware('permission.type:appraisal_settings.view')->only(['index']);
        Route::resource('appraisal', AppraisalCategoryController::class)->middleware('permission.type:appraisal_settings.create')->only(['store']);
        Route::resource('appraisal', AppraisalCategoryController::class)->middleware('permission.type:appraisal_settings.edit')->only(['update']);
        Route::post('/appraisal/import-questions', [AppraisalCategoryController::class, 'importQuestions'])->middleware('permission.type:appraisal_settings.create')->name('appraisal.importQuestions');
        Route::resource('appraisal', AppraisalCategoryController::class)->middleware('permission.type:appraisal_settings.delete')->only(['destroy']);

        // Meeting Settings routes
        Route::patch('/meeting-types/toggle-status', [MeetingSettingsController::class, 'toggleStatusMeetingType'])->middleware('permission.type:meeting_settings.edit')->name('meeting_type.toggleStatus');
        Route::resource('meeting-types', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.view')->only(['index']);
        Route::resource('meeting-types', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.create')->only(['store']);
        Route::resource('meeting-types', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.edit')->only(['update']);
        Route::resource('meeting-types', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.delete')->only(['destroy']);

        Route::patch('/meeting-locations/toggle-status', [MeetingSettingsController::class, 'toggleStatusMeetingLocation'])->middleware('permission.type:meeting_settings.edit')->name('meeting_location.toggleStatus');
        Route::resource('meeting-locations', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.view')->only(['index']);
        Route::resource('meeting-locations', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.create')->only(['store']);
        Route::resource('meeting-locations', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.edit')->only(['update']);
        Route::resource('meeting-locations', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.delete')->only(['destroy']);

        Route::patch('/meeting-tags/toggle-status', [MeetingSettingsController::class, 'toggleStatusMeetingTag'])->middleware('permission.type:meeting_settings.edit')->name('meeting_tag.toggleStatus');
        Route::resource('meeting-tags', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.view')->only(['index']);
        Route::resource('meeting-tags', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.create')->only(['store']);
        Route::resource('meeting-tags', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.edit')->only(['update']);
        Route::resource('meeting-tags', MeetingSettingsController::class)->middleware('permission.type:meeting_settings.delete')->only(['destroy']);

        // Leave Type Routes
        Route::patch('/leave-types/toggle-status', [LeaveTypeController::class, 'toggleStatus'])->middleware('permission.type:leave_types.edit')->name('leave-type.toggleStatus');
        Route::resource('leave-types', LeaveTypeController::class)->middleware('permission.type:leave_types.view')->only(['index']);
        Route::resource('leave-types', LeaveTypeController::class)->middleware('permission.type:leave_types.create')->only(['store']);
        Route::resource('leave-types', LeaveTypeController::class)->middleware('permission.type:leave_types.edit')->only(['update']);
        Route::resource('leave-types', LeaveTypeController::class)->middleware('permission.type:leave_types.delete')->only(['destroy']);

        // Leave Notification Settings Routes
        Route::get('leave-notifications', [LeaveNotificationSettingController::class, 'edit',])->name('leave-notifications.edit');
        Route::put('leave-notifications', [LeaveNotificationSettingController::class, 'update',])->name('leave-notifications.update');

        // Broadcast Category Routes
        Route::patch('/broadcast-categories/toggle-status', [BroadcastCategoryController::class, 'toggleStatus'])->middleware('permission.type:broadcast_settings.edit')->name('broadcast_category.toggleStatus');
        Route::resource('broadcast-categories', BroadcastCategoryController::class)->middleware('permission.type:broadcast_settings.view')->only(['index']);
        Route::resource('broadcast-categories', BroadcastCategoryController::class)->middleware('permission.type:broadcast_settings.create')->only(['store']);
        Route::resource('broadcast-categories', BroadcastCategoryController::class)->middleware('permission.type:broadcast_settings.edit')->only(['update']);
        Route::resource('broadcast-categories', BroadcastCategoryController::class)->middleware('permission.type:broadcast_settings.delete')->only(['destroy']);

        // General Report Settings
        Route::prefix('daily-work-reports')->name('daily-work-reports.')->controller(DailyWorkReportSettingsController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission.type:report_settings.manage')->name('index');
            Route::post('/settings', 'update')->middleware('permission.type:report_settings.manage')->name('settings.update');
            Route::post('/recipients', 'storeRecipient')->middleware('permission.type:report_settings.manage')->name('recipients.store');
            Route::patch('/recipients/{recipient}/toggle', 'toggleRecipient')->middleware('permission.type:report_settings.manage')->name('recipients.toggle');
            Route::delete('/recipients/{recipient}', 'destroyRecipient')->middleware('permission.type:report_settings.manage')->name('recipients.destroy');
            Route::patch('/users/preference', 'updateUserPreference')->middleware('permission.type:report_settings.manage')->name('users.preference');
            Route::patch('/users/preferences/bulk', 'bulkUpdateUserPreferences')->middleware('permission.type:report_settings.manage')->name('users.preferences.bulk');
            Route::patch('/users/individual-preference', 'updateUserPreference')->middleware('permission.type:report_settings.manage')->name('users.individual-preference');
        });

        // Project Report Settings
        Route::prefix('project-reports')->name('project-reports.')->controller(ProjectReportSettingsController::class)->group(function () {
            Route::get('/', 'index')->middleware('permission.type:report_settings.manage')->name('index');
            Route::post('/', 'store')->middleware('permission.type:report_settings.manage')->name('store');
            Route::post('/settings', 'update')->middleware('permission.type:report_settings.manage')->name('settings.update');
            Route::post('/recipients', 'storeRecipient')->middleware('permission.type:report_settings.manage')->name('recipients.store');
            Route::patch('/recipients/{recipient}/toggle', 'toggleRecipient')->middleware('permission.type:report_settings.manage')->name('recipients.toggle');
            Route::delete('/recipients/{recipient}', 'destroyRecipient')->middleware('permission.type:report_settings.manage')->name('recipients.destroy');

            Route::get('/{projectReportSetting}/recipients', 'recipients')->whereNumber('projectReportSetting')->middleware('permission.type:report_settings.manage')->name('recipients.index');
            Route::post('/{projectReportSetting}/recipients/sync', 'syncRecipients')->whereNumber('projectReportSetting')->middleware('permission.type:report_settings.manage')->name('recipients.sync');
            Route::patch('/{projectReportSetting}/recipients/{recipient}/toggle', 'toggleRecipient')->whereNumber('projectReportSetting')->whereNumber('recipient')->middleware('permission.type:report_settings.manage')->name('recipients.toggle.scoped');
            Route::delete('/{projectReportSetting}/recipients/{recipient}', 'destroyRecipient')->whereNumber('projectReportSetting')->whereNumber('recipient')->middleware('permission.type:report_settings.manage')->name('recipients.destroy.scoped');

            Route::get('/{projectReportSetting}', 'show')->whereNumber('projectReportSetting')->middleware('permission.type:report_settings.manage')->name('show');
            Route::match(['put', 'patch'], '/{projectReportSetting}', 'update')->whereNumber('projectReportSetting')->middleware('permission.type:report_settings.manage')->name('update');
            Route::delete('/{projectReportSetting}', 'destroy')->whereNumber('projectReportSetting')->middleware('permission.type:report_settings.manage')->name('destroy');
            Route::patch('/{projectReportSetting}/toggle', 'toggleStatus')->whereNumber('projectReportSetting')->middleware('permission.type:report_settings.manage')->name('toggle');
        });

        // Data Sync Settings Routes
        Route::prefix('data-sync')->name('data-sync.')->group(function () {
            Route::controller(DataSyncSettingsController::class)->group(function () {
                // View routes (data_sync_settings.view)
                Route::middleware('permission.type:data_sync_settings.view')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/clients', 'clients')->name('clients');
                    Route::get('/clients/{client}', 'showClient')->name('clients.show');
                    Route::get('/explorer', 'explorer')->name('explorer');
                    Route::get('/mappings', 'mappings')->name('mappings');

                    // Outbound Settings
                    Route::prefix('outbound')->name('outbound.')->group(function () {
                        Route::get('/', 'outbound')->name('index');
                        Route::get('/connections', 'outboundConnections')->name('connections');
                        Route::get('/connections/{connection}', 'showConnection')->name('connections.show');
                        Route::get('/connections/{connection}/edit', 'editConnection')->name('connections.edit');
                        Route::get('/connections/{connection}/apis/{api}', 'showApi')->name('apis.show');
                        Route::get('/history', 'outboundHistory')->name('history');
                        Route::get('/history/{history}', 'showHistory')->name('history.show');
                    });
                });

                // Outbound Connection and API Mutation routes
                Route::prefix('outbound')->name('outbound.')->group(function () {
                    // Connections mutations
                    Route::post('/connections', 'storeConnection')->middleware('permission.type:data_sync_settings.create')->name('connections.store');
                    Route::match(['put', 'patch'], '/connections/{connection}', 'updateConnection')->middleware('permission.type:data_sync_settings.edit')->name('connections.update');
                    Route::delete('/connections/{connection}', 'destroyConnection')->middleware('permission.type:data_sync_settings.delete')->name('connections.destroy');
                    Route::patch('/connections/{connection}/toggle-status', 'toggleConnectionStatus')->middleware('permission.type:data_sync_settings.edit')->name('connections.toggle-status');

                    // API configurations mutations
                    Route::post('/connections/{connection}/apis', 'storeApi')->middleware('permission.type:data_sync_settings.create')->name('apis.store');
                    Route::match(['put', 'patch'], '/connections/{connection}/apis/{api}', 'updateApi')->middleware('permission.type:data_sync_settings.edit')->name('apis.update');
                    Route::delete('/connections/{connection}/apis/{api}', 'destroyApi')->middleware('permission.type:data_sync_settings.delete')->name('apis.destroy');
                    Route::patch('/connections/{connection}/apis/{api}/toggle-status', 'toggleApiStatus')->middleware('permission.type:data_sync_settings.edit')->name('apis.toggle-status');
                });

                // Client Management Mutation routes
                Route::post('/clients', 'storeClient')->middleware('permission.type:data_sync_settings.create')->name('clients.store');
                Route::match(['put', 'patch'], '/clients/{client}', 'updateClient')->middleware('permission.type:data_sync_settings.edit')->name('clients.update');
                Route::patch('/clients/{client}/toggle-status', 'toggleStatus')->middleware('permission.type:data_sync_settings.edit')->name('clients.toggle-status');
                Route::post('/clients/{client}/rotate', 'rotateKey')->middleware('permission.type:data_sync_settings.edit')->name('clients.rotate');
                Route::match(['post', 'delete'], '/clients/{client}/revoke', 'revokeClient')->middleware('permission.type:data_sync_settings.delete')->name('clients.revoke');
            });
        });

        // Ticket Settings Routes
        Route::patch('/ticket-categories/toggle-status', [TicketCategoryController::class, 'toggleStatus'])->middleware('permission.type:ticket_settings.edit')->name('ticket-categories.toggleStatus');
        Route::resource('ticket-categories', TicketCategoryController::class)->middleware('permission.type:ticket_settings.view')->only(['index']);
        Route::resource('ticket-categories', TicketCategoryController::class)->middleware('permission.type:ticket_settings.create')->only(['create', 'store']);
        Route::resource('ticket-categories', TicketCategoryController::class)->middleware('permission.type:ticket_settings.edit')->only(['edit', 'update']);
        Route::resource('ticket-categories', TicketCategoryController::class)->middleware('permission.type:ticket_settings.delete')->only(['destroy']);

        Route::patch('/ticket-statuses/toggle-status', [TicketStatusController::class, 'toggleStatus'])->middleware('permission.type:ticket_settings.edit')->name('ticket-statuses.toggleStatus');
        Route::resource('ticket-statuses', TicketStatusController::class)->middleware('permission.type:ticket_settings.view')->only(['index']);
        Route::resource('ticket-statuses', TicketStatusController::class)->middleware('permission.type:ticket_settings.create')->only(['create', 'store']);
        Route::resource('ticket-statuses', TicketStatusController::class)->middleware('permission.type:ticket_settings.edit')->only(['edit', 'update']);
        Route::resource('ticket-statuses', TicketStatusController::class)->middleware('permission.type:ticket_settings.delete')->only(['destroy']);

        // SMO Settings
        Route::controller(SmoSettingsController::class)
            ->prefix('smo-settings')
            ->middleware('can:smo_settings.view')
            ->group(function () {

                // Social Media Platforms
                Route::get('/platforms', 'index')
                    ->name('smo-platforms.index');

                Route::post('/platforms', 'store')
                    ->middleware('can:smo_settings.create')
                    ->name('smo-platforms.store');

                Route::put('/platforms/{id}', 'update')
                    ->whereNumber('id')
                    ->middleware('can:smo_settings.edit')
                    ->name('smo-platforms.update');

                Route::delete('/platforms/{id}', 'destroy')
                    ->whereNumber('id')
                    ->middleware('can:smo_settings.delete')
                    ->name('smo-platforms.destroy');

                Route::post('/platforms/toggle-status', 'toggleStatusSmoPlatform')
                    ->middleware('can:smo_settings.edit')
                    ->name('smo_platform.toggleStatus');


                // Content Types
                Route::get('/content-types', 'index')
                    ->name('smo-content-types.index');

                Route::post('/content-types', 'store')
                    ->middleware('can:smo_settings.create')
                    ->name('smo-content-types.store');

                Route::put('/content-types/{id}', 'update')
                    ->whereNumber('id')
                    ->middleware('can:smo_settings.edit')
                    ->name('smo-content-types.update');

                Route::delete('/content-types/{id}', 'destroy')
                    ->whereNumber('id')
                    ->middleware('can:smo_settings.delete')
                    ->name('smo-content-types.destroy');

                Route::post('/content-types/toggle-status', 'toggleStatusSmoContentType')
                    ->middleware('can:smo_settings.edit')
                    ->name('smo_content_type.toggleStatus');


                // SMO Workflow Statuses
                Route::get('/statuses', 'index')
                    ->name('smo-statuses.index');

                Route::post('/statuses', 'store')
                    ->middleware('can:smo_settings.create')
                    ->name('smo-statuses.store');

                Route::put('/statuses/{id}', 'update')
                    ->whereNumber('id')
                    ->middleware('can:smo_settings.edit')
                    ->name('smo-statuses.update');

                Route::delete('/statuses/{id}', 'destroy')
                    ->whereNumber('id')
                    ->middleware('can:smo_settings.delete')
                    ->name('smo-statuses.destroy');

                Route::post('/statuses/toggle-status', 'toggleStatusSmoStatus')
                    ->middleware('can:smo_settings.edit')
                    ->name('smo_status.toggleStatus');
            });
    });


    // Project SMO Management
    Route::prefix('projects/{project}/smo')
        ->name('projects.smo.')
        ->middleware([
            'permission.type:project.view',
            'can:view,project',
            'can:project_smo.view',
        ])
        ->group(function () {

            // SMO Settings and Content Configuration
            Route::middleware([
                'permission.type:project.edit',
                'can:update,project',
            ])->group(function () {

                // SMO General Settings
                Route::put(
                    'settings',
                    [ProjectSmoSettingController::class, 'update']
                )
                    ->middleware('can:project_smo.manage_settings')
                    ->name('settings.update');


                // Content Configuration and Additional Requirements
                Route::middleware('can:project_smo.manage_configurations')
                    ->group(function () {

                        // Create Content Configuration
                        Route::post(
                            'configurations',
                            [ProjectSmoContentConfigurationController::class, 'store']
                        )->name('configurations.store');

                        // Update Content Configuration
                        Route::patch(
                            'configurations/{configuration}',
                            [ProjectSmoContentConfigurationController::class, 'update']
                        )->name('configurations.update');

                        // Delete Content Configuration
                        Route::delete(
                            'configurations/{configuration}',
                            [ProjectSmoContentConfigurationController::class, 'destroy']
                        )->name('configurations.destroy');


                        // Additional Posting Requirements
                        Route::prefix('additional-requirements')
                            ->name('additional.')
                            ->group(function () {

                                // Create Additional Requirement
                                Route::post(
                                    '/',
                                    [ProjectSmoAdditionalRequirementController::class, 'store']
                                )->name('store');

                                // Update Additional Requirement
                                Route::patch(
                                    '{requirement}',
                                    [ProjectSmoAdditionalRequirementController::class, 'update']
                                )->name('update');

                                // Cancel Additional Requirement
                                Route::patch(
                                    '{requirement}/cancel',
                                    [ProjectSmoAdditionalRequirementController::class, 'cancel']
                                )->name('cancel');
                            });
                    });
            });


            // SMO Content Calendar
            Route::prefix('calendar')
                ->name('calendar.')
                ->group(function () {

                    // View Content Calendar
                    Route::get(
                        '/',
                        [ProjectSmoCalendarController::class, 'index']
                    )->name('index');


                    // Calendar Configuration Management
                    Route::middleware([
                        'permission.type:project.edit',
                        'can:update,project',
                        'can:project_smo.manage_configurations',
                    ])->group(function () {

                        // Generate / Synchronize Posting Allocations
                        Route::post(
                            'sync',
                            [ProjectSmoCalendarController::class, 'sync']
                        )->name('sync');

                        // Create Single-Date Content Configuration
                        Route::post(
                            'allocations',
                            [ProjectSmoCalendarAllocationController::class, 'store']
                        )->name('allocations.store');
                    });


                    // Create / Update Post Details
                    Route::patch(
                        'posts/{post}',
                        [ProjectSmoCalendarController::class, 'update']
                    )->name('posts.update');

                    // Download Post Attachment
                    Route::get(
                        'posts/{post}/attachments/{attachment}',
                        [ProjectSmoCalendarController::class, 'attachment']
                    )->name('posts.attachments.download');
                });


            // SMO Posts Management
            Route::prefix('posts')
                ->name('posts.')
                ->group(function () {

                    // View Created Posts
                    Route::get(
                        '/',
                        [ProjectSmoPostsController::class, 'index']
                    )->name('index');

                    // Delete Created Post
                    Route::delete(
                        '{post}',
                        [ProjectSmoPostsController::class, 'destroy']
                    )->name('destroy');

                    // Manually Change Post Status
                    Route::patch(
                        '{post}/workflow',
                        [ProjectSmoWorkflowController::class, 'update']
                    )->name('workflow');
                });


            // SMO History
            // Status History and Requirement Change History
            Route::get(
                'history',
                [ProjectSmoHistoryController::class, 'index']
            )->name('history.index');
        });

    Route::get('/daily-work-report/preview', DailyWorkReportPreviewController::class)->middleware(['auth'])->name('daily-work-report.preview');

    // Team management Routes
    Route::patch('/teams/toggle-status', [TeamController::class, 'toggleStatus'])->name('teams.toggleStatus')->middleware('permission.type:user.edit');
    Route::resource('teams', TeamController::class)->middleware('permission.type:team.view')->only(['index']);
    Route::resource('teams', TeamController::class)->middleware('permission.type:team.create')->only(['create', 'store']);
    Route::resource('teams', TeamController::class)->middleware('permission.type:team.edit')->only(['edit', 'update']);
    Route::resource('teams', TeamController::class)->middleware('permission.type:team.delete')->only(['destroy']);

    // Schedule shift Routes
    Route::get('schedule-shift', [ScheduleShiftController::class, 'index'])->middleware('permission.type:schedule_shift.view')->name('schedule.shift.index');
    Route::get('create-schedule-shift', [ScheduleShiftController::class, 'create'])->middleware('permission.type:schedule_shift.create')->name('schedule.shift.create');
    Route::post('create-schedule-shift', [ScheduleShiftController::class, 'store'])->middleware('permission.type:schedule_shift.create')->name('schedule.shift.store');
    Route::post('/schedule-shift/update', [ScheduleShiftController::class, 'updateSchedule'])->middleware('permission.type:schedule_shift.edit')->name('schedule.shift.update');
    Route::post('/schedule-shift/preview', [ScheduleShiftController::class, 'preview'])->name('schedule.shift.preview');

    // Notification Routes
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::delete('/notifications/bulk-delete', [NotificationController::class, 'bulkDelete'])->name('notifications.bulkDelete');
    Route::post('/notifications/bulk-mark-as-read', [NotificationController::class, 'bulkMarkAsRead'])->name('notifications.bulkMarkAsRead');
    Route::delete('/notifications/clear-all', [NotificationController::class, 'clearAll'])->name('notifications.clearAll');
    Route::get('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.markAllRead');
    Route::get('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.markRead');

    // Customer Routes
    Route::get('/customers/export', [CustomerController::class, 'export'])->name('customers.export')->middleware(['permission.type:customer.view', 'permission.type:customer.export']);
    Route::prefix('customers/import')->as('customers.import.')->group(function () {
        Route::get('/', [CustomerImportController::class, 'index'])->name('index');
        Route::get('history', [CustomerImportController::class, 'history'])->name('history');
        Route::get('{module}/template', [CustomerImportController::class, 'downloadTemplate'])->name('template');
        Route::post('{module}/process', [CustomerImportController::class, 'startImport'])->name('process');
        Route::get('{module}/status/{import}', [CustomerImportController::class, 'importStatus'])->name('status');
        Route::get('{module}/download-failed/{import}', [CustomerImportController::class, 'downloadFailedRows'])->name('download.failed');
        Route::get('{module}/download-results/{import}', [CustomerImportController::class, 'downloadAllResults'])->name('download.results');
    });
    Route::patch('/customers/toggle-status', [CustomerController::class, 'toggleStatus'])->name('customers.toggleStatus')->middleware('permission.type:customer.edit');
    Route::patch('/customers/{customer}/profile-grade', [CustomerController::class, 'updateProfileGrade'])->name('customers.profile-grade.update')->middleware('permission.type:customer.edit');
    Route::resource('customers', CustomerController::class)->middleware('permission.type:customer.create')->only(['create', 'store']);
    Route::resource('customers', CustomerController::class)->middleware('permission.type:customer.view')->only(['index', 'show']);
    Route::resource('customers', CustomerController::class)->middleware('permission.type:customer.edit')->only(['edit', 'update']);
    Route::resource('customers', CustomerController::class)->middleware('permission.type:customer.delete')->only(['destroy']);

    // Customer Restore Routes
    Route::get('/restore/customers', [CustomerRestoreController::class, 'restoreIndex'])->middleware('permission.type:customer.restore')->name('customers.restore.index');
    Route::post('/restore/customers/bulk', [CustomerRestoreController::class, 'bulkRestore'])->middleware('permission.type:customer.restore')->name('customers.restore.bulk');
    Route::post('/restore/customers/{id}', [CustomerRestoreController::class, 'restore'])->middleware('permission.type:customer.restore')->name('customers.restore');

    // Common Routes
    Route::get('/countries/search', [CommonController::class, 'search'])->name('countries.search');
    Route::get('/timezones/search', [CommonController::class, 'searchTimezones'])->name('timezones.search');
    Route::get('/currencies/search', [CommonController::class, 'searchCurrencies'])->name('currencies.search');

    // Attachment Access Routes
    Route::get('/attachments/{attachment}/view', [AttachmentController::class, 'view'])->whereNumber('attachment')->name('attachments.view');

    // Project Routes
    Route::get('projects/export', [ProjectController::class, 'export'])->middleware(['permission.type:project.view', 'permission.type:project.export'])->name('projects.export');

    Route::prefix('projects/{project}')->middleware('can:view,project')->group(function () {
        Route::get('tabs/{tab}', [ProjectController::class, 'tab'])->middleware('permission.type:project.view')->name('projects.tabs.show');
        Route::put('settings/notifications', [ProjectController::class, 'updateNotificationSettings'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.settings.notifications.update');
        Route::put('settings/stage-template', [ProjectController::class, 'updateStageTemplateSettings'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.settings.stage_template.update');
        Route::get('delete-summary', [ProjectController::class, 'deleteSummary'])->middleware(['permission.type:project.delete', 'can:delete,project'])->name('projects.delete-summary');

        // Project Timeline routes
        Route::post('timelines', [ProjectTimelineController::class, 'store'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.timelines.store');
        Route::put('timelines/{projectTimeline}', [ProjectTimelineController::class, 'update'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.timelines.update');
        Route::delete('timelines/{projectTimeline}', [ProjectTimelineController::class, 'destroy'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.timelines.destroy');
        Route::patch('timelines/{projectTimeline}/activate', [ProjectTimelineController::class, 'activate'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.timelines.activate');
        Route::patch('timelines/{projectTimeline}/complete', [ProjectTimelineController::class, 'complete'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.timelines.complete');

        // Comments and activity log routes
        Route::get('activity-modal', [ProjectController::class, 'activityModal'])->middleware('permission.type:activity_log.view')->name('projects.activity.modal');
        Route::get('comments-modal', [ProjectController::class, 'commentsModal'])->middleware('permission.type:project.view')->name('projects.comments.modal');
        Route::post('comments', [ProjectController::class, 'storeComment'])->middleware('permission.type:project.view')->name('projects.comments.store');

        // Project notes and attachments routes
        Route::post('notes', [ProjectController::class, 'storeNote'])->middleware('permission.type:project.add_notes_files')->name('projects.storeNote');
        Route::get('notes/{note}/edit', [ProjectController::class, 'editNote'])->name('projects.editNote');
        Route::match(['put', 'post'], 'notes/{note}', [ProjectController::class, 'updateNote'])->name('projects.updateNote');
        Route::delete('notes/{note}', [ProjectController::class, 'deleteNote'])->middleware('permission.type:project.remove_notes_files')->name('projects.deleteNote');
        Route::delete('notes/{note}/attachments/{attachment}', [ProjectController::class, 'deleteNoteAttachment'])->middleware('permission.type:project.remove_notes_files')->name('projects.deleteNoteAttachment');

        Route::patch('project-status', [ProjectController::class, 'updateProjectStatus'])->middleware(['permission.type:project.status_change', 'can:update,project'])->name('projects.updateProjectStatus');
        Route::patch('project-stage', [ProjectController::class, 'updateProjectStage'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.updateProjectStage');

        // Project payment status route
        Route::match(['patch', 'post'], 'payment-status', [ProjectPaymentController::class, 'addProjectPaymentStatus'])->middleware(['permission.type:project.add_payment_status', 'can:update,project'])->name('projects.addProjectPaymentStatus');
        Route::patch('payments/{payment}', [ProjectPaymentController::class, 'updateProjectPaymentStatus'])->middleware(['permission.type:project.add_payment_status', 'can:update,project'])->name('projects.updateProjectPaymentStatus');

        // Project milestone and sprint routes
        Route::post('milestones', [ProjectMilestoneController::class, 'store'])->middleware(['permission.type:project_milestone.create', 'can:update,project'])->name('projects.milestones.store');
        Route::get('milestones/{projectMilestone}/sprints', [ProjectSprintController::class, 'index'])->middleware('permission.type:project.view')->name('projects.milestones.sprints.index');
        Route::post('milestones/{projectMilestone}/sprints', [ProjectSprintController::class, 'store'])->middleware(['permission.type:project_sprint.create', 'can:update,project'])->name('projects.milestones.sprints.store');
        Route::put('sprints/{projectSprint}', [ProjectSprintController::class, 'update'])->middleware(['permission.type:project_sprint.edit', 'can:update,project'])->name('projects.sprints.update');
        Route::delete('sprints/{projectSprint}', [ProjectSprintController::class, 'destroy'])->middleware(['permission.type:project_sprint.delete', 'can:update,project'])->name('projects.sprints.destroy');
        Route::post('sprints/{projectSprint}/restore', [ProjectSprintController::class, 'restore'])->middleware(['permission.type:project_sprint.restore', 'can:update,project'])->name('projects.sprints.restore');
        Route::patch('milestones/{projectMilestone}/sprints/reorder', [ProjectSprintController::class, 'reorder'])->middleware(['permission.type:project_sprint.edit', 'can:update,project'])->name('projects.milestones.sprints.reorder');
        Route::patch('milestones/reorder', [ProjectMilestoneController::class, 'reorder'])->middleware(['permission.type:project_milestone.edit', 'can:update,project'])->name('projects.milestones.reorder');
        Route::put('milestones/{projectMilestone}', [ProjectMilestoneController::class, 'update'])->middleware(['permission.type:project_milestone.edit', 'can:update,project'])->name('projects.milestones.update');
        Route::delete('milestones/{projectMilestone}', [ProjectMilestoneController::class, 'destroy'])->middleware(['permission.type:project_milestone.delete', 'can:update,project'])->name('projects.milestones.destroy');
        Route::post('milestones/{projectMilestone}/restore', [ProjectMilestoneController::class, 'restore'])->middleware(['permission.type:project_milestone.restore', 'can:update,project'])->name('projects.milestones.restore');

        // Scope file routes
        Route::post('scope-files', [ProjectController::class, 'uploadScopeFile'])->middleware('permission.type:project.add_scope')->name('projects.uploadScopeFile');
        Route::delete('scope-files/{fileId}', [ProjectController::class, 'deleteScopeFile'])->middleware('permission.type:project.remove_scope')->name('projects.deleteScopeFile');

        // Team management within project
        Route::post('members', [ProjectMemberController::class, 'addMember'])->middleware('permission.type:project.add_team')->name('projects.addMember');
        Route::delete('members/{userId}', [ProjectMemberController::class, 'removeMember'])->middleware('permission.type:project.remove_team')->name('projects.removeMember');
        Route::patch('members/{userId}/toggle-status', [ProjectMemberController::class, 'toggleStatus'])->middleware('permission.type:project.remove_team')->name('projects.toggleStatus');
        Route::patch('members/{userId}/role', [ProjectMemberController::class, 'updateRole'])->middleware('permission.type:project.remove_team')->name('projects.updateMemberRole');

        // Assigned checklist routes
        Route::get('members/{userId}/checklists', [ProjectChecklistController::class, 'show'])->middleware('permission.type:project.add_team')->name('projects.checklists.show');
        Route::put('members/{userId}/checklists', [ProjectChecklistController::class, 'update'])->middleware('permission.type:project.add_team')->name('projects.checklists.update');
        Route::post('checklists/render-workspace', [ProjectChecklistController::class, 'renderWorkspaceChecklist'])->middleware('permission.type:project.add_team')->name('projects.checklists.renderWorkspace');
        Route::post('checklists/render-library', [ProjectChecklistController::class, 'renderLibraryChecklist'])->middleware('permission.type:project.add_team')->name('projects.checklists.renderLibrary');
        Route::patch('checklists/items/{itemId}/toggle', [ProjectChecklistController::class, 'toggleItemStatus'])->middleware('permission.type:project.view')->name('projects.checklists.toggleItem');

        // Project Tracking routes
        Route::post('trackings', [ProjectTrackingController::class, 'store'])->middleware(['permission.type:project_tracking.create', 'can:update,project'])->name('projects.trackings.store');
        Route::get('trackings/{projectTracking}', [ProjectTrackingController::class, 'show'])->middleware('permission.type:project_tracking.view')->name('projects.trackings.show');
        Route::put('trackings/{projectTracking}', [ProjectTrackingController::class, 'update'])->middleware(['permission.type:project_tracking.edit', 'can:update,project'])->name('projects.trackings.update');
        Route::delete('trackings/{projectTracking}', [ProjectTrackingController::class, 'destroy'])->middleware(['permission.type:project_tracking.delete', 'can:update,project'])->name('projects.trackings.destroy');
        Route::post('trackings/bulk-export', [ProjectTrackingController::class, 'bulkExport'])->name('projects.trackings.bulk-export');
        Route::get('trackings/attachments/{attachment}/download', [ProjectTrackingController::class, 'downloadAttachment'])->name('projects.trackings.attachments.download');

        // Project Hosting routes
        Route::get('hosting', [ProjectHostingController::class, 'index'])->middleware('permission.type:project_hosting.view')->name('projects.hosting.index');
        Route::get('hosting/export', [ProjectHostingController::class, 'export'])->middleware('permission.type:project_hosting.view')->name('projects.hosting.export');
        Route::post('hosting', [ProjectHostingController::class, 'store'])->middleware(['permission.type:project_hosting.create', 'can:update,project'])->name('projects.hosting.store');
        Route::get('hosting/{hostingRecord}', [ProjectHostingController::class, 'show'])->middleware('permission.type:project_hosting.view')->name('projects.hosting.show');
        Route::put('hosting/{hostingRecord}', [ProjectHostingController::class, 'update'])->middleware(['permission.type:project_hosting.edit', 'can:update,project'])->name('projects.hosting.update');
        Route::patch('hosting/{hostingRecord}/status', [ProjectHostingController::class, 'updateStatus'])->middleware(['permission.type:project_hosting.edit', 'can:update,project'])->name('projects.hosting.status');
        Route::post('hosting/{hostingRecord}/renew', [ProjectHostingController::class, 'renew'])->middleware(['permission.type:project_hosting.edit', 'can:update,project'])->name('projects.hosting.renew');
        Route::get('hosting/{hostingRecord}/renewal-history', [ProjectHostingController::class, 'renewalHistory'])->middleware('permission.type:project_hosting.view')->name('projects.hosting.renewal-history');
        Route::get('hosting/{hostingRecord}/status-history', [ProjectHostingController::class, 'statusHistory'])->middleware('permission.type:project_hosting.view')->name('projects.hosting.status-history');
        Route::delete('hosting/{hostingRecord}', [ProjectHostingController::class, 'destroy'])->middleware(['permission.type:project_hosting.delete', 'can:update,project'])->name('projects.hosting.destroy');

        // Project Tickets routes
        Route::get('tickets', [ProjectTicketController::class, 'index'])->middleware(['permission.type:ticket.view', 'can:view,project'])->name('projects.tickets.index');
        Route::post('tickets', [ProjectTicketController::class, 'store'])->middleware(['permission.type:ticket.create', 'can:view,project'])->name('projects.tickets.store');
    });

    // Project task routes
    Route::prefix('projects/{project}')->group(function () {
        Route::get('tasks/groups', [ProjectTaskController::class, 'taskGroupsPage'])->middleware(['permission.type:project.view', 'can:view,project'])->name('projects.tasks.groups.index');
        Route::get('tasks/groups/{group}', [ProjectTaskController::class, 'taskGroup'])->middleware(['permission.type:project.view', 'can:view,project'])->name('projects.tasks.groups.show');
        Route::get('meetings/groups/{group}', [ProjectController::class, 'meetingGroup'])->middleware(['permission.type:project.view', 'can:view,project'])->name('projects.meetings.groups.show');
        Route::get('tasks/parent-options', [ProjectTaskController::class, 'taskParentOptions'])->name('projects.tasks.parent-options');
        Route::get('tasks/{task}/modal', [ProjectTaskController::class, 'taskModal'])->name('projects.tasks.modal');
        Route::get('tasks/{task}/notes-tab', [ProjectTaskController::class, 'taskNotesTab'])->name('projects.tasks.notes-tab');
        Route::put('tasks/{task}', [ProjectTaskController::class, 'updateTask'])->middleware(['can:view,task'])->name('projects.tasks.update');
        Route::put('tasks/{task}/requests/approve-with-update', [TaskRequestController::class, 'updateAndApprove'])->name('projects.tasks.requests.update-approve');
        Route::patch('tasks/{task}/move', [ProjectTaskController::class, 'moveTask'])->middleware(['permission.type:task.move', 'can:update,project', 'can:move,task'])->name('projects.tasks.move');
        Route::delete('tasks/{task}', [ProjectTaskController::class, 'destroyTask'])->middleware(['permission.type:task.delete', 'can:update,project', 'can:delete,task'])->name('projects.tasks.destroy');
        Route::get('tasks/{task}/logs', [ProjectTaskController::class, 'taskLog'])->name('projects.tasks.logs');
    });

    // Project Restore Routes
    Route::get('projects/restore', [ProjectRestoreController::class, 'index'])->middleware('permission.type:project.restore')->name('projects.restore.index');
    Route::post('projects/restore/bulk', [ProjectRestoreController::class, 'bulkRestore'])->middleware('permission.type:project.restore')->name('projects.restore.bulk');
    Route::post('projects/restore/{id}', [ProjectRestoreController::class, 'restore'])->middleware('permission.type:project.restore')->name('projects.restore');
    Route::prefix('projects/restore/{id}')->middleware('permission.type:project.restore')->group(function () {
        Route::get('view', [ProjectRestoreController::class, 'show'])->name('projects.restore.show');
        Route::get('tabs/{tab}', [ProjectRestoreController::class, 'tab'])->name('projects.restore.tabs.show');
        Route::get('activity-modal', [ProjectRestoreController::class, 'activityModal'])->middleware('permission.type:activity_log.view')->name('projects.restore.activity.modal');
        Route::get('comments-modal', [ProjectRestoreController::class, 'commentsModal'])->name('projects.restore.comments.modal');
        Route::get('milestones/{projectMilestone}/sprints', [ProjectRestoreController::class, 'milestoneSprints'])->name('projects.restore.milestones.sprints.index');
        Route::get('tasks/groups', [ProjectRestoreController::class, 'taskGroupsPage'])->name('projects.restore.tasks.groups.index');
        Route::get('tasks/groups/{group}', [ProjectRestoreController::class, 'taskGroup'])->name('projects.restore.tasks.groups.show');
        Route::get('meetings/groups/{group}', [ProjectRestoreController::class, 'meetingGroup'])->name('projects.restore.meetings.groups.show');
        Route::get('hosting', [ProjectRestoreController::class, 'hostingIndex'])->middleware('permission.type:project_hosting.view')->name('projects.restore.hosting.index');
    });

    // Project Import routes
    Route::prefix('projects/import')->as('projects.import.')->group(function () {
        Route::get('/', [ProjectImportController::class, 'index'])->name('index');
        Route::get('{module}/template', [ProjectImportController::class, 'downloadTemplate'])->name('template');
        Route::post('{module}/validate', [ProjectImportController::class, 'validateUpload'])->name('validate');
        Route::post('{module}/process', [ProjectImportController::class, 'startImport'])->name('process');
        Route::get('{module}/status/{import}', [ProjectImportController::class, 'importStatus'])->name('status');
        Route::get('{module}/download-failed/{import}', [ProjectImportController::class, 'downloadFailedRows'])->name('download.failed');
        Route::get('{module}/download-results/{import}', [ProjectImportController::class, 'downloadAllResults'])->name('download.results');
    });

    // Project common routes
    Route::get('projects/search', [ProjectController::class, 'searchProjects'])->name('projects.search');
    Route::get('projects/{project}/task-create-dependencies', [ProjectController::class, 'taskCreateDependencies'])->name('projects.task-create-dependencies');
    Route::resource('projects', ProjectController::class)->middleware(['permission.type:project.view'])->only(['index']);
    Route::resource('projects', ProjectController::class)->middleware(['permission.type:project.create'])->only(['create', 'store']);
    Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->middleware(['permission.type:project.view', 'can:view,project'])->name('projects.edit');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->middleware(['permission.type:project.edit', 'can:update,project'])->name('projects.update');
    Route::resource('projects', ProjectController::class)->middleware(['permission.type:project.delete', 'can:delete,project'])->only(['destroy']);

    // Task Routes
    Route::get('tasks/quick-create/parent-options', [TaskController::class, 'quickCreateParentOptions'])->name('tasks.quick-create-parent-options');
    Route::get('tasks/quick-task/projects', [TaskController::class, 'quickTaskProjects'])->middleware(['permission.type:task.quick_task'])->name('tasks.quick-task.projects');
    Route::post('tasks/quick-task', [TaskController::class, 'storeQuickTask'])->middleware(['permission.type:task.quick_task'])->name('tasks.quick-task.store');

    Route::prefix('tasks/{task}')->as('tasks.')->group(function () {
        Route::get('tabs/{tab}', [TaskController::class, 'tab'])->middleware(['permission.type:task.view', 'can:view,task'])->name('tabs.show');
        Route::get('parent-options', [TaskController::class, 'parentTaskOptions'])->middleware(['permission.type:task.view', 'can:view,task'])->name('parent-options');
        Route::patch('overview/description', [TaskController::class, 'updateOverviewDescription'])->middleware(['permission.type:task.edit', 'can:update,task'])->name('overview.description.update');

        Route::get('activity-modal', [TaskController::class, 'activityModal'])->middleware(['permission.type:activity_log.view', 'can:view,task'])->name('activity.modal');
        Route::get('comments-modal', [TaskController::class, 'commentsModal'])->middleware(['permission.type:task.view', 'can:view,task'])->name('comments.modal');
        Route::get('notes-modal', [TaskController::class, 'notesModal'])->middleware(['permission.type:task.view', 'can:view,task'])->name('notes.modal');
        Route::post('comments', [TaskController::class, 'storeComment'])->middleware(['permission.type:task.view', 'can:view,task'])->name('comments.store');

        // Task notes and attachments routes
        Route::post('notes', [TaskController::class, 'storeNote'])->middleware(['permission.type:task.add_notes_files'])->name('notes.store');
        Route::get('notes/{note}/edit', [TaskController::class, 'editNote'])->name('notes.edit');
        Route::match(['put', 'post'], 'notes/{note}', [TaskController::class, 'updateNote'])->name('notes.update');
        Route::delete('notes/{note}', [TaskController::class, 'deleteNote'])->middleware(['permission.type:task.remove_notes_files'])->name('notes.delete');
        Route::delete('notes/{note}/attachments/{attachment}', [TaskController::class, 'deleteNoteAttachment'])->middleware(['permission.type:task.remove_notes_files'])->name('notes.attachments.delete');

        // Task timer routes
        Route::post('/start', [TaskController::class, 'start'])->name('start');
        Route::post('/stop', [TaskController::class, 'stop'])->name('stop');
        Route::post('/switch', [TaskController::class, 'switch'])->name('switch');

        Route::get('edit', [TaskController::class, 'edit'])->middleware(['permission.type:task.view', 'can:view,task'])->name('edit');

        // Developer notes routes
        Route::get('developer-notes-modal', [TaskController::class, 'developerNotesModal'])->middleware(['permission.type:task.view', 'can:view,task'])->name('developer-notes.modal');
        Route::post('developer-notes', [TaskController::class, 'storeDeveloperNote'])->middleware(['permission.type:task.view', 'can:view,task'])->name('developer-notes.store');
        Route::delete('developer-notes', [TaskController::class, 'deleteDeveloperNote'])->middleware(['permission.type:task.view', 'can:view,task'])->name('developer-notes.delete');
    });

    Route::resource('tasks', TaskController::class)->middleware(['permission.type:task.view'])->only(['index']);
    Route::resource('tasks', TaskController::class)->middleware(['permission.type:task.create'])->only(['create', 'store']);
    Route::resource('tasks', TaskController::class)->middleware(['permission.type:task.delete', 'can:delete,task'])->only(['destroy']);
    Route::get('tasks/kanban-view', [TaskController::class, 'kanbanView'])->middleware(['permission.type:task.view'])->name('tasks.kanban.view');
    Route::get('tasks/dropdown-options', [TaskController::class, 'dropdownOptions'])->name('tasks.dropdown-options');

    // schedule task routes
    Route::prefix('schedule-tasks')->as('schedule-tasks.')->group(function () {
        Route::get('/', [ScheduleTaskController::class, 'index'])->middleware('permission.type:task.view')->name('index');
        Route::post('/', [ScheduleTaskController::class, 'store'])->middleware('permission.type:task.create')->name('store');
        Route::get('{taskSchedule}/edit', [ScheduleTaskController::class, 'edit'])->middleware('permission.type:task.edit')->name('edit');
        Route::put('{taskSchedule}', [ScheduleTaskController::class, 'update'])->middleware('permission.type:task.edit')->name('update');
        Route::patch('{taskSchedule}/toggle-status', [ScheduleTaskController::class, 'toggleStatus'])->middleware('permission.type:task.delete')->name('toggle-status');
        Route::delete('{taskSchedule}', [ScheduleTaskController::class, 'destroy'])->middleware('permission.type:task.delete')->name('destroy');
    });

    // Task status, order change route
    Route::get('/tasks/kanban', [TaskController::class, 'kanbanMode'])->name('tasks.kanbanMode');
    Route::patch('/tasks/transition-status', [TaskController::class, 'transitionStatus'])->name('tasks.transition-status');

    // Task request routes
    Route::post('tasks/request', [TaskController::class, 'store'])->name('tasks.request.store');
    Route::get('tasks/requests', [TaskRequestController::class, 'index'])->name('tasks.requests.index');
    Route::post('tasks/requests/bulk/{action}', [TaskRequestController::class, 'handleBulkAction'])->whereIn('action', ['approve', 'reject'])->name('tasks.requests.bulk-action');
    Route::post('tasks/{task}/requests/{action}', [TaskRequestController::class, 'handleAction'])->whereIn('action', ['approve', 'reject'])->name('tasks.requests.action');
    Route::delete('tasks/{task}/requests', [TaskRequestController::class, 'destroy'])->name('tasks.requests.destroy');

    // Task time log change request routes
    Route::prefix('tasks/time-logs/change-requests')->as('tasks.time-log-change-requests.')->group(function () {
        Route::post('/', [TaskTimeLogChangeRequestController::class, 'store'])->name('store');
        Route::patch('{changeRequest}', [TaskTimeLogChangeRequestController::class, 'update'])->name('update');
        Route::get('/', [TaskTimeLogChangeRequestController::class, 'index'])->name('index');
        Route::post('bulk/{action}', [TaskTimeLogChangeRequestController::class, 'handleBulkAction'])->middleware(['permission.type:task_time_log_change_request.approve_reject'])->whereIn('action', ['approve', 'reject'])->name('bulk-action');
        Route::post('{changeRequest}/{action}', [TaskTimeLogChangeRequestController::class, 'handleAction'])->middleware(['permission.type:task_time_log_change_request.approve_reject'])->whereIn('action', ['approve', 'reject'])->name('action');
        Route::post('{changeRequest}/cancel', [TaskTimeLogChangeRequestController::class, 'cancel'])->middleware(['permission.type:task_time_log_change_request.cancel'])->name('cancel');
    });

    // Handoff Request routes
    Route::prefix('handoff-requests')->as('handoff_requests.')->group(function () {
        Route::get('/', [HandoffController::class, 'index'])->name('index');
        Route::post('/', [HandoffController::class, 'store'])->middleware(['permission.type:handoff_request.create'])->name('store');
        Route::match(['put', 'patch'], '{handoff_request}', [HandoffController::class, 'update'])->name('update');
        Route::patch('{handoff_request}/assign', [HandoffController::class, 'assign'])->middleware(['permission.type:task.create'])->name('assign');
        Route::patch('{handoff_request}/noted', [HandoffController::class, 'noted'])->middleware(['permission.type:handoff_request.note'])->name('note');
    });

    // Break Request routes
    Route::get('/break-work-requests', [BreakRequestController::class, 'index'])->name('break-requests.index');
    Route::post('/break-work-requests', [BreakRequestController::class, 'store'])->name('break-work-requests.store');
    Route::match(['put', 'patch'], '/break-work-requests/{breakWorkRequest}', [BreakRequestController::class, 'update'])->name('break-work-requests.update');
    Route::post('/break-work-requests/bulk/{action}', [BreakRequestController::class, 'handleBulkAction'])->middleware(['permission.type:break_request.approve_reject'])->whereIn('action', ['approve', 'reject'])->name('break-requests.bulk-action');
    Route::post('/break-work-requests/{breakWorkRequest}/{action}', [BreakRequestController::class, 'handleAction'])->middleware(['permission.type:break_request.approve_reject'])->whereIn('action', ['approve', 'reject'])->name('break-requests.action');
    Route::post('/break-work-requests/{breakWorkRequest}/cancel', [BreakRequestController::class, 'cancel'])->middleware(['permission.type:break_request.cancel'])->name('break-requests.cancel');


    // Task Time Extend Request routes
    Route::get('tasks/{task}/extend-time-requests/pending', [TaskTimeExtendController::class, 'pending'])->name('tasks.extend-time-requests.pending');
    Route::post('tasks/{task}/extend-time-requests', [TaskTimeExtendController::class, 'store'])->name('tasks.extend-time-requests.store');

    Route::prefix('task-time-extend-requests')->group(function () {
        Route::get('/', [TaskTimeExtendController::class, 'index'])->name('tasks.extend-time-requests.index');
        Route::get('{extendTimeRequest}', [TaskTimeExtendController::class, 'show'])->name('tasks.extend-time-requests.show');
        Route::post('{extendTimeRequest}/approve', [TaskTimeExtendController::class, 'approve'])->middleware('permission.type:task_time_extend_request.approve_reject')->name('tasks.extend-time-requests.approve');
        Route::post('{extendTimeRequest}/reject', [TaskTimeExtendController::class, 'reject'])->middleware('permission.type:task_time_extend_request.approve_reject')->name('tasks.extend-time-requests.reject');
        Route::post('{extendTimeRequest}/cancel', [TaskTimeExtendController::class, 'cancel'])->middleware(['permission.type:task_time_extend_request.cancel'])->name('tasks.extend-time-requests.cancel');
    });

    // Activity Log Route
    Route::prefix('activity-log')->as('activity.')->group(function () {
        Route::get('/', [ActivityLogController::class, 'activityLog'])->middleware('permission.type:activity_log.view')->name('log');
        Route::get('{activity}/details', [ActivityLogController::class, 'details'])->name('log.details');
        Route::delete('bulk-delete', [ActivityLogController::class, 'bulkDelete'])->middleware('permission.type:activity_log.delete')->name('log.bulkDelete');
        Route::delete('{activity}', [ActivityLogController::class, 'destroy'])->middleware('permission.type:activity_log.delete')->name('log.destroy');
    });

    // User hierarchy tree view route
    Route::get('user-tree-view', [UserHierarchyController::class, 'index'])->middleware('permission.type:user.tree_view')->name('user.tree_view');

    Route::prefix('reports')->as('reports.')->group(function () {

        // To get choosed projects by flow in report filters
        Route::get('/projects/by-flow', [ReportController::class, 'getProjectsByFlow'])->middleware('permission.type:reports.project_view')->name('projects.by-flow');

        // PROJECT:: PROJECT REPORT
        Route::get('/projects-report', [ReportController::class, 'project'])->middleware('permission.type:reports.project_view')->name('projects');
        Route::get('/projects/filter-projects', [ReportController::class, 'projectFilterProjects'])->middleware('permission.type:reports.project_view')->name('project.filter_projects');
        Route::get('/project/export', [ReportController::class, 'projectExport'])->middleware('permission.type:reports.project_export')->name('project.export');

        // MILESTONE:: PROJECT REPORT
        Route::get('/milestones-report', [ReportController::class, 'milestone'])->middleware('permission.type:reports.milestone_view')->name('milestones');
        Route::get('/milestones/filter-projects', [ReportController::class, 'milestoneFilterProjects'])->middleware('permission.type:reports.milestone_view')->name('milestone.filter_projects');
        Route::get('/milestones/export', [ReportController::class, 'milestoneExport'])->middleware('permission.type:reports.milestone_export')->name('milestone.export');

        // SPRINT:: PROJECT REPORT
        Route::get('/sprints-report', [ReportController::class, 'sprint'])->middleware('permission.type:reports.sprint_view')->name('sprints');
        Route::get('/sprints/filter-projects', [ReportController::class, 'sprintFilterProjects'])->middleware('permission.type:reports.sprint_view')->name('sprint.filter_projects');
        Route::get('/sprints/export', [ReportController::class, 'sprintExport'])->middleware('permission.type:reports.sprint_export')->name('sprint.export');

        // TASK:: PROJECT REPORT
        Route::get('/tasks-report', [ReportController::class, 'taskReport'])->middleware('permission.type:reports.task_view')->name('tasks');
        Route::get('/tasks/filter-projects', [ReportController::class, 'taskFilterProjects'])->middleware('permission.type:reports.task_view')->name('task.filter_projects');
        Route::get('/tasks/export', [ReportController::class, 'taskReportExport'])->middleware('permission.type:reports.task_export')->name('task.export');

        // COMMON REPORT FILTER OPTIONS
        Route::get('/filters/projects', [ReportController::class, 'filterProjects'])->name('filters.projects');
        Route::get('/filters/milestones', [ReportController::class, 'filterMilestones'])->name('filters.milestones');
        Route::get('/filters/sprints', [ReportController::class, 'filterSprints'])->name('filters.sprints');

        // TIME TRACKING::PERFORMANCE REPORT
        Route::get('/time-tracking-report', [ReportController::class, 'timeTracking'])->middleware('permission.type:reports.time_tracking_view')->name('time_tracking');
        Route::get('/time-tracking/filter-projects', [ReportController::class, 'timeTrackingFilterProjects'])->middleware('permission.type:reports.time_tracking_view')->name('time_tracking.filter_projects');
        Route::get('/time-tracking/export', [ReportController::class, 'timeTrackingExport'])->middleware('permission.type:reports.time_tracking_export')->name('time_tracking.export');

        // BREAK WORK::PERFORMANCE REPORT
        Route::get('/break-work-report', [ReportController::class, 'breakWork'])->middleware('permission.type:reports.break_work_view')->name('break_work');
        Route::get('/break-work/export', [ReportController::class, 'breakWorkExport'])->middleware('permission.type:reports.break_work_export')->name('break_work.export');

        // DAILY TIME::PERFORMANCE REPORT
        Route::get('/daily-time-report', [ReportController::class, 'dailyTime'])->middleware('permission.type:reports.daily_time_view')->name('daily_time');
        Route::get('/daily-time/export', [ReportController::class, 'dailyTimeExport'])->middleware('permission.type:reports.daily_time_export')->name('daily_time.export');

        // PRODUCTIVITY::PERFORMANCE REPORT
        Route::get('/productivity-report', [ReportController::class, 'productivity'])->middleware('permission.type:reports.productivity_view')->name('productivity');
        Route::get('/productivity/filter-projects', [ReportController::class, 'productivityFilterProjects'])->middleware('permission.type:reports.productivity_view')->name('productivity.filter_projects');
        Route::get('/productivity/export', [ReportController::class, 'productivityExport'])->middleware('permission.type:reports.productivity_export')->name('productivity.export');

        // LEAVE BALANCE::LEAVE REPORT
        Route::get('/leave-balance', [LeaveReportController::class, 'leaveBalance'])->middleware('permission.type:reports.leave_balance_view')->name('leave_balance');
        Route::get('/leave-balance/export', [LeaveReportController::class, 'leaveBalanceExport'])->middleware('permission.type:reports.leave_balance_export')->name('leave_balance.export');
    });

    // User login activity routes
    Route::get('user-login-activity', [UserLoginActivityController::class, 'index'])->name('user.login.activity');

    // Appraisal routes
    Route::prefix('appraisal')->as('appraisal.')->group(function () {
        Route::get('/', [AppraisalController::class, 'index'])->middleware('permission.type:appraisal.view')->name('index');
        Route::get('/assignment-data', [AppraisalController::class, 'assignmentData'])->middleware('permission.type:appraisal.view')->name('assignment-data');
        Route::post('/assign', [AppraisalController::class, 'assign'])->middleware('permission.type:appraisal.create')->name('assign');
        Route::post('/assign-reviewers', [AppraisalController::class, 'assignReviewers'])->middleware('permission.type:appraisal.create')->name('assign-reviewers');
        Route::post('/publish', [AppraisalController::class, 'publish'])->middleware('permission.type:appraisal.create')->name('publish');
        Route::post('/{appraisal}/agree-kpi', [AppraisalController::class, 'agreeKpi'])->middleware('permission.type:appraisal.view')->name('agree-kpi');
        Route::get('/{appraisal}/answer', [AppraisalController::class, 'answerPage'])->middleware('permission.type:appraisal.view')->name('answer');
        Route::get('/{appraisal}/answer-form', [AppraisalController::class, 'answerForm'])->middleware('permission.type:appraisal.view')->name('answer-form');
        Route::post('/{appraisal}/submit-answers', [AppraisalController::class, 'submitAnswers'])->middleware('permission.type:appraisal.view')->name('submit-answers');
        Route::post('/{appraisal}/save-draft', [AppraisalController::class, 'saveDraft'])->middleware('permission.type:appraisal.view')->name('save-draft');
        Route::post('/{appraisal}/acknowledge-review', [AppraisalController::class, 'acknowledgeReview'])->middleware('permission.type:appraisal.view')->name('acknowledge-review');
        Route::post('/{appraisal}/comment', [AppraisalController::class, 'saveComment'])->middleware('permission.type:appraisal.view')->name('save-comment');
        Route::get('/{appraisal}/manage-reviewers', [AppraisalController::class, 'manageReviewersData'])->middleware('permission.type:appraisal.create')->name('manage-reviewers.data');
        Route::post('/{appraisal}/reviewers/add', [AppraisalController::class, 'addReviewer'])->middleware('permission.type:appraisal.create')->name('manage-reviewers.add');
        Route::post('/{appraisal}/reviewers/{reviewer}/change', [AppraisalController::class, 'changeReviewer'])->middleware('permission.type:appraisal.create')->name('manage-reviewers.change');
        Route::delete('/{appraisal}/reviewers/{reviewer}', [AppraisalController::class, 'removeReviewer'])->middleware('permission.type:appraisal.create')->name('manage-reviewers.remove');
        Route::get('/{appraisal}', [AppraisalController::class, 'show'])->middleware('permission.type:appraisal.create')->name('show');
        Route::post('/{appraisal}/unpublish', [AppraisalController::class, 'unpublish'])->middleware('permission.type:appraisal.create')->name('unpublish');
    });

    // Broadcast management routes
    Route::prefix('broadcasts')->as('broadcasts.')->group(function () {
        Route::get('/drawer/count', [BroadcastController::class, 'drawerCount'])->name('drawer.count');
        Route::get('/drawer/list', [BroadcastController::class, 'drawerList'])->name('drawer.list');
        Route::get('/drawer/{broadcast}', [BroadcastController::class, 'drawerShow'])->name('drawer.show');
        Route::get('/drawer/{broadcast}/attachments/{attachment}/download', [BroadcastController::class, 'downloadDrawerAttachment'])->name('drawer.attachments.download');

        Route::get('/', [BroadcastController::class, 'index'])->middleware('permission.type:broadcast.view')->name('index');
        Route::get('/create', [BroadcastController::class, 'create'])->middleware('permission.type:broadcast.create')->name('create');
        Route::post('/', [BroadcastController::class, 'store'])->middleware('permission.type:broadcast.create')->name('store');
        Route::patch('/{broadcast}/status', [BroadcastController::class, 'updateStatus'])->middleware('permission.type:broadcast.status_change')->name('status');
        Route::delete('/{broadcast}/attachments/{attachment}', [BroadcastController::class, 'deleteAttachment'])->middleware('permission.type:broadcast.edit')->name('attachments.destroy');
        Route::get('/{broadcast}/attachments/{attachment}/download', [BroadcastController::class, 'downloadAttachment'])->middleware('permission.type:broadcast.view')->name('attachments.download');
        Route::get('/{broadcast}/edit', [BroadcastController::class, 'edit'])->middleware('permission.type:broadcast.edit')->name('edit');
        Route::put('/{broadcast}', [BroadcastController::class, 'update'])->middleware('permission.type:broadcast.edit')->name('update');
        Route::delete('/{broadcast}', [BroadcastController::class, 'destroy'])->middleware('permission.type:broadcast.delete')->name('destroy');
        Route::get('/{broadcast}', [BroadcastController::class, 'show'])->middleware('permission.type:broadcast.view')->name('show');
    });

    // Help Center routes
    Route::prefix('help-center')->as('help-center.')->group(function () {
        Route::get('/', [HelpCenterController::class, 'index'])->name('index');
        Route::get('/{article}', [HelpCenterController::class, 'show'])->name('show');
    });

    Route::get('/leave-requests/check-balance', [LeaveRequestController::class, 'checkBalance'])->name('leave-requests.check-balance');

    // User leave details routes
    Route::prefix('users/{user}')->group(function () {
        Route::post('initial-shift/skip', [UserController::class, 'skipInitialShift'])->name('users.initial-shift.skip');
        Route::get('leave-details', [UserController::class, 'leaveDetails'])->name('users.leave-details');
        Route::post('leave-assignment', [UserController::class, 'storeLeaveAssignment'])->name('users.leave-assignment.store');
        Route::put('leave-details/{year}', [UserController::class, 'updateLeaveAssignment'])->name('users.leave-details.update');
        Route::delete('leave-details/{year}', [UserController::class, 'destroyLeaveAssignment'])->name('users.leave-details.destroy');
    });

    Route::prefix('leave-requests')->as('leave-requests.')->group(function () {
        // All leave requests
        Route::get('/', [LeaveRequestController::class, 'index'])->middleware('permission.type:leave_request.view')->name('index');
        Route::get('/create', [LeaveRequestController::class, 'create'])->middleware('permission.type:leave_request.create')->name('create');
        Route::post('/', [LeaveRequestController::class, 'store'])->middleware('permission.type:leave_request.create')->name('store');

        // Pending requests for approval/rejection
        Route::get('/pending', [LeaveRequestController::class, 'pending'])->name('pending');

        // Balance check
        Route::get('/check-balance', [LeaveRequestController::class, 'checkBalance'])->middleware('permission.type:leave_request.view')->name('check-balance');

        Route::get('/{leaveRequest}', [LeaveRequestController::class, 'show'])->middleware('permission.type:leave_request.view')->name('show');
        Route::get('/{leaveRequest}/edit', [LeaveRequestController::class, 'edit'])->middleware('permission.type:leave_request.edit')->name('edit');
        Route::put('/{leaveRequest}', [LeaveRequestController::class, 'update'])->middleware('permission.type:leave_request.edit')->name('update');

        Route::post('/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])->middleware('permission.type:leave_request.approve')->name('approve');
        Route::post('/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])->middleware('permission.type:leave_request.reject')->name('reject');

        Route::post('/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])->middleware('permission.type:leave_request.cancel')->name('cancel');
        Route::get('/{leaveRequest}/approve', [LeaveRequestController::class, 'approveForm'])->middleware('permission.type:leave_request.approve')->name('approve-form');

        // Notify option in leaves
        Route::post('/{leaveRequest}/notify', [LeaveRequestController::class, 'notify'])->middleware('permission.type:leave_request.view')->name('notify');
    });

    Route::prefix('attendance')->as('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->middleware('permission.type:attendance.view')->name('index');
        Route::post('/', [AttendanceController::class, 'store'])->middleware('permission.type:attendance.create')->name('store');
        Route::put('/{attendance}', [AttendanceController::class, 'update'])->middleware('permission.type:attendance.edit')->name('update');
    });

    // Holiday Routes
    Route::patch('/holidays/toggle-status', [HolidayController::class, 'toggleStatus'])->name('holidays.toggleStatus')->middleware('permission.type:user.edit');
    Route::resource('holidays', HolidayController::class)->middleware('permission.type:team.view')->only(['index']);
    Route::resource('holidays', HolidayController::class)->middleware('permission.type:team.create')->only(['create', 'store']);
    Route::resource('holidays', HolidayController::class)->middleware('permission.type:team.edit')->only(['edit', 'update']);
    Route::resource('holidays', HolidayController::class)->middleware('permission.type:team.delete')->only(['destroy']);

    Route::prefix('user-leave-balances')->as('user-leave-balances.')->group(function () {
        Route::get('/import', [UserLeaveBalanceImportController::class, 'create'])->middleware('permission.type:user_leave_balance.import')->name('import');
        Route::post('/import', [UserLeaveBalanceImportController::class, 'store'])->middleware('permission.type:user_leave_balance.import')->name('import.store');
        Route::get('/import/sample', [UserLeaveBalanceImportController::class, 'sample'])->middleware('permission.type:user_leave_balance.import')->name('import.sample');
    });

    // Quick Notes routes
    Route::prefix('quick-notes')->as('quick-notes.')->group(function () {
        Route::get('/drawer', [QuickNoteController::class, 'drawer'])->name('drawer');
        Route::post('/', [QuickNoteController::class, 'store'])->name('store');
        Route::post('/reorder', [QuickNoteController::class, 'reorder'])->name('reorder');
        Route::get('/{quickNote}', [QuickNoteController::class, 'show'])->name('show');
        Route::put('/{quickNote}', [QuickNoteController::class, 'update'])->name('update');
        Route::patch('/{quickNote}', [QuickNoteController::class, 'update']);
        Route::delete('/{quickNote}', [QuickNoteController::class, 'destroy'])->name('destroy');
        Route::patch('/{quickNote}/pin', [QuickNoteController::class, 'togglePin'])->name('pin');
        Route::patch('/{quickNote}/archive', [QuickNoteController::class, 'toggleArchive'])->name('archive');
    });

    Route::prefix('leave-change-requests')
        ->name('leave-change-requests.')
        ->group(function () {
            Route::get('/', [LeaveChangeRequestController::class, 'index'])->name('index');
            Route::get('/create/{leaveRequest}', [LeaveChangeRequestController::class, 'create'])->name('create');
            Route::post('/{leaveRequest}', [LeaveChangeRequestController::class, 'store'])->name('store');
            Route::get('/{leaveChangeRequest}', [LeaveChangeRequestController::class, 'show'])->name('show');
            Route::post('/{leaveChangeRequest}/approve', [LeaveChangeRequestController::class, 'approve'])->name('approve');
            Route::post('/{leaveChangeRequest}/reject', [LeaveChangeRequestController::class, 'reject'])->name('reject');
            Route::post('/{leaveChangeRequest}/cancel', [LeaveChangeRequestController::class, 'cancel'])->name('cancel');
        });

    Route::prefix('leave-cancellation-requests')
        ->name('leave-cancellation-requests.')
        ->controller(LeaveCancellationRequestController::class)
        ->group(function () {
            Route::post('/{leaveRequest}', 'store')->name('store');
            Route::get('/', 'index')->name('index');
            Route::get('/{cancellationRequest}/details', 'show')->name('show');
            Route::post('/{cancellationRequest}/approve', 'approve')->name('approve');
            Route::post('/{cancellationRequest}/reject', 'reject')->name('reject');
            Route::post('/{cancellationRequest}/cancel', 'cancel')->name('cancel');
        });

    // leave cancelation
    Route::prefix('leave-cancellation-requests')->as('leave-cancellation-requests.')->group(function () {
        Route::post('/{leaveRequest}', [LeaveCancellationRequestController::class, 'store'])->name('store');
        Route::get('/', [LeaveCancellationRequestController::class, 'index'])->name('index');
        Route::get('/{cancellationRequest}/details', [LeaveCancellationRequestController::class, 'show'])->name('show');
        Route::post('/{cancellationRequest}/approve', [LeaveCancellationRequestController::class, 'approve'])->name('approve');
        Route::post('/{cancellationRequest}/reject', [LeaveCancellationRequestController::class, 'reject'])->name('reject');
        Route::post('/{cancellationRequest}/cancel', [LeaveCancellationRequestController::class, 'cancel'])->name('cancel');
    });

    // Meeting Management routes
    Route::get('/meetings/calendar-data', [MeetingController::class, 'calendarData'])->middleware('permission.type:meeting.view')->name('meetings.calendar-data');
    Route::get('/meetings/day-meetings', [MeetingController::class, 'dayMeetings'])->middleware('permission.type:meeting.view')->name('meetings.day-meetings');
    Route::get('/meetings/{meeting}/preview', [MeetingController::class, 'preview'])->middleware('permission.type:meeting.view')->name('meetings.preview');
    Route::post('/meetings/{meeting}/minutes', [MeetingController::class, 'updateMinutes'])->middleware('permission.type:meeting.edit')->name('meetings.minutes');
    Route::patch('/meetings/{meeting}/status', [MeetingController::class, 'updateStatus'])->middleware('permission.type:meeting.edit')->name('meetings.status');
    Route::post('/meetings/{meeting}/reschedule', [MeetingController::class, 'reschedule'])->middleware('permission.type:meeting.edit')->name('meetings.reschedule');
    Route::resource('meetings', MeetingController::class)->middleware('permission.type:meeting.view')->only(['index']);
    Route::resource('meetings', MeetingController::class)->middleware('permission.type:meeting.create')->only(['store']);
    Route::resource('meetings', MeetingController::class)->middleware('permission.type:meeting.edit')->only(['edit', 'update']);
    Route::delete('/meetings/{meeting}/attachments/{attachment}', [MeetingController::class, 'deleteAttachment'])->middleware('permission.type:meeting.edit')->name('meetings.attachments.delete');
    Route::resource('meetings', MeetingController::class)->middleware('permission.type:meeting.delete')->only(['destroy']);

    // Ticket Management Routes
    Route::get('tickets', [TicketController::class, 'index'])->middleware('permission.type:ticket.view|ticket.view_all')->name('tickets.index');
    Route::get('tickets/create', [TicketController::class, 'create'])->middleware('permission.type:ticket.create')->name('tickets.create');
    Route::get('tickets/projects/search', [TicketController::class, 'searchProjects'])->middleware('permission.type:ticket.create')->name('tickets.projects.search');
    Route::post('tickets', [TicketController::class, 'store'])->middleware('permission.type:ticket.create')->name('tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->middleware('permission.type:ticket.view|ticket.view_all')->name('tickets.show');
    Route::get('tickets/{ticket}/edit', [TicketController::class, 'edit'])->whereNumber('ticket')->middleware('permission.type:ticket.edit')->name('tickets.edit');
    Route::match(['put', 'patch'], 'tickets/{ticket}', [TicketController::class, 'update'])->whereNumber('ticket')->middleware('permission.type:ticket.edit')->name('tickets.update');
    Route::patch('tickets/{ticket}/status', [TicketController::class, 'updateStatus'])->whereNumber('ticket')->middleware('permission.type:ticket.edit')->name('tickets.status.update');
    Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->whereNumber('ticket')->middleware('permission.type:ticket.reply')->name('tickets.reply');
    Route::post('tickets/{ticket}/tasks', [TicketController::class, 'storeTask'])->whereNumber('ticket')->middleware(['permission.type:ticket.view|ticket.view_all', 'permission.type:task.create'])->name('tickets.tasks.store');
    Route::patch('tickets/{ticket}/mark-as-read', [TicketController::class, 'markAsRead'])->whereNumber('ticket')->middleware('permission.type:ticket.view|ticket.view_all')->name('tickets.mark_as_read');
    Route::get('tickets/{ticket}/attachments/{attachment}/preview', [TicketController::class, 'previewAttachment'])->whereNumber(['ticket', 'attachment'])->middleware('permission.type:ticket.view|ticket.view_all')->name('tickets.attachments.preview');

    /*
    |--------------------------------------------------------------------------
    | Feature Settings
    |--------------------------------------------------------------------------
    */

    Route::prefix('feature-settings')->name('feature-settings.')->group(function () {

        // Password screen
        Route::get('/login', [FeatureSettingsAuthController::class, 'showLogin'])->name('login');

        // Verify management password
        Route::post('/authenticate', [FeatureSettingsAuthController::class, 'authenticate'])->middleware('throttle:5,1')->name('authenticate');

        // Protected management area
        Route::middleware(FeatureSettingsAuth::class)->group(function () {
            Route::get('/', [FeatureUpdateController::class, 'index'])->name('index');
            Route::get('/create', [FeatureUpdateController::class, 'create'])->name('create');
            Route::post('/', [FeatureUpdateController::class, 'store'])->name('store');
            Route::get('/{featureUpdate}/edit', [FeatureUpdateController::class, 'edit'])->name('edit');
            Route::put('/{featureUpdate}', [FeatureUpdateController::class, 'update'])->name('update');
            Route::delete('/{featureUpdate}', [FeatureUpdateController::class, 'destroy'])->name('destroy');
            Route::post('/logout', [FeatureSettingsAuthController::class, 'logout'])->name('logout');
        });
    });

    Route::post('/feature-updates/{featureUpdate}/acknowledge', [FeatureUpdateUserStatusController::class, 'acknowledge'])->name('feature-updates.acknowledge');
    Route::post('/feature-updates/{featureUpdate}/skip', [FeatureUpdateUserStatusController::class, 'skip'])->name('feature-updates.skip');
});

Route::get('api-test', function () {
    dd('test for api');
})->name('api-test');
