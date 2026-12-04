<?php

namespace Idei\Usim\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $native_name
 * @property bool $is_active
 * @property bool $is_fallback
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UsimLanguage extends Model
{
    protected $table = 'usim_languages';

    protected $fillable = [
        'code',
        'name',
        'native_name',
        'is_active',
        'is_fallback',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_fallback' => 'boolean',
    ];

    /**
     * @return HasMany<UsimTextValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(UsimTextValue::class, 'language_id');
    }

    /**
     * @param  Builder<UsimLanguage>  $query
     * @return Builder<UsimLanguage>
     */
    public function scopeByCode(Builder $query, string $code): Builder
    {
        return $query->where('code', $code);
    }
}
