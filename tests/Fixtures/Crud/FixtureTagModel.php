<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

use Illuminate\Database\Eloquent\Model;

class FixtureTagModel extends Model
{
    protected $table = 'fixture_tags';

    /** @var list<string> */
    protected $fillable = ['name'];
}
