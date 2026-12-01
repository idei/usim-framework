<?php

declare(strict_types=1);

namespace Tests\Fixtures\Crud;

enum FixtureArticleStatus: string
{
    case DRAFT = 'draft';
    case PUBLISHED = 'published';
    case ARCHIVED = 'archived';
}
