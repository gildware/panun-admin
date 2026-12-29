<?php

namespace App\Support;

use Modules\AdminModule\Entities\UserNotification;
use Modules\AdminModule\Services\AdminInboxNotificationService;
use Modules\AdminModule\Services\ImpersonationService;
use Modules\CustomerModule\Services\CustomerHomeCacheWarmState;

/**
 * Shared admin chrome data (nav badges, unread counts, breadcrumbs).
 * Computed once per HTTP request even when multiple layout partials render.
 */
final class AdminChromeViewData
{
    private static ?array $payload = null;

    public static function forView(): array
    {
        if (self::$payload !== null) {
            return self::$payload;
        }

        $user = auth()->user();
        $menuCounts = AdminMenuCounts::all();
        $maxBookingAmount = (float) ((business_config('max_booking_amount', 'booking_setup'))->live_values ?? 0);
        $notificationExternalUnreadCount = 0;
        $notificationInternalUnreadCount = 0;
        $notificationExternalReadCount = 0;
        $notificationInternalReadCount = 0;
        $notificationExternalRecent = collect();
        $notificationInternalRecent = collect();
        $workspace = AdminWorkspace::current();
        if ($user && $workspace === AdminWorkspace::HR) {
            app(\Modules\AdminModule\Services\PeopleWorkspace::class)->notifyOutstandingApprovals();
        }
        if ($user) {
            $inboxService = app(AdminInboxNotificationService::class);
            $userId = (string) $user->id;
            $notificationExternalUnreadCount = (int) $inboxService->unreadCount($userId, UserNotification::CATEGORY_EXTERNAL, $workspace);
            $notificationInternalUnreadCount = (int) $inboxService->unreadCount($userId, UserNotification::CATEGORY_INTERNAL, $workspace);
            $notificationExternalReadCount = (int) $inboxService->readCount($userId, UserNotification::CATEGORY_EXTERNAL, $workspace);
            $notificationInternalReadCount = (int) $inboxService->readCount($userId, UserNotification::CATEGORY_INTERNAL, $workspace);
            $notificationExternalRecent = $inboxService->recent($userId, 10, UserNotification::CATEGORY_EXTERNAL, $workspace);
            $notificationInternalRecent = $inboxService->recent($userId, 10, UserNotification::CATEGORY_INTERNAL, $workspace);
        }
        $notificationUnreadCount = $notificationExternalUnreadCount + $notificationInternalUnreadCount;

        self::$payload = [
            'menuCounts' => $menuCounts,
            'supportUnreadCount' => AdminHeaderChatCounts::supportUnreadMessages($user),
            'staffUnreadCount' => AdminHeaderChatCounts::staffUnreadMessages($user),
            'whatsappUnreadCount' => AdminHeaderChatCounts::whatsappUnreadChats($user),
            'taskBoardAssignedCounts' => AdminHeaderTaskBoardCounts::assignedCounts($user),
            'notificationUnreadCount' => $notificationUnreadCount,
            'notificationExternalUnreadCount' => $notificationExternalUnreadCount,
            'notificationInternalUnreadCount' => $notificationInternalUnreadCount,
            'notificationExternalReadCount' => $notificationExternalReadCount,
            'notificationInternalReadCount' => $notificationInternalReadCount,
            'notificationExternalRecent' => $notificationExternalRecent,
            'notificationInternalRecent' => $notificationInternalRecent,
            'all_bookings_menu_count' => $menuCounts['all_bookings'],
            'repeat_bookings_menu_count' => $menuCounts['repeat_bookings'] ?? 0,
            'pending_booking_reviews_count' => $menuCounts['pending_booking_reviews'],
            'special_scenarios_menu_count' => $menuCounts['special_scenarios'],
            'cancelled_by_provider_menu_count' => $menuCounts['cancelled_by_provider'],
            'pending_providers' => $menuCounts['pending_providers'],
            'pending_showcase_items' => $menuCounts['pending_showcase_items'],
            'pending_profile_changes' => $menuCounts['pending_profile_changes'],
            'denied_providers' => $menuCounts['denied_providers'],
            'web_bookings_pending_count' => $menuCounts['web_bookings_pending'] ?? 0,
            'whatsapp_bookings_pending_count' => (int) ($menuCounts['social_bookings_pending']['whatsapp'] ?? 0),
            'whatsapp_provider_leads_pending_count' => (int) ($menuCounts['social_provider_leads_pending']['whatsapp'] ?? 0),
            'web_provider_requests_pending_count' => $menuCounts['web_provider_requests_pending'] ?? 0,
            'app_custom_requests_pending_count' => $menuCounts['app_custom_requests_pending'] ?? 0,
            'unassigned_leads_menu_count' => $menuCounts['unassigned_leads'] ?? 0,
            'hunting_board_menu_count' => $menuCounts['hunting_board'] ?? 0,
            'pending_bookings_menu_count' => $menuCounts['pending_bookings'] ?? 0,
            'customer_cart_not_contacted_count' => $menuCounts['customer_cart_not_contacted'] ?? 0,
            'new_service_requests_count' => $menuCounts['new_service_requests'] ?? 0,
            'missed_calls_menu_count' => $menuCounts['missed_calls'] ?? 0,
            'ai_manager_open_count' => self::aiManagerOpenCount($user),
            'max_booking_amount' => $maxBookingAmount,
            'adminBreadcrumbs' => AdminBreadcrumb::resolve(),
            'adminNavMatch' => AdminNavRegistry::match(),
            'adminGroupSubmenu' => AdminNavRegistry::groupSubmenu(),
            'adminPinnedCatalog' => AdminPinnedNav::catalogForChrome($menuCounts, $maxBookingAmount),
            'adminDefaultPinKeys' => AdminNavRegistry::defaultPinKeys(),
            'adminUserPinnedKeys' => AdminPinnedNav::pinnedKeysForUser($user),
            'homeCacheNeedsReset' => CustomerHomeCacheWarmState::needsAdminReminder(),
            'impersonatableEmployees' => app(ImpersonationService::class)->impersonatableEmployees($user),
        ];

        return self::$payload;
    }

    private static function aiManagerOpenCount($user): int
    {
        if (! $user) {
            return 0;
        }

        return app(\Modules\AdminModule\Services\AiManager\AiManagerFindingService::class)->openCount($user);
    }
}
