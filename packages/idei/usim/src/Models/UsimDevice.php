<?php

declare(strict_types=1);

namespace Idei\Usim\Models;

use Idei\Usim\Contracts\AuthorizableActorInterface;
use Idei\Usim\Contracts\PairableActorInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Traits\HasRoles;

/**
 * Built-in package Eloquent model for pairable hardware devices.
 *
 * @property int $id
 * @property string $name
 * @property string|null $pairing_pin
 * @property string|null $device_token
 * @property array<string, mixed>|null $specs
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read Collection<int, UsimRole> $roles
 * @property-read Collection<int, UsimRole> $globalRoles
 * @property-read Collection<int, UsimUnit> $usimUnits
 */
class UsimDevice extends Authenticatable implements AuthorizableActorInterface, PairableActorInterface
{
    use HasApiTokens;
    use HasRoles;

    protected $table = 'devices';

    protected string $guard_name = 'device';

    protected $fillable = [
        'name',
        'pairing_pin',
        'device_token',
        'specs',
    ];

    protected $hidden = [
        'pairing_pin',
        'device_token',
    ];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
        ];
    }

    public function isRoot(): bool
    {
        return false;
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

    public function isPaired(): bool
    {
        if (! empty($this->device_token)) {
            return true;
        }

        return $this->relationLoaded('tokens')
            ? $this->tokens->isNotEmpty()
            : $this->tokens()->exists();
    }
}
