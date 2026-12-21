<?php

namespace Idei\Usim\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string|null $name
 * @property string|null $description
 * @property string|null $icon
 * @property string|null $type
 * @property int|null $parent_id
 * @property int|null $created_by
 * @property bool $is_predefined
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsimUnit extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'description',
        'icon',
        'type',
        'parent_id',
        'created_by',
        'is_predefined',
    ];

    protected function casts(): array
    {
        return [
            'is_predefined' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(UsimUnit::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(UsimUnit::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function descendants(): HasMany
    {
        return $this->children()->with('descendants');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function ancestors(): BelongsTo
    {
        return $this->parent()->with('ancestors');
    }

    /**
     * @return MorphToMany<Model, $this>
     */
    public function users(): MorphToMany
    {
        /** @var class-string<Model> $userClass */
        $userClass = config('auth.providers.users.model', config('usim.models.user', 'App\\Models\\User'));

        return $this->morphedByMany($userClass, 'actor', 'usim_unit_actors')->withTimestamps();
    }

    /**
     * @return MorphToMany<Model, $this>
     */
    public function devices(): MorphToMany
    {
        /** @var class-string<Model> $deviceClass */
        $deviceClass = config('usim.models.device', '\\App\\Models\\Device');
        if (! class_exists($deviceClass)) {
            $deviceClass = '\\App\\Models\\Device';
        }

        return $this->morphedByMany($deviceClass, 'actor', 'usim_unit_actors')->withTimestamps();
    }

    public function getTranslationKeyAttribute(): string
    {
        return "unit.{$this->slug}.display_name";
    }

    public function getDisplayNameAttribute(): string
    {
        return trans($this->translation_key);
    }

    public function resolvedDisplayName(): string
    {
        $explicitName = $this->getAttribute('name');
        if (is_string($explicitName) && trim($explicitName) !== '') {
            return trim($explicitName);
        }

        $displayName = $this->getDisplayNameAttribute();
        if ($displayName !== '' && $displayName !== $this->getTranslationKeyAttribute()) {
            return $displayName;
        }

        return ucfirst((string) $this->slug);
    }

    public function resolvedIcon(string $fallback = 'layout-grid'): string
    {
        $raw = $this->getAttribute('icon');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : $fallback;
    }
}
