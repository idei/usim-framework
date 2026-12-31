<?php

declare(strict_types=1);

namespace Idei\Usim\Mail;

use Idei\Usim\Events\UserPermissionsChanged;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Security notification email sent when a user's effective roles or permissions change.
 */
class UserPermissionsChangedMail extends UsimMailable
{
    public function __construct(
        public readonly UserPermissionsChanged $event,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: (string) __('usim::permissions_changed.mail.subject', [
                'app' => $this->resolveAppName(),
            ]),
        );
    }

    public function content(): Content
    {
        $roleLabel = $this->event->roleName !== null && $this->event->roleName !== ''
            ? $this->translateRoleName($this->event->roleName)
            : null;

        return $this->vendorFirstContent('permissions-changed', 'usim::emails.permissions-changed', [
            'userName' => $this->event->userName,
            'unitName' => $this->event->unitName ?? $this->event->unitSlug,
            'roleLabel' => $roleLabel,
            'addedRoles' => array_map(fn (string $r): string => $this->translateRoleName($r), $this->event->addedRoles),
            'removedRoles' => array_map(fn (string $r): string => $this->translateRoleName($r), $this->event->removedRoles),
            'addedPermissions' => array_map(fn (string $p): string => $this->translatePermissionName($p), $this->event->addedPermissions),
            'removedPermissions' => array_map(fn (string $p): string => $this->translatePermissionName($p), $this->event->removedPermissions),
            'changedByName' => $this->event->changedByName,
            'appUrl' => url('/'),
        ]);
    }

    private function translateRoleName(string $role): string
    {
        $key = "role.{$role}.name";
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $role;
    }

    private function translatePermissionName(string $permission): string
    {
        $key = "permission.{$permission}.name";
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? "{$translated} ({$permission})" : $permission;
    }
}
