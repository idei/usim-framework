<?php

declare(strict_types=1);

namespace Idei\Usim\Models;

use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\DelegatedDeviceActorInterface;
use Idei\Usim\Enums\DeviceProvisioningMode;
use Idei\Usim\Enums\DeviceScope;
use Idei\Usim\Services\Auth\UsimUserModelResolver;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Traits\HasRoles;

/**
 * Built-in package Eloquent model for pairable hardware, headless IoT API-key,
 * and user-bound personal devices.
 *
 * @property int $id
 * @property string $name
 * @property string|null $pairing_pin
 * @property string|null $device_token
 * @property string $provisioning_mode
 * @property string $scope
 * @property int|null $owner_user_id
 * @property string|null $api_key_prefix
 * @property string|null $api_key_hash
 * @property Carbon|null $api_key_expires_at
 * @property Carbon|null $api_key_last_used_at
 * @property array<int, string>|null $delegated_scopes
 * @property int|null $paired_by_user_id
 * @property array<string, mixed>|null $specs
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read Collection<int, UsimRole> $roles
 * @property-read Collection<int, UsimRole> $globalRoles
 * @property-read Collection<int, UsimUnit> $usimUnits
 */
class UsimDevice extends Authenticatable implements AuthorizableActorInterface, DelegatedDeviceActorInterface
{
    use HasApiTokens;
    use HasRoles;

    protected $table = 'devices';

    protected string $guard_name = 'device';

    protected $fillable = [
        'name',
        'pairing_pin',
        'device_token',
        'provisioning_mode',
        'scope',
        'owner_user_id',
        'api_key_prefix',
        'api_key_hash',
        'api_key_expires_at',
        'api_key_last_used_at',
        'delegated_scopes',
        'paired_by_user_id',
        'specs',
    ];

    protected $hidden = [
        'pairing_pin',
        'device_token',
        'api_key_hash',
    ];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'delegated_scopes' => 'array',
            'api_key_expires_at' => 'datetime',
            'api_key_last_used_at' => 'datetime',
        ];
    }

    public function isRoot(): bool
    {
        return false;
    }

    /**
     * Human owner user when this device has `scope = personal`.
     *
     * @return BelongsTo<Model, $this>
     */
    public function owner(): BelongsTo
    {
        /** @var class-string<Model> $userModel */
        $userModel = UsimUserModelResolver::resolveClass();

        return $this->belongsTo($userModel, 'owner_user_id');
    }

    /**
     * @return MorphToMany<UsimUnit, $this>
     */
    public function usimUnits(): MorphToMany
    {
        return $this->morphToMany(UsimUnit::class, 'actor', 'usim_unit_actors')->withTimestamps();
    }

    /**
     * @return MorphToMany<UsimRole, $this>
     */
    public function globalRoles(): MorphToMany
    {
        $configuredModel = config('permission.models.role', UsimRole::class);
        /** @var class-string<UsimRole> $roleModel */
        $roleModel = is_string($configuredModel) && class_exists($configuredModel)
            ? $configuredModel
            : UsimRole::class;

        $rawTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $modelHasRolesTable = is_string($rawTable) && $rawTable !== '' ? $rawTable : 'model_has_roles';

        $rawMorphKey = config('permission.column_names.model_morph_key', 'model_id');
        $modelMorphKey = is_string($rawMorphKey) && $rawMorphKey !== '' ? $rawMorphKey : 'model_id';

        return $this->morphToMany($roleModel, 'model', $modelHasRolesTable, $modelMorphKey, 'role_id');
    }

    public function isPublic(): bool
    {
        $units = $this->relationLoaded('usimUnits') ? $this->usimUnits : $this->usimUnits()->get();

        return $units->isEmpty() || $units->contains('slug', 'main');
    }

    public function isShared(): bool
    {
        $units = $this->relationLoaded('usimUnits') ? $this->usimUnits : $this->usimUnits()->get();

        return $units
            ->filter(static fn (UsimUnit $u): bool => $u->type !== 'system' && ! in_array($u->slug, ['main', 'lobby'], true))
            ->count() > 1;
    }

    public function isApiKeyMode(): bool
    {
        return DeviceProvisioningMode::fromMixed($this->provisioning_mode) === DeviceProvisioningMode::API_KEY;
    }

    public function isApiKeyExpired(): bool
    {
        if (! ($this->api_key_expires_at instanceof Carbon)) {
            return false;
        }

        return $this->api_key_expires_at->isPast();
    }

    public function hasActiveApiKey(): bool
    {
        return is_string($this->api_key_hash)
            && trim($this->api_key_hash) !== ''
            && ! $this->isApiKeyExpired();
    }

    public function isPaired(): bool
    {
        if ($this->hasActiveApiKey()) {
            return true;
        }

        if (! empty($this->device_token)) {
            return true;
        }

        return $this->relationLoaded('tokens')
            ? $this->tokens->isNotEmpty()
            : $this->tokens()->exists();
    }

    public function getDeviceIdentifier(): int|string
    {
        $key = $this->getKey();

        return is_int($key) || is_string($key) ? $key : $this->name;
    }

    public function getDeviceName(): string
    {
        return (string) $this->name;
    }

    public function isPersonalDevice(): bool
    {
        return DeviceScope::fromMixed($this->scope) === DeviceScope::PERSONAL
            && $this->owner_user_id !== null;
    }

    public function getOwnerUserId(): int|string|null
    {
        return $this->owner_user_id;
    }

    /**
     * @return list<string>
     */
    public function getDelegatedScopes(): array
    {
        $raw = $this->delegated_scopes;
        if (! is_array($raw)) {
            return [];
        }

        $scopes = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $scopes[trim($item)] = true;
            }
        }

        return array_keys($scopes);
    }

    public function allowsDelegatedScope(string $permission): bool
    {
        $needle = strtolower(trim($permission));
        if ($needle === '') {
            return false;
        }

        if (UsimConfig::devicesPolicy()->isScopeForbiddenForPersonalDevice($needle)) {
            return false;
        }

        foreach ($this->getDelegatedScopes() as $scope) {
            $cleanScope = strtolower(trim($scope));
            if ($cleanScope === $needle) {
                return true;
            }
            if (str_ends_with($cleanScope, '.*') && str_starts_with($needle, substr($cleanScope, 0, -1))) {
                return true;
            }
        }

        return false;
    }
}
