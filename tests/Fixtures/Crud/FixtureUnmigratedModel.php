<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Illuminate\Database\Eloquent\Model;

class FixtureUnmigratedModel extends Model
{
    protected $table = 'non_existent_unmigrated_table';

    /** @var list<string> */
    protected $fillable = ['code', 'title', 'active', 'status'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'status' => FixtureArticleStatus::class,
        ];
    }
}
