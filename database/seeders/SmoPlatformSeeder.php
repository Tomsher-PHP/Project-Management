<?php

namespace Database\Seeders;

use App\Models\SmoPlatform;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SmoPlatformSeeder extends Seeder
{
    public function run(): void
    {
        $platforms = [
            [
                'name' => 'Instagram',
                'code' => 'instagram',
                'icon' => 'instagram.svg',
                'is_active' => 1,
                'sort_order' => 1,
            ],
            [
                'name' => 'Facebook',
                'code' => 'facebook',
                'icon' => 'facebook.svg',
                'is_active' => 1,
                'sort_order' => 2,
            ],
            [
                'name' => 'LinkedIn',
                'code' => 'linkedin',
                'icon' => 'linkedin.svg',
                'is_active' => 1,
                'sort_order' => 3,
            ],
            [
                'name' => 'TikTok',
                'code' => 'tiktok',
                'icon' => 'tiktok.svg',
                'is_active' => 1,
                'sort_order' => 4,
            ],
            [
                'name' => 'YouTube',
                'code' => 'youtube',
                'icon' => 'youtube.svg',
                'is_active' => 1,
                'sort_order' => 5,
            ],
            [
                'name' => 'X (Twitter)',
                'code' => 'twitter',
                'icon' => 'twitter.svg',
                'is_active' => 1,
                'sort_order' => 6,
            ],
            [
                'name' => 'Pinterest',
                'code' => 'pinterest',
                'icon' => 'pinterest.svg',
                'is_active' => 1,
                'sort_order' => 7,
            ],
            [
                'name' => 'Snapchat',
                'code' => 'snapchat',
                'icon' => 'snapchat.svg',
                'is_active' => 1,
                'sort_order' => 8,
            ],
            [
                'name' => 'Threads',
                'code' => 'threads',
                'icon' => 'threads.svg',
                'is_active' => 1,
                'sort_order' => 9,
            ],
        ];

        $disk = Storage::disk('public');

        foreach ($platforms as $platform) {

            $fileName = $platform['icon'];

            unset($platform['icon']);

            $record = SmoPlatform::firstOrCreate(
                ['code' => $platform['code']],
                $platform
            );

            // Preserve existing uploaded icons.
            if (filled($record->icon)) {
                continue;
            }

            $sourcePath = resource_path(
                'images/smo/platforms/' . $fileName
            );

            $destinationPath = 'smo/platforms/' . $fileName;

            // Verify that the default icon exists.
            if (! is_file($sourcePath)) {
                $this->command?->warn(
                    "Default icon not found: {$fileName}"
                );

                continue;
            }

            // Copy the icon to public storage.
            if (! $disk->exists($destinationPath)) {

                $contents = file_get_contents($sourcePath);

                if (
                    $contents === false
                    || ! $disk->put($destinationPath, $contents)
                ) {
                    throw new RuntimeException(
                        "Unable to store platform icon: {$fileName}"
                    );
                }
            }

            // Save the relative storage path in the database.
            $record->update([
                'icon' => $destinationPath,
            ]);
        }
    }
}