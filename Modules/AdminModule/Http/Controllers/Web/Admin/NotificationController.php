<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use App\Support\AdminWorkspace;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\AdminModule\Entities\UserNotification;
use Modules\AdminModule\Services\AdminInboxNotificationService;
use Modules\AdminModule\Services\AiManager\AiManagerDigestService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NotificationController extends Controller
{
    public function index(Request $request, AdminInboxNotificationService $inboxNotificationService): View
    {
        $userId = (string) $request->user()->id;
        $filter = $request->query('filter');
        $category = $request->query('category');

        if (! in_array($filter, ['unread', 'read', null], true)) {
            $filter = null;
        }

        if (! in_array($category, [UserNotification::CATEGORY_EXTERNAL, UserNotification::CATEGORY_INTERNAL, null], true)) {
            $category = null;
        }

        $workspace = AdminWorkspace::current();

        return view('adminmodule::admin.notifications.index', [
            'notifications' => $inboxNotificationService->paginated($userId, $filter, $category, 20, $workspace),
            'filter' => $filter,
            'category' => $category,
            'externalUnreadCount' => $inboxNotificationService->unreadCount($userId, UserNotification::CATEGORY_EXTERNAL, $workspace),
            'internalUnreadCount' => $inboxNotificationService->unreadCount($userId, UserNotification::CATEGORY_INTERNAL, $workspace),
            'externalReadCount' => $inboxNotificationService->readCount($userId, UserNotification::CATEGORY_EXTERNAL, $workspace),
            'internalReadCount' => $inboxNotificationService->readCount($userId, UserNotification::CATEGORY_INTERNAL, $workspace),
        ]);
    }

    public function show(Request $request, string $id, AdminInboxNotificationService $inboxNotificationService): View
    {
        $userId = (string) $request->user()->id;
        $notification = $inboxNotificationService->findForUser($id, $userId);

        if (! $notification) {
            throw new NotFoundHttpException();
        }

        if ($notification->isUnread()) {
            $inboxNotificationService->markAsRead($id, $userId);
            $notification->refresh();
        }

        return view('adminmodule::admin.notifications.show', [
            'notification' => $notification,
            'digest' => app(AiManagerDigestService::class)->fromNotification($notification->reference_type, $notification->reference_id),
        ]);
    }

    public function detail(Request $request, string $id, AdminInboxNotificationService $inboxNotificationService): JsonResponse
    {
        $userId = (string) $request->user()->id;
        $notification = $inboxNotificationService->findForUser($id, $userId);

        if (! $notification) {
            return response()->json([
                'status' => 0,
                'message' => translate('Notification_not_found'),
            ], 404);
        }

        $wasUnread = $notification->isUnread();

        if ($wasUnread) {
            $inboxNotificationService->markAsRead($id, $userId);
            $notification->refresh();
        }

        return response()->json([
            'status' => 1,
            'was_unread' => $wasUnread,
            'html' => view('adminmodule::admin.partials._notification-detail-content', [
                'notification' => $notification,
                'inModal' => true,
                'digest' => app(AiManagerDigestService::class)->fromNotification($notification->reference_type, $notification->reference_id),
            ])->render(),
        ]);
    }

    public function markAllRead(Request $request, AdminInboxNotificationService $inboxNotificationService): RedirectResponse
    {
        $category = $request->input('category');
        if (! in_array($category, [UserNotification::CATEGORY_EXTERNAL, UserNotification::CATEGORY_INTERNAL, null], true)) {
            $category = null;
        }

        $inboxNotificationService->markAllAsRead((string) $request->user()->id, $category, AdminWorkspace::current());
        Toastr::success(translate(DEFAULT_UPDATE_200['message']));

        return redirect()->route('admin.notifications.index', $request->only(['filter', 'category']));
    }
}
