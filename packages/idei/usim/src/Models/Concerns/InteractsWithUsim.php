<?php

declare(strict_types=1);

namespace Idei\Usim\Models\Concerns;

use Idei\Usim\Models\UsimDevice;
use Idei\Usim\Models\UsimRole;
use Idei\Usim\Models\UsimUnit;
use Idei\Usim\Notifications\ResetPasswordNotification;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * Eloquent lifecycle trait equipping any Authenticatable User model with USIM fields, casts,
 * notifications, unit memberships, and authorization helpers without AST-copying methods into app/.
 *
 * @property int $id
 * @property string $name
 * @property string|null $username
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string|null $profile_image
 * @property Carbon|null $terms_accepted_at
 */
trait InteractsWithUsim
{
    use HasApiTokens;
    use HasRoles;

    public static function bootInteractsWithUsim(): void
    {
        static::deleting(static function (object $model): bool {
            if (method_exists($model, 'isRoot') && $model->isRoot()) {
                return false;
            }

            return true;
        });
    }

    public function initializeInteractsWithUsim(): void
    {
        $this->mergeFillable([
            'username',
            'profile_image',
            'terms_accepted_at',
            'email_verified_at',
        ]);

        $this->mergeCasts([
            'terms_accepted_at' => 'datetime',
        ]);
    }

    public function getUsername(): ?string
    {
        $raw = $this->getAttribute('username');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : null;
    }

    public function getDisplayName(): string
    {
        $raw = $this->getAttribute('name');

        return is_string($raw) ? $raw : '';
    }

    public function getEmail(): string
    {
        $raw = $this->getAttribute('email');

        return is_string($raw) ? $raw : '';
    }

    public function displayInfo(): string
    {
        return "User: {$this->getDisplayName()}, Email: {$this->getEmail()}";
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification((string) $token));
    }

    /**
     * Personal devices linked to this human user (e.g. VR headsets, accessibility or elder-care devices).
     *
     * @return HasMany<UsimDevice, $this>
     */
    public function personalDevices(): HasMany
    {
        $configured = config('usim.models.device', UsimDevice::class);
        /** @var class-string<UsimDevice> $deviceModel */
        $deviceModel = is_string($configured) && class_exists($configured)
            ? $configured
            : UsimDevice::class;

        return $this->hasMany($deviceModel, 'owner_user_id');
    }

    /**
     * Units that the user belongs to (membership independent of Spatie team roles).
     *
     * @return MorphToMany<UsimUnit, $this>
     */
    public function usimUnits(): MorphToMany
    {
        return $this->morphToMany(UsimUnit::class, 'actor', 'usim_unit_actors')->withTimestamps();
    }

    /**
     * All roles assigned to the user across every team/unit, bypassing Spatie's team scope.
     *
     * @return MorphToMany<Role, $this>
     */
    public function globalRoles(): MorphToMany
    {
        $configuredModel = config('permission.models.role', UsimRole::class);
        /** @var class-string<Role> $roleModel */
        $roleModel = is_string($configuredModel) && class_exists($configuredModel)
            ? $configuredModel
            : UsimRole::class;

        $rawTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $modelHasRolesTable = is_string($rawTable) && $rawTable !== '' ? $rawTable : 'model_has_roles';

        $rawMorphKey = config('permission.column_names.model_morph_key', 'model_id');
        $modelMorphKey = is_string($rawMorphKey) && $rawMorphKey !== '' ? $rawMorphKey : 'model_id';

        return $this->morphToMany($roleModel, 'model', $modelHasRolesTable, $modelMorphKey, 'role_id');
    }

    public function isRoot(): bool
    {
        return $this->globalRoles()->where('name', 'root')->exists();
    }

    public function isRegisteredInLobby(): bool
    {
        $defaultRegisteringRole = config('usim.default_registering_role');
        if (! is_string($defaultRegisteringRole) || trim($defaultRegisteringRole) === '') {
            return false;
        }

        return $this->globalRoles()->where('name', trim($defaultRegisteringRole))->exists()
            && $this->usimUnits()->where('slug', 'lobby')->exists();
    }
}
