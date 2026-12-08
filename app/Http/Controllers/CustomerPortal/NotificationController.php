<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Services\CustomerPortal\CustomerNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class NotificationController extends Controller
{
    private const ALLOWED_FILTERS = ['all', 'unread', 'read'];

    public function __construct(
        private readonly CustomerNotificationService $notificationService,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $customer = $this->authenticatedCustomer();

        $rawFilter = strtolower(trim((string) $request->query('filter', 'all')));
        $filter = in_array($rawFilter, self::ALLOWED_FILTERS, true) ? $rawFilter : 'all';

        $defaultPerPage = (int) config('customer_portal.notifications.pagination_limit', 20);
        $rawPerPage = $request->query('per_page');
        $perPage = is_numeric($rawPerPage) && (int) $rawPerPage >= 1 && (int) $rawPerPage <= 100
            ? (int) $rawPerPage
            : $defaultPerPage;

        $notifications = $this->notificationService
            ->getPaginatedNotifications($customer, $filter, $perPage)
            ->appends([
                'filter' => $filter,
                'per_page' => $perPage !== $defaultPerPage ? $perPage : null,
            ]);

        if ($notifications->isEmpty() && $notifications->currentPage() > 1) {
            return redirect()->route('customer.notifications.index', array_filter([
                'filter' => $filter !== 'all' ? $filter : null,
                'per_page' => $perPage !== $defaultPerPage ? $perPage : null,
            ]));
        }

        $this->notificationService->attachSafeActionUrls($notifications->getCollection());

        return view('customer-portal.notifications.index', [
            'notifications' => $notifications,
            'filter' => $filter,
            'perPage' => $perPage,
            'unreadCount' => $this->notificationService->getUnreadCount($customer),
        ]);
    }

    public function feed(): JsonResponse
    {
        $customer = $this->authenticatedCustomer();

        $unreadCount = $this->notificationService->getUnreadCount($customer);
        $items = $this->notificationService
            ->getLatestNotifications($customer)
            ->map(fn (CustomerNotification $notification): array => $this->formatFeedItem($notification))
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'unread_count' => $unreadCount,
                'items' => $items,
            ],
        ]);
    }

    public function markAsRead(int $notification): JsonResponse
    {
        $customer = $this->authenticatedCustomer();

        $record = $this->notificationService->markAsRead($customer, $notification);
        if (! $record) {
            abort(Response::HTTP_NOT_FOUND, 'Notification not found.');
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => (int) $record->id,
                'is_read' => true,
                'unread_count' => $this->notificationService->getUnreadCount($customer),
                'action_url' => $this->notificationService->resolveSafeActionUrl($record),
            ],
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse|RedirectResponse
    {
        $customer = $this->authenticatedCustomer();

        $affectedCount = $this->notificationService->markAllAsRead($customer);
        $unreadCount = $this->notificationService->getUnreadCount($customer);

        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'affected_count' => $affectedCount,
                    'unread_count' => $unreadCount,
                ],
            ]);
        }

        return redirect()->back()->with('success', 'All notifications marked as read.');
    }

    private function authenticatedCustomer(): Customer
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');

        /** @var Customer $customer */
        $customer = Auth::guard($guard)->user();

        return $customer;
    }

    private function formatFeedItem(CustomerNotification $notification): array
    {
        return [
            'id' => (int) $notification->id,
            'type' => (string) $notification->type,
            'title' => (string) $notification->title,
            'message' => (string) $notification->message,
            'action_url' => $this->notificationService->resolveSafeActionUrl($notification),
            'is_read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
            'relative_time' => $notification->created_at?->diffForHumans() ?? '',
        ];
    }
}
