<?php

namespace App\Providers;

use App\Models\Configuration;
use App\Models\ProjectSprint;
use App\Models\Task;
use App\Models\User;
use App\Models\UserGeneralSetting;
use App\Models\TaskTimeLog;
use App\Notifications\Channels\DatabaseChannel as AppDatabaseChannel;
use App\Observers\ProjectSprintObserver;
use App\Observers\TaskObserver;
use App\Observers\TaskTimeLogObserver;
use App\Models\Appraisal;
use App\Models\Customer;
use App\Models\Industry;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectStatus;
use App\Observers\DataSyncOutboundObserver;
use App\Policies\AppraisalPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\TaskPolicy;
use App\Policies\UserPolicy;
use App\View\Composers\SidebarComposer;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Events\NotificationFailed;
use App\Notifications\ProjectNotification;
use App\Models\ProjectNotificationLog;
use App\Models\ServiceType;
use App\Models\Technology;
use App\Models\ProjectTimeline;
use App\Observers\ProjectTimelineSmoObserver;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $notificationManager = $this->app->make(ChannelManager::class);
        $notificationManager->extend('database', fn($app) => $app->make(AppDatabaseChannel::class));
        $notificationManager->forgetDrivers();

        ProjectTimeline::observe(ProjectTimelineSmoObserver::class);

        \Illuminate\Support\Facades\RateLimiter::for('api-client', function (\Illuminate\Http\Request $request) {
            /** @var \App\Models\ApiClient|null $client */
            $client = $request->attributes->get('api_client');

            $key = $client ? 'api-client:' . $client->id : 'api-client-ip:' . $request->ip();

            return \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by($key)->response(function (\Illuminate\Http\Request $request, array $headers) {
                return response()->json([
                    'success' => false,
                    'message' => 'Too Many Requests.',
                ], 429, $headers);
            });
        });

        \Illuminate\Support\Facades\RateLimiter::for('customer-portal-login', function (\Illuminate\Http\Request $request) {
            $maxAttempts = (int) config('customer_portal.authentication.max_login_attempts', 5);
            $decaySeconds = (int) config('customer_portal.authentication.login_decay_seconds', 60);

            // IP-level ceiling to protect against credential spraying across multiple usernames.
            return \Illuminate\Cache\RateLimiting\Limit::perMinutes(
                max(1, (int) ceil($decaySeconds / 60)),
                $maxAttempts * 3
            )->by('customer-portal-ip:' . $request->ip());
        });

        \Illuminate\Support\Facades\RateLimiter::for('customer-portal-forgot-password', function (\Illuminate\Http\Request $request) {
            $maxPerHour = (int) config('customer_portal.password_reset.max_requests_per_hour', 5);

            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinute($maxPerHour * 2)
                    ->by('customer-portal-forgot-ip-min:' . $request->ip()),
                \Illuminate\Cache\RateLimiting\Limit::perHour($maxPerHour * 4)
                    ->by('customer-portal-forgot-ip-hr:' . $request->ip()),
            ];
        });

        \Illuminate\Support\Facades\RateLimiter::for('customer-portal-otp-verify', function (\Illuminate\Http\Request $request) {
            $maxAttempts = (int) config('customer_portal.password_reset.max_verification_attempts', 5);
            $challengeToken = $request->hasSession()
                ? (string) data_get($request->session()->get(\App\Services\CustomerPortal\Auth\CustomerOtpService::SESSION_CHALLENGE_KEY), 'token', '')
                : '';
            $contextKey = $challengeToken !== '' ? sha1($challengeToken) : 'no-ctx';

            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinutes(5, $maxAttempts * 3)
                    ->by('customer-portal-otp-verify-ip:' . $request->ip()),
                \Illuminate\Cache\RateLimiting\Limit::perMinutes(5, $maxAttempts * 2)
                    ->by('customer-portal-otp-verify-ctx:' . $contextKey),
            ];
        });

        \Illuminate\Support\Facades\RateLimiter::for('customer-portal-password-reset', function (\Illuminate\Http\Request $request) {
            $authToken = $request->hasSession()
                ? (string) data_get($request->session()->get(\App\Services\CustomerPortal\Auth\CustomerOtpService::SESSION_AUTHORIZATION_KEY), 'token', '')
                : '';
            $contextKey = $authToken !== '' ? sha1($authToken) : 'no-auth-ctx';

            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 10)
                    ->by('customer-portal-password-reset-ip:' . $request->ip()),
                \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 5)
                    ->by('customer-portal-password-reset-ctx:' . $contextKey),
            ];
        });

        \Illuminate\Support\Facades\RateLimiter::for('customer-portal-ticket-create', function (\Illuminate\Http\Request $request) {
            $guard = (string) config('customer_portal.authentication.guard', 'customer');
            $customerId = \Illuminate\Support\Facades\Auth::guard($guard)->id();

            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)
                ->by('customer-portal-ticket-create:' . ($customerId ?: $request->ip()));
        });

        $dateFormat = config('constants.date_format');
        $timeFormat = config('constants.time_format');
        $timezone = config('constants.timezone');
        $companyWebsite = null;
        $emailSuffix = '@gmail.com';
        $companyCurrency = config('constants.currency');

        try {
            if (Schema::hasTable('configurations')) {
                $selectColumns = ['date_format', 'time_format', 'timezone'];

                if (Schema::hasColumn('configurations', 'website')) {
                    $selectColumns[] = 'website';
                }

                if (Schema::hasColumn('configurations', 'email_suffix')) {
                    $selectColumns[] = 'email_suffix';
                }

                if (Schema::hasColumn('configurations', 'currency')) {
                    $selectColumns[] = 'currency';
                }

                $configuration = Configuration::query()->select($selectColumns)->first();

                if (! empty($configuration?->date_format)) {
                    $dateFormat = $configuration->date_format;
                }

                if (! empty($configuration?->time_format)) {
                    $timeFormat = $configuration->time_format;
                }

                if (! empty($configuration?->timezone)) {
                    $timezone = $configuration->timezone;
                }

                if (! empty($configuration?->website)) {
                    $companyWebsite = $configuration->website;
                }

                if ($configuration && in_array('email_suffix', $selectColumns, true)) {
                    $emailSuffix = ! empty($configuration->email_suffix)
                        ? $configuration->email_suffix
                        : $emailSuffix;
                }

                if ($configuration && in_array('currency', $selectColumns, true)) {
                    $companyCurrency = ! empty($configuration->currency)
                        ? $configuration->currency
                        : $companyCurrency;
                }
            }
        } catch (\Throwable) {
            // Fall back to default constants when the database is unavailable during boot.
        }

        config([
            'constants.date_format' => $dateFormat,
            'constants.time_format' => $timeFormat,
            'constants.timezone' => $timezone,
            'constants.currency' => $companyCurrency,
        ]);

        view()->share([
            'globalDateFormat' => $dateFormat,
            'globalTimeFormat' => $timeFormat,
            'globalTimezone' => $timezone,
            'globalCompanyWebsite' => $companyWebsite,
            'globalEmailSuffix' => $emailSuffix,
            'globalCompanyCurrency' => $companyCurrency,
        ]);

        View::composer('*', function ($view) {
            $userTheme = '';
            if (auth()->check()) {
                $userTheme = UserGeneralSetting::where('user_id', auth()->id())->value('theme') ?? '';
            }
            $view->with('userTheme', $userTheme);
        });

        View::composer(['layouts.sidebar', 'layouts.sidebar2'], SidebarComposer::class);

        View::composer('customer-portal.partials.sidebar*', function ($view) {
            $guard = (string) config('customer_portal.authentication.guard', 'customer');
            $customer = \Illuminate\Support\Facades\Auth::guard($guard)->user();

            if (! $customer instanceof Customer) {
                $view->with('cpUnreadTicketsCount', 0);

                return;
            }

            $request = request();
            if (! $request->attributes->has('cp_unread_tickets_count')) {
                $count = app(\App\Services\CustomerPortal\TicketService::class)->getUnreadTicketCount($customer);
                $request->attributes->set('cp_unread_tickets_count', $count);
            }

            $view->with('cpUnreadTicketsCount', (int) $request->attributes->get('cp_unread_tickets_count', 0));
        });

        View::composer('customer-portal.partials.header*', function ($view) {
            $guard = (string) config('customer_portal.authentication.guard', 'customer');
            $customer = \Illuminate\Support\Facades\Auth::guard($guard)->user();

            if (! $customer instanceof Customer) {
                $view->with('cpUnreadNotificationsCount', 0);
                $view->with('cpHeaderNotifications', collect());

                return;
            }

            $request = request();

            if (! $request->attributes->has('cp_unread_notifications_count') || ! $request->attributes->has('cp_header_notifications')) {
                try {
                    $notificationService = app(\App\Services\CustomerPortal\CustomerNotificationService::class);
                    $latestNotifications = $notificationService->getLatestNotifications($customer);
                    $notificationService->attachSafeActionUrls($latestNotifications);
                    $request->attributes->set('cp_unread_notifications_count', $notificationService->getUnreadCount($customer));
                    $request->attributes->set('cp_header_notifications', $latestNotifications);
                } catch (\Throwable $exception) {
                    report($exception);
                    $request->attributes->set('cp_unread_notifications_count', 0);
                    $request->attributes->set('cp_header_notifications', collect());
                }
            }

            $view->with('cpUnreadNotificationsCount', (int) $request->attributes->get('cp_unread_notifications_count', 0));
            $view->with('cpHeaderNotifications', $request->attributes->get('cp_header_notifications', collect()));
        });

        View::composer('projects.partials.project-edit-modal', function ($view) {
            $view->with('customers', Customer::active()->get());
            $view->with('users', app(\App\Services\UserService::class)->getAccessibleUsers(auth()->user(), [], []));
            $view->with('projectCategories', ProjectCategory::orderBy('sort_order', 'asc')->get());
            $view->with('projectTechnologies', Technology::orderBy('sort_order', 'asc')->get());
            $project = $view->getData()['project'] ?? null;
            if ($project instanceof \App\Models\Project) {
                $view->with('serviceTypes', $project->getAvailableServiceTypes());
            } else {
                $view->with('serviceTypes', ServiceType::active()->orderBy('sort_order', 'asc')->get());
            }

            $view->with('nextProjectCategorySortOrder', ((int) ProjectCategory::max('sort_order')) + 1);
            $view->with('nextProjectTechnologySortOrder', ((int) Technology::max('sort_order')) + 1);

            if (!isset($view->getData()['priorities'])) {
                $view->with('priorities', config('project_constants.project_priorities'));
            }
        });

        Gate::define('request-task', function () {
            $user = auth()->user();

            return $user && ! ($user->can('task.create') && $user->can('task.edit'));
        });

        Blade::directive('appDate', function ($expression) {
            return "<?php echo \\App\\Providers\\AppServiceProvider::formatAppDate({$expression}); ?>";
        });

        Blade::directive('appTime', function ($expression) {
            return "<?php echo \\App\\Providers\\AppServiceProvider::formatAppTime({$expression}); ?>";
        });

        Blade::directive('appDateTime', function ($expression) {
            return "<?php echo \\App\\Providers\\AppServiceProvider::formatAppDateTime({$expression}); ?>";
        });

        Task::observe(TaskObserver::class);
        TaskTimeLog::observe(TaskTimeLogObserver::class);
        ProjectSprint::observe(ProjectSprintObserver::class);

        // Outbound Data Sync Observers
        Project::observe(DataSyncOutboundObserver::class);
        Customer::observe(DataSyncOutboundObserver::class);
        Meeting::observe(DataSyncOutboundObserver::class);
        Technology::observe(DataSyncOutboundObserver::class);
        Industry::observe(DataSyncOutboundObserver::class);
        ProjectCategory::observe(DataSyncOutboundObserver::class);
        ProjectStatus::observe(DataSyncOutboundObserver::class);

        Gate::before(function ($user, $ability) {
            return $user->is_super_admin ? true : null;
        });

        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Appraisal::class, AppraisalPolicy::class);

        Event::listen(NotificationSent::class, function (NotificationSent $event) {
            $notification = $event->notification;
            if (! $notification instanceof ProjectNotification) {
                return;
            }
            if ($notification->logId === null) {
                return;
            }
            ProjectNotificationLog::where('id', $notification->logId)->update([
                'status' => ProjectNotificationLog::STATUS_SENT,
                'sent_at' => Carbon::now(),
            ]);
        });

        Event::listen(NotificationFailed::class, function (NotificationFailed $event) {
            $notification = $event->notification;
            if (! $notification instanceof ProjectNotification) {
                return;
            }
            if ($notification->logId === null) {
                return;
            }
            ProjectNotificationLog::where('id', $notification->logId)->update([
                'status' => ProjectNotificationLog::STATUS_FAILED,
            ]);
        });
    }

    public static function formatAppDate($value, string $fallback = '--'): string
    {
        if (empty($value)) {
            return $fallback;
        }

        return self::normalizeForAppTimezone($value)
            ?->format((string) config('constants.date_format'))
            ?? $fallback;
    }

    public static function formatAppTime($value, string $fallback = '--'): string
    {
        if (empty($value)) {
            return $fallback;
        }

        return self::normalizeForAppTimezone($value)
            ?->format((string) config('constants.time_format'))
            ?? $fallback;
    }

    public static function formatAppDateTime($value, string $fallback = '--'): string
    {
        if (empty($value)) {
            return $fallback;
        }

        $date = self::normalizeForAppTimezone($value);

        if (! $date) {
            return $fallback;
        }

        return $date->format(
            trim((string) config('constants.date_format') . '  •  ' . (string) config('constants.time_format'))
        );
    }

    public static function getTimezone(): string
    {
        return (string) config('constants.timezone', config('app.timezone'));
    }

    private static function normalizeForAppTimezone($value): ?CarbonInterface
    {
        try {
            $timezone = self::getTimezone();

            if ($value instanceof CarbonInterface) {
                return $value->copy()->timezone($timezone);
            }

            if ($value instanceof DateTimeInterface) {
                return Carbon::instance($value)->timezone($timezone);
            }

            $stringValue = trim((string) $value);

            if ($stringValue === '') {
                return null;
            }

            if (! self::hasTimeComponent($stringValue)) {
                return Carbon::parse($stringValue, $timezone)->timezone($timezone);
            }

            if (self::hasExplicitTimezone($stringValue)) {
                return Carbon::parse($stringValue)->timezone($timezone);
            }

            return Carbon::parse($stringValue, 'UTC')->timezone($timezone);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function hasTimeComponent(string $value): bool
    {
        return preg_match('/\d{1,2}:\d{2}/', $value) === 1 || str_contains($value, 'T');
    }

    private static function hasExplicitTimezone(string $value): bool
    {
        return preg_match('/(?:[zZ]|[+\-]\d{2}:?\d{2})$/', $value) === 1;
    }
}
