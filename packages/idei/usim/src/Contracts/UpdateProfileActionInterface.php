<?php

declare(strict_types=1);

namespace Idei\Usim\Contracts;

use Idei\Usim\DTOs\ProfileUpdateResult;
use Idei\Usim\DTOs\UpdateProfileData;
use Illuminate\Contracts\Auth\Authenticatable;

interface UpdateProfileActionInterface
{
    public function execute(Authenticatable $user, UpdateProfileData $data): ProfileUpdateResult;
}
