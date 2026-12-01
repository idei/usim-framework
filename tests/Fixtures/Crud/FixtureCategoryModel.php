<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Illuminate\Database\Eloquent\Model;

class FixtureCategoryModel extends Model
{
    protected $table = 'fixture_categories';

    /** @var list<string> */
    protected $fillable = ['name', 'code'];
}
