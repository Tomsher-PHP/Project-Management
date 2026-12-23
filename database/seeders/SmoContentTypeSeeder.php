<?php

namespace Database\Seeders;

use App\Models\SmoContentType;
use Illuminate\Database\Seeder;

class SmoContentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $contentTypes = [
            [
                'name' => 'Poster',
                'code' => 'poster',
                'is_active' => 1,
                'sort_order' => 1,
            ],
            [
                'name' => 'Reel',
                'code' => 'reel',
                'is_active' => 1,
                'sort_order' => 2,
            ],
            [
                'name' => 'Story',
                'code' => 'story',
                'is_active' => 1,
                'sort_order' => 3,
            ],
            [
                'name' => 'Video',
                'code' => 'video',
                'is_active' => 1,
                'sort_order' => 4,
            ],
        ];

        foreach ($contentTypes as $contentType) {
            SmoContentType::firstOrCreate(
                ['code' => $contentType['code']],
                $contentType
            );
        }
    }
}
