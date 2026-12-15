<?php

namespace App\Services;

use App\Models\SmoContentType;

class SmoContentTypeService extends SmoMasterService
{
    protected function modelClass(): string
    {
        return SmoContentType::class;
    }
}
