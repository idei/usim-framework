<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class FixtureArticleModel extends Model
{
    protected $table = 'fixture_articles';

    /** @var list<string> */
    protected $fillable = [
        'cover',
        'title',
        'body',
        'views',
        'rating',
        'is_featured',
        'published_at',
        'status',
        'category_id',
        'secret_hash',
    ];

    /** @var list<string> */
    protected $hidden = ['secret_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'views' => 'integer',
            'rating' => 'float',
            'is_featured' => 'boolean',
            'published_at' => 'date',
            'status' => FixtureArticleStatus::class,
        ];
    }

    /**
     * @return BelongsTo<FixtureCategoryModel, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FixtureCategoryModel::class, 'category_id');
    }

    /**
     * @return BelongsToMany<FixtureTagModel, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(FixtureTagModel::class, 'fixture_article_tag', 'article_id', 'tag_id');
    }
}
