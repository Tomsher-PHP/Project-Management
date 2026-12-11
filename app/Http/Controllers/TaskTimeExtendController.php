<?php

namespace App\Http\Controllers;

use App\Http\Requests\TaskTimeExtendApproveRequest;
use App\Http\Requests\TaskTimeExtendRejectRequest;
use App\Http\Requests\TaskTimeExtendStoreRequest;
use App\Models\Task;
use App\Models\TaskExtendTimeRequest;
use App\Models\TaskTimeLog;
use App\Services\TaskTimeExtendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TaskTimeExtendController extends Controller
{
    protected $service;
    protected string $pageTitle;
    protected string $subTitle;

    public function __construct(TaskTimeExtendService $service)
    {
        $this->service = $service;
        $this->pageTitle = 'Task Time Extend Requests';
        view()->share(['pageTitle' => $this->pageTitle]);
    }

    public function index(Request $request)
    {
        $perPage = (int) $request->input('per_page', config('constants.per_page_count'));
        $selectedStatus = in_array($request->input('request_status'), ['pending', 'approved', 'rejected'], true)
            ? $request->input('request_status')
            : 'pending';

        $filterOptions = $this->service->getFilterOptions($request->user());

        return view('requests.task-time-extend-request.index', [
            'extendRequests' => $this->service->getRequests(
                $request->user(),
                $perPage,
                $selectedStatus,
                $request->all()
            ),
            'users' => $filterOptions['users'],
            'projects' => $filterOptions['projects'],
            'selectedStatus' => $selectedStatus,
            'perPage' => $perPage,
        ]);
    }

    public function show(TaskExtendTimeRequest $extendTimeRequest): JsonResponse
    {
        $extendTimeRequest->loadMissing(['task.project', 'user']);

        return response()->json([
            'status' => true,
            'data' => [
                'project_name' => $extendTimeRequest->task?->project?->name ?? '--',
                'task_name' => $extendTimeRequest->task?->name ?? '--',
                'user_name' => $extendTimeRequest->user?->name ?? '--',
                'current_estimate_formatted' => $extendTimeRequest->estimated_time_formatted,
                'user_requested_time_formatted' => $extendTimeRequest->user_requested_time_formatted,
                'new_estimated_time_minutes' => (int) (($extendTimeRequest->user_requested_time_seconds ?? $extendTimeRequest->new_estimated_time_seconds) / 60),
                'reason' => $extendTimeRequest->reason ?? '--',
            ]
        ]);
    }

    public function approve(TaskTimeExtendApproveRequest $request, TaskExtendTimeRequest $extendTimeRequest)
    {
        $this->service->approve($request->user(), $extendTimeRequest, (int) $request->validated('new_estimated_time_minutes'));

        $message = 'Task time extend request approved successfully.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('tasks.extend-time-requests.index')
            ->with('success', $message);
    }

    public function reject(TaskTimeExtendRejectRequest $request, TaskExtendTimeRequest $extendTimeRequest)
    {
        $this->service->reject($request->user(), $extendTimeRequest, $request->validated('reason'));

        $message = 'Task time extend request rejected successfully.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('tasks.extend-time-requests.index')
            ->with('success', $message);
    }

    public function store(TaskTimeExtendStoreRequest $request, Task $task): JsonResponse
    {
        // Check if current user is assignee
        if (!$this->service->canRequestEstimate($task)) {
            return response()->json([
                'status' => false,
                'message' => 'You cannot request an estimate change for this task.',
            ], 403);
        }

        $validated = $request->validated();

        $existingRequest = TaskExtendTimeRequest::where('task_id', $task->id)
            ->latest('id')
            ->first();

        if ($existingRequest && $existingRequest->status === 'pending') {
            $this->service->updateRequest($existingRequest, $validated);
            $message = 'Estimate change request updated successfully.';
        } else {
            $this->service->createRequest($task, $validated);
            $message = 'Estimate change request submitted successfully.';
        }

        return response()->json([
            'status' => true,
            'message' => $message,
        ]);
    }

    public function pending(Task $task): JsonResponse
    {
        // Check if current user is assignee
        if ((int) Auth::id() !== (int) $task->current_assignee_id) {
            return response()->json([
                'status' => false,
                'message' => 'Only the task assignee can request an estimate change.',
            ], 403);
        }

        $completedWorkedSeconds = (int) TaskTimeLog::query()
            ->where('task_id', $task->id)
            ->where('is_running', false)
            ->sum('duration_seconds');

        $runningWorkedSeconds = (int) TaskTimeLog::query()
            ->where('task_id', $task->id)
            ->where('is_running', true)
            ->whereNotNull('started_at')
            ->get(['started_at'])
            ->sum(fn (TaskTimeLog $log) => max(0, (int) $log->started_at->diffInSeconds(now())));

        $workedSeconds = $completedWorkedSeconds + $runningWorkedSeconds;
        $workedTimeFormatted = formatSecondsToHoursMinutes($workedSeconds);

        // Find any existing request, regardless of status.
        $existingRequest = TaskExtendTimeRequest::where('task_id', $task->id)
            ->latest('id')
            ->first();

        if ($existingRequest) {
            return response()->json([
                'status' => true,
                'worked_time_seconds' => $workedSeconds,
                'worked_time_formatted' => $workedTimeFormatted,
                'data' => [
                    'id' => $existingRequest->id,
                    'new_estimated_time_minutes' => (int) (($existingRequest->user_requested_time_seconds ?? $existingRequest->new_estimated_time_seconds) / 60),
                    'reason' => $existingRequest->reason,
                    'request_status' => $existingRequest->status,
                    'rejection_reason' => $existingRequest->rejection_reason,
                    'message' => $existingRequest->status === 'pending'
                        ? 'Edit pending estimate change request.'
                        : 'Only one extend time request is allowed per task.',
                ],
            ]);
        }

        return response()->json([
            'status' => true,
            'worked_time_seconds' => $workedSeconds,
            'worked_time_formatted' => $workedTimeFormatted,
            'data' => null,
        ]);
    }

    /**
     * Cancel a pending task time extension request.
     */
    public function cancel(
        Request $request,
        TaskExtendTimeRequest $extendTimeRequest
    ): RedirectResponse {
        $authUser = auth()->user();

        if ((int) $extendTimeRequest->user_id !== (int) $authUser->id) {
            abort(403);
        }

        if (!$extendTimeRequest->isPending()) {
            return redirect()
                ->back()
                ->with(
                    'error',
                    'Only pending task time extension requests can be cancelled.'
                );
        }

        $validated = $request->validate([
            'cancellation_reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ]);

        $extendTimeRequest->update([
            'status' => TaskExtendTimeRequest::STATUS_CANCELLED,
            'cancelled_by' => $authUser->id,
            'cancelled_at' => now(),
            'cancellation_reason' => $validated['cancellation_reason'],
        ]);

        return redirect()
            ->back()
            ->with(
                'success',
                'Task time extension request cancelled successfully.'
            );
    }
}
