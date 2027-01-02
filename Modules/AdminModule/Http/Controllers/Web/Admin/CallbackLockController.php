<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\AdminModule\Services\CallbackLockService;
use Modules\UserManagement\Entities\User;

class CallbackLockController extends Controller
{
    public function __construct(
        private readonly CallbackLockService $lock,
    ) {}

    public function pending(): JsonResponse
    {
        $user = Auth::user();
        $call = $user instanceof User ? $this->lock->pendingLockFor($user) : null;
        $snooze = $user instanceof User ? $this->lock->lockSnoozeStateFor($user) : null;

        return response()->json([
            'pending' => $call !== null,
            'key' => $call ? 'call:'.$call->id : null,
            'modal_url' => $call ? route('admin.callback-lock.modal') : null,
            'snooze' => $snooze,
        ]);
    }

    public function modal(): View
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $call = $this->lock->pendingLockFor($user) ?? $this->lock->oldestAwaitingFor($user);
        if (! $call) {
            abort(404);
        }

        if ($this->lock->lockSnoozeRemainingFor($user, (int) $call->id) > 0) {
            $this->lock->openLockSnoozeFor($user, (int) $call->id);
        }

        $phone = trim((string) ($call->customer_phone ?: $call->customer_phone_digits ?: ''));
        $digits = preg_replace('/\D+/', '', $phone) ?: '';

        return view('adminmodule::admin.callback-lock.modal', [
            'call' => $call,
            'phone' => $phone,
            'telHref' => $digits !== '' ? 'tel:+'.$digits : '',
            'whatsappHref' => $digits !== '' ? 'https://wa.me/'.$digits : '',
            'canSnooze' => $this->lock->canSnoozeLockFor($user, (int) $call->id),
            'snoozeMinutes' => CallbackLockService::LOCK_SNOOZE_MINUTES,
        ]);
    }

    public function snooze(): JsonResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $call = $this->lock->oldestAwaitingFor($user);
        if (! $call) {
            return response()->json([
                'ok' => false,
                'message' => 'This callback is no longer pending.',
            ], 409);
        }

        if (! $this->lock->canSnoozeLockFor($user, (int) $call->id)) {
            return response()->json([
                'ok' => false,
                'message' => 'This callback can only be snoozed once.',
            ], 409);
        }

        $this->lock->snoozeLockFor($user, (int) $call->id);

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

        $call = $this->lock->oldestAwaitingFor($user);
        if ($call) {
            $this->lock->openLockSnoozeFor($user, (int) $call->id);
        }

        return response()->json([
            'ok' => true,
            'modal_url' => route('admin.callback-lock.modal'),
        ]);
    }
}
