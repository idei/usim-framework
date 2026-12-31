<?php

declare(strict_types=1);

namespace Idei\Usim\Listeners;

use Idei\Usim\Events\UserPermissionsChanged;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Mail\UserPermissionsChangedMail;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Handles `UserPermissionsChanged` by delivering a Signal-then-Sync real-time update
 * (with a short-lived cache notice) and a transactional email notice.
 */
class HandleUserPermissionsChanged
{
    public const int NOTICE_TTL_MINUTES = 15;

    public static function topicForUser(int|string $userId): string
    {
        return "user.{$userId}.permissions";
    }

    public static function noticeCacheKey(int|string $userId): string
    {
        return "usim:permissions_changed_notice:{$userId}";
    }

    /**
     * @param  array<string, mixed>  $notice
     */
    public static function buildToastMessage(array $notice): string
    {
        $roleName = isset($notice['role_name']) && is_string($notice['role_name']) ? trim($notice['role_name']) : '';
        if ($roleName !== '') {
            $key = "role.{$roleName}.name";
            $translatedRole = t($key);
            $roleLabel = $translatedRole !== '' && $translatedRole !== $key ? $translatedRole : $roleName;

            return (string) __('usim::permissions_changed.toast.updated_role', ['role' => $roleLabel]);
        }

        $unitName = isset($notice['unit_name']) && is_string($notice['unit_name']) ? trim($notice['unit_name']) : '';
        if ($unitName !== '') {
            return (string) __('usim::permissions_changed.toast.updated_unit', ['unit' => $unitName]);
        }

        return (string) __('usim::permissions_changed.toast.updated');
    }

    public function handle(UserPermissionsChanged $event): void
    {
        if (UsimConfig::notifyPermissionsChangedRealtime()) {
            $this->dispatchRealtimeNotice($event);
        }

        if (UsimConfig::notifyPermissionsChangedEmail()
            && filter_var($event->userEmail, FILTER_VALIDATE_EMAIL) !== false
        ) {
            $this->dispatchEmailNotice($event);
        }
    }

    private function dispatchRealtimeNotice(UserPermissionsChanged $event): void
    {
        $version = sprintf('%.6f:%s', microtime(true), bin2hex(random_bytes(4)));
        $notice = [
            'version' => $version,
            'reason' => $event->reason,
            'unit_slug' => $event->unitSlug,
            'unit_name' => $event->unitName,
            'role_name' => $event->roleName,
            'added_roles' => $event->addedRoles,
            'removed_roles' => $event->removedRoles,
            'added_permissions' => $event->addedPermissions,
            'removed_permissions' => $event->removedPermissions,
            'changed_by_name' => $event->changedByName,
        ];

        Cache::put(
            self::noticeCacheKey($event->userId),
            $notice,
            now()->addMinutes(self::NOTICE_TTL_MINUTES),
        );

        if ((bool) config('usim.broadcasting.enabled', false)) {
            $topic = self::topicForUser($event->userId);
            try {
                broadcast(new UsimTopicChanged($topic, $version));
            } catch (Throwable $exception) {
                Log::warning('USIM permissions-changed broadcast failed; degrading gracefully to cache/focus sync.', [
                    'topic' => $topic,
                    'user_id' => $event->userId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if (Auth::check() && (string) Auth::id() === (string) $event->userId) {
            event(new UsimEvent('permissions_updated', [
                'user_id' => $event->userId,
                'version' => $version,
                'notice' => $notice,
            ]));
        }
    }

    private function dispatchEmailNotice(UserPermissionsChanged $event): void
    {
        try {
            (new UserPermissionsChangedMail($event))->dispatchTo($event->userEmail);
        } catch (Throwable $exception) {
            Log::warning('USIM permissions-changed email failed to dispatch.', [
                'user_id' => $event->userId,
                'email' => $event->userEmail,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
