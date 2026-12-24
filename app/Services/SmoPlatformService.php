<?php

namespace App\Services;

use App\Models\SmoPlatform;

class SmoPlatformService extends SmoMasterService
{
    protected function modelClass(): string
    {
        return SmoPlatform::class;
    }
}
