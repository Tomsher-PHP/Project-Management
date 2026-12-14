<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectCreateNotificationSettingRequest;
use App\Http\Requests\ProjectNotificationSettingRequest;
use App\Models\Project;
use App\Models\ProjectNotificationDefault;
use App\Models\ProjectNotificationPreference;
use App\Models\ProjectNotificationSetting;
use App\Models\ProjectNotificationSettingUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProjectNotificationSettingController extends Controller
{
    protected string $pageTitle;

    public function __construct()
    {
        $this->pageTitle = 'Project Notifications';
        view()->share(['pageTitle' => $this->pageTitle]);
    }

    public function index()
    {
        $setting = ProjectNotificationSetting::with(['days', 'users', 'recipients'])
            ->where('notification_type', ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON)
            ->first();

        if (!$setting) {
            $setting = new ProjectNotificationSetting([
                'notification_type' => ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON,
                'is_enabled' => true,
            ]);
            $selectedUsers = [];
            $selectedEmails = '';
            $selectedDays = [3];
        } else {
            $selectedUsers = $setting->users->pluck('id')->toArray();
            $emailsList = $setting->recipients()
                ->whereNotNull('email')
                ->pluck('email')
                ->toArray();
            $selectedEmails = implode("\n", $emailsList);
            $selectedDays = $setting->days->pluck('days_before')->sortDesc()->values()->toArray();
        }

        $users = User::active()->get();

        // Load project notification defaults for display
        $timelineDefaults = ProjectNotificationDefault::where('setting_key', ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON)->get();

        // Load Project Create Notification setting
        $projectCreateSetting = ProjectNotificationSetting::with(['recipients'])
            ->where('notification_type', ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED)
            ->first();

        if (!$projectCreateSetting) {
            $projectCreateSetting = new ProjectNotificationSetting([
                'notification_type' => ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED,
                'is_enabled' => true,
            ]);
            $projectCreateToUsers = [];
            $projectCreateToEmails = '';
            $projectCreateCcUsers = [];
            $projectCreateCcEmails = '';
        } else {
            $projectCreateToUsers = $projectCreateSetting->recipients
                ->where('recipient_type', ProjectNotificationSettingUser::RECIPIENT_TYPE_TO)
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->values()
                ->toArray();
            $projectCreateToEmails = implode("\n", $projectCreateSetting->recipients
                ->where('recipient_type', ProjectNotificationSettingUser::RECIPIENT_TYPE_TO)
                ->whereNotNull('email')
                ->pluck('email')
                ->toArray());
            $projectCreateCcUsers = $projectCreateSetting->recipients
                ->where('recipient_type', ProjectNotificationSettingUser::RECIPIENT_TYPE_CC)
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->values()
                ->toArray();
            $projectCreateCcEmails = implode("\n", $projectCreateSetting->recipients
                ->where('recipient_type', ProjectNotificationSettingUser::RECIPIENT_TYPE_CC)
                ->whereNotNull('email')
                ->pluck('email')
                ->toArray());
        }

        return view('settings.project-notifications.index', [
            'setting' => $setting,
            'users' => $users,
            'selectedUsers' => $selectedUsers,
            'selectedEmails' => $selectedEmails,
            'selectedDays' => $selectedDays,
            'timelineDefaults' => $timelineDefaults,
            'projectCreateSetting' => $projectCreateSetting,
            'projectCreateToUsers' => $projectCreateToUsers,
            'projectCreateToEmails' => $projectCreateToEmails,
            'projectCreateCcUsers' => $projectCreateCcUsers,
            'projectCreateCcEmails' => $projectCreateCcEmails,
            'currentTab' => 'notifications',
            'createPermission' => 'project_settings.create',
            'editPermission' => 'project_settings.edit',
        ]);
    }

    public function store(ProjectNotificationSettingRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $request) {
            $setting = ProjectNotificationSetting::create([
                'notification_type' => ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON,
                'is_enabled' => $data['is_enabled'],
                'created_by' => auth()->id(),
            ]);

            $this->syncDays($setting, $data['days_before'] ?? []);
            $this->syncRecipients($setting, $data['user_ids'] ?? [], $data['emails'] ?? []);
            $this->syncDefaults($request->input('defaults', []));

            if (!empty($data['apply_to_existing_projects'])) {
                $this->applyDefaultsToExistingProjects();
            }
        });

        return redirect()->route('settings.project-notifications.index')
            ->with('success', 'Notification settings created successfully.');
    }

    public function update(ProjectNotificationSettingRequest $request, ProjectNotificationSetting $project_notification)
    {
        // Ensure that the setting model being updated belongs to the timeline notification type
        if ($project_notification->notification_type !== ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON) {
            abort(404);
        }

        $data = $request->validated();

        DB::transaction(function () use ($project_notification, $data, $request) {
            $project_notification->update([
                'is_enabled' => $data['is_enabled'],
            ]);

            $this->syncDays($project_notification, $data['days_before'] ?? []);
            $this->syncRecipients($project_notification, $data['user_ids'] ?? [], $data['emails'] ?? []);
            $this->syncDefaults($request->input('defaults', []));

            if (!empty($data['apply_to_existing_projects'])) {
                $this->applyDefaultsToExistingProjects();
            }
        });

        return redirect()->route('settings.project-notifications.index')
            ->with('success', 'Notification settings updated successfully.');
    }

    public function storeProjectCreate(ProjectCreateNotificationSettingRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            $setting = ProjectNotificationSetting::create([
                'notification_type' => ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED,
                'is_enabled' => $data['is_enabled'],
                'created_by' => auth()->id(),
            ]);

            $this->syncTypedRecipients($setting, $data['to_user_ids'] ?? [], $data['to_emails'] ?? [], ProjectNotificationSettingUser::RECIPIENT_TYPE_TO);
            $this->syncTypedRecipients($setting, $data['cc_user_ids'] ?? [], $data['cc_emails'] ?? [], ProjectNotificationSettingUser::RECIPIENT_TYPE_CC);
        });

        return redirect()->route('settings.project-notifications.index')
            ->with('success', 'Project create notification settings created successfully.');
    }

    public function updateProjectCreate(ProjectCreateNotificationSettingRequest $request, ProjectNotificationSetting $project_notification)
    {
        if ($project_notification->notification_type !== ProjectNotificationSetting::NOTIFICATION_TYPE_PROJECT_CREATED) {
            abort(404);
        }

        $data = $request->validated();

        DB::transaction(function () use ($project_notification, $data) {
            $project_notification->update([
                'is_enabled' => $data['is_enabled'],
            ]);

            $this->syncTypedRecipients($project_notification, $data['to_user_ids'] ?? [], $data['to_emails'] ?? [], ProjectNotificationSettingUser::RECIPIENT_TYPE_TO);
            $this->syncTypedRecipients($project_notification, $data['cc_user_ids'] ?? [], $data['cc_emails'] ?? [], ProjectNotificationSettingUser::RECIPIENT_TYPE_CC);
        });

        return redirect()->route('settings.project-notifications.index')
            ->with('success', 'Project create notification settings updated successfully.');
    }

    /**
     * Synchronize Project Notification Defaults for agile and linear flows.
     */
    protected function syncDefaults(array $defaults): void
    {
        if (empty($defaults)) {
            return;
        }

        $timelineKey = ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON;

        foreach (['agile', 'linear'] as $flow) {
            if (array_key_exists($flow, $defaults)) {
                $isEnabled = filter_var($defaults[$flow], FILTER_VALIDATE_BOOLEAN);

                $record = ProjectNotificationDefault::where('setting_key', $timelineKey)
                    ->where('conditions->project_flow', $flow)
                    ->first();

                if ($record) {
                    $record->update([
                        'setting_value' => ['is_enabled' => $isEnabled],
                    ]);
                } else {
                    ProjectNotificationDefault::create([
                        'setting_key' => $timelineKey,
                        'conditions' => ['project_flow' => $flow],
                        'setting_value' => ['is_enabled' => $isEnabled],
                    ]);
                }
            }
        }
    }

    /**
     * Apply timeline ending soon notification defaults to all existing projects.
     */
    protected function applyDefaultsToExistingProjects(): void
    {
        $timelineKey = ProjectNotificationSetting::NOTIFICATION_TYPE_TIMELINE_ENDING_SOON;

        $timelineDefaults = ProjectNotificationDefault::where('setting_key', $timelineKey)->get();

        $agileDefault = $timelineDefaults->first(fn($d) => ($d->conditions['project_flow'] ?? null) === 'agile');
        $linearDefault = $timelineDefaults->first(fn($d) => ($d->conditions['project_flow'] ?? null) === 'linear');

        $agileEnabled = !empty($agileDefault->setting_value['is_enabled']);
        $linearEnabled = !empty($linearDefault->setting_value['is_enabled']);

        // Update or create preferences for all projects according to their flow
        $projects = Project::all(['id', 'project_flow']);

        foreach ($projects as $project) {
            $isEnabled = ($project->project_flow === 'linear') ? $linearEnabled : $agileEnabled;

            ProjectNotificationPreference::updateOrCreate(
                [
                    'project_id' => $project->id,
                    'notification_type' => $timelineKey,
                ],
                [
                    'is_enabled' => $isEnabled,
                ]
            );
        }
    }

    /**
     * Synchronize reminder intervals in project_notification_setting_days safely within transaction.
     */
    protected function syncDays(ProjectNotificationSetting $setting, array $days): void
    {
        $normalizedDays = [];
        foreach ($days as $day) {
            $intDay = (int) $day;
            if ($intDay >= 0 && !in_array($intDay, $normalizedDays, true)) {
                $normalizedDays[] = $intDay;
            }
        }

        // Fetch existing day rows
        $existingRows = $setting->days()->get();

        // Delete day rows not in submitted list
        foreach ($existingRows as $row) {
            if (!in_array($row->days_before, $normalizedDays, true)) {
                $row->delete();
            }
        }

        $storedDays = $existingRows->pluck('days_before')->toArray();

        // Create new entries
        foreach ($normalizedDays as $day) {
            if (!in_array($day, $storedDays, true)) {
                $setting->days()->create([
                    'days_before' => $day,
                ]);
            }
        }
    }

    /**
     * Synchronize PMS user recipients and external email recipients safely within transaction.
     */
    protected function syncRecipients(ProjectNotificationSetting $setting, array $userIds, array $emails): void
    {
        // 1. Sync PMS users using the existing belongsToMany relationship
        $setting->users()->sync($userIds);

        // 2. Synchronize external email recipients
        // Normalize submitted email list to lowercase trimmed values, unique
        $normalizedEmails = [];
        foreach ($emails as $email) {
            $cleanEmail = strtolower(trim((string) $email));
            if ($cleanEmail !== '' && !in_array($cleanEmail, $normalizedEmails, true)) {
                $normalizedEmails[] = $cleanEmail;
            }
        }

        // Fetch existing email recipient rows for this setting
        $existingEmailRows = $setting->recipients()->whereNotNull('email')->get();

        // Delete email rows that are no longer in the submitted list
        foreach ($existingEmailRows as $row) {
            if (!in_array(strtolower(trim($row->email)), $normalizedEmails, true)) {
                $row->delete();
            }
        }

        // Existing emails that are already stored
        $storedEmails = $existingEmailRows->pluck('email')->map(fn($e) => strtolower(trim($e)))->toArray();

        // Insert new email recipient rows that don't already exist
        foreach ($normalizedEmails as $email) {
            if (!in_array($email, $storedEmails, true)) {
                $setting->recipients()->create([
                    'user_id' => null,
                    'email' => $email,
                ]);
            }
        }
    }

    /**
     * Synchronize internal users and external email recipients for a specific recipient type ('to' or 'cc').
     */
    protected function syncTypedRecipients(ProjectNotificationSetting $setting, array $userIds, array $emails, string $recipientType): void
    {
        $normalizedUserIds = array_values(array_unique(array_map('intval', array_filter($userIds, fn($id) => $id !== null && $id !== ''))));

        $existingUserRows = $setting->recipients()
            ->where('recipient_type', $recipientType)
            ->whereNotNull('user_id')
            ->get();

        foreach ($existingUserRows as $row) {
            if (!in_array((int) $row->user_id, $normalizedUserIds, true)) {
                $row->delete();
            }
        }

        $storedUserIds = $existingUserRows->pluck('user_id')->map(fn($id) => (int) $id)->toArray();

        foreach ($normalizedUserIds as $userId) {
            if (!in_array($userId, $storedUserIds, true)) {
                $setting->recipients()->create([
                    'user_id' => $userId,
                    'email' => null,
                    'recipient_type' => $recipientType,
                ]);
            }
        }

        $normalizedEmails = [];
        foreach ($emails as $email) {
            $cleanEmail = strtolower(trim((string) $email));
            if ($cleanEmail !== '' && !in_array($cleanEmail, $normalizedEmails, true)) {
                $normalizedEmails[] = $cleanEmail;
            }
        }

        $existingEmailRows = $setting->recipients()
            ->where('recipient_type', $recipientType)
            ->whereNotNull('email')
            ->get();

        foreach ($existingEmailRows as $row) {
            if (!in_array(strtolower(trim($row->email)), $normalizedEmails, true)) {
                $row->delete();
            }
        }

        $storedEmails = $existingEmailRows->pluck('email')->map(fn($e) => strtolower(trim($e)))->toArray();

        foreach ($normalizedEmails as $email) {
            if (!in_array($email, $storedEmails, true)) {
                $setting->recipients()->create([
                    'user_id' => null,
                    'email' => $email,
                    'recipient_type' => $recipientType,
                ]);
            }
        }
    }
}
