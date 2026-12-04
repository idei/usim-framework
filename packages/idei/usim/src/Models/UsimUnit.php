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
 * @property string|null $type
 * @property int|null $parent_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsimUnit extends Model
{
    /**
     * Los atributos que son asignables en masa.
     *
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'type',
        'parent_id',
    ];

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
        // Resolvemos el nombre del modelo de dispositivos por string. Si el modelo no existe, la
        // relación simplemente no funcionará, pero no romperá la carga de la clase.
        /** @var class-string<Model> $deviceClass */
        $deviceClass = config('usim.models.device', '\\App\\Models\\Device');
        if (! class_exists($deviceClass)) {
            $deviceClass = '\\App\\Models\\Device';
        }

        return $this->morphedByMany($deviceClass, 'actor', 'usim_unit_actors')->withTimestamps();
    }

    /**
     * Helper para obtener la clave de traducción autogenerada por el comando usim:sync
     * Por ejemplo, si el slug es 'software_dev', devolverá 'unit.software_dev.display_name'
     */
    public function getTranslationKeyAttribute(): string
    {
        return "unit.{$this->slug}.display_name";
    }

    /**
     * Helper para obtener el nombre traducido directamente.
     */
    public function getDisplayNameAttribute(): string
    {
        return trans($this->translation_key);
    }

    /**
     * Resolve human-readable unit label, falling back to capitalized slug when untranslated.
     */
    public function resolvedDisplayName(): string
    {
        $displayName = $this->getDisplayNameAttribute();

        if ($displayName !== '' && $displayName !== $this->getTranslationKeyAttribute()) {
            return $displayName;
        }

        return ucfirst((string) $this->slug);
    }
}
