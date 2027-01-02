<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Modules\AdminModule\Services\FollowupLockService;
use Modules\BookingModule\Http\Controllers\Web\Admin\BookingController;
use Modules\LeadManagement\Http\Controllers\Web\Admin\LeadController;
use Modules\UserManagement\Entities\User;

class FollowupLockController extends Controller
{
    public function __construct(
        private readonly FollowupLockService $lock,
    ) {}

    public function pending(): JsonResponse
    {
        $user = Auth::user();
        $item = $user instanceof User ? $this->lock->pendingLockFor($user) : null;
        $snooze = $user instanceof User ? $this->lock->lockSnoozeStateFor($user) : null;

        return response()->json([
            'pending' => $item !== null,
            'key' => $item['key'] ?? null,
            'modal_url' => $item ? route('admin.followup-lock.modal') : null,
            'snooze' => $snooze,
        ]);
    }

    public function modal(): View
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $item = $this->lock->pendingLockFor($user) ?? $this->lock->oldestOverdueFor($user);
        if (! $item) {
            abort(404);
        }

        if ($this->lock->lockSnoozeRemainingFor($user, $item['key']) > 0) {
            $this->lock->openLockSnoozeFor($user, $item['key']);
        }

        return view('adminmodule::admin.followup-lock.modal', [
            'item' => $item,
            'locked' => $this->lock->pendingLockFor($user) !== null || true,
            'snoozeRemaining' => $this->lock->lockSnoozeRemainingFor($user, $item['key']),
            'snoozeCount' => $this->lock->lockSnoozeCountFor($user, $item['key']),
            'canSnooze' => $this->lock->canSnoozeLockFor($user, $item['key']),
            'snoozeMinutes' => FollowupLockService::LOCK_SNOOZE_MINUTES,
        ]);
    }

    public function snooze(): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $item = $this->lock->oldestOverdueFor($user);
        if (! $item) {
            return response()->json([
                'ok' => false,
                'message' => 'This follow-up is no longer overdue.',
            ], 409);
        }

        if (! $this->lock->canSnoozeLockFor($user, $item['key'])) {
            return response()->json([
                'ok' => false,
                'message' => 'This follow-up can only be snoozed once.',
            ], 409);
        }

        $this->lock->snoozeLockFor($user, $item['key']);

        return response()->json([
            'ok' => true,
            'snooze' => $this->lock->lockSnoozeStateFor($user),
        ]);
    }

    public function resume(): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $item = $this->lock->oldestOverdueFor($user);
        if ($item) {
            $this->lock->openLockSnoozeFor($user, $item['key']);
        }

        return response()->json([
            'ok' => true,
            'modal_url' => route('admin.followup-lock.modal'),
        ]);
    }

    public function storeCallLog(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $item = $this->lock->pendingLockFor($user) ?? $this->lock->oldestOverdueFor($user);
        if (! $item) {
            return response()->json([
                'ok' => false,
                'message' => 'This follow-up is no longer overdue.',
            ], 409);
        }

        $request->merge($this->lock->callLogDefaults($item, $user));
        $request->headers->set('Accept', 'application/json');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        try {
            if (($item['kind'] ?? '') === 'booking') {
                Gate::forUser($user)->authorize('booking_view');
                $response = app(BookingController::class)->storeCallLog($request, $item['id']);
            } else {
                Gate::forUser($user)->authorize('lead_update');
                $response = app(LeadController::class)->storeCallLog($request, (int) $item['id']);
            }
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            abort(403);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage() ?: 'Could not save this call log.',
            ], 422);
        }

        return $this->jsonFromCallLogResponse($response);
    }

    private function jsonFromCallLogResponse(mixed $response): JsonResponse
    {
        if ($response instanceof JsonResponse) {
            return $response;
        }

        $errors = session('errors');
        if ($errors && method_exists($errors, 'any') && $errors->any()) {
            $message = (string) $errors->first();
            session()->forget('errors');

            return response()->json([
                'ok' => false,
                'message' => $message !== '' ? $message : 'Please fill all required fields.',
            ], 422);
        }

        if ($response instanceof RedirectResponse) {
            return response()->json([
                'ok' => true,
                'message' => translate('Call_log_added_successfully'),
            ]);
        }

        return response()->json([
            'ok' => false,
            'message' => 'Could not save this call log.',
        ], 422);
    }
}
