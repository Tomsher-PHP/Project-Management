<?php

namespace App\Http\Controllers;

use App\Models\FeatureUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FeatureUpdateController extends Controller
{

    /**
     * Display all feature announcements.
     */
    public function index()
    {
        $features = FeatureUpdate::query()
            ->latest()
            ->paginate(15);

        return view('feature-updates.index', compact('features'));
    }

    /**
     * Show the create form.
     */
    public function create()
    {
        return view('feature-updates.create');
    }

    /**
     * Store a new feature announcement.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'short_description' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],
            'feature_type' => [
                'required',
                Rule::in([
                    'new_feature',
                    'improvement',
                    'important_update',
                    'bug_fix',
                ]),
            ],
            'module_name' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:100'],
            'cover_image' => [
                'nullable',
                'image',
                'max:5120',
            ],
            'screenshots' => ['nullable', 'array'],
            'screenshots.*' => [
                'image',
                'max:5120',
            ],
            'video_url' => ['nullable', 'url', 'max:2048'],
            'target_type' => [
                'nullable',
                Rule::in(['all', 'roles', 'users']),
            ],
            'target_roles' => ['nullable', 'array'],
            'target_roles.*' => ['string'],
            'target_user_ids' => ['nullable', 'array'],
            'target_user_ids.*' => ['integer', 'exists:users,id'],
            'priority' => [
                'required',
                Rule::in(['low', 'normal', 'high']),
            ],
            'is_mandatory' => ['nullable', 'boolean'],
            'status' => [
                'required',
                Rule::in(['draft', 'published', 'archived']),
            ],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:publish_at'],
        ]);

        $validated['slug'] = $this->generateUniqueSlug($validated['title']);

        $validated['is_mandatory'] = $request->boolean('is_mandatory');

        $validated['created_by'] = auth()->id();
        $validated['updated_by'] = auth()->id();

        if ($request->hasFile('cover_image')) {
            $validated['cover_image'] = $request
                ->file('cover_image')
                ->store('feature-updates/covers', 'public');
        }

        $screenshots = [];

        foreach ($request->file('screenshots', []) as $image) {
            $screenshots[] = $image->store(
                'feature-updates/screenshots',
                'public'
            );
        }

        $validated['screenshots'] = $screenshots;

        FeatureUpdate::create($validated);

        return redirect()
            ->route('feature-settings.index')
            ->with('success', 'Feature announcement created successfully.');
    }

    /**
     * Show the edit form.
     */
    public function edit(FeatureUpdate $featureUpdate)
    {
        return view('feature-updates.edit', compact('featureUpdate'));
    }

    /**
     * Update an existing feature announcement.
     */
    public function update(Request $request, FeatureUpdate $featureUpdate)
    {
        $oldCoverImage = $featureUpdate->cover_image;
        $existingScreenshots = $featureUpdate->screenshots ?? [];

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'short_description' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'instructions' => ['nullable', 'string'],

            'feature_type' => [
                'required',
                Rule::in([
                    'new_feature',
                    'improvement',
                    'important_update',
                    'bug_fix',
                ]),
            ],

            'module_name' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:100'],

            'cover_image' => [
                'nullable',
                'image',
                'max:5120',
            ],

            'screenshots' => ['nullable', 'array'],

            'screenshots.*' => [
                'image',
                'max:5120',
            ],

            'video_url' => ['nullable', 'url', 'max:2048'],

            'target_type' => [
                'nullable',
                Rule::in(['all', 'roles', 'users']),
            ],

            'target_roles' => ['nullable', 'array'],
            'target_roles.*' => ['string'],

            'target_user_ids' => ['nullable', 'array'],
            'target_user_ids.*' => ['integer', 'exists:users,id'],

            'priority' => [
                'required',
                Rule::in(['low', 'normal', 'high']),
            ],

            'is_mandatory' => ['nullable', 'boolean'],

            'status' => [
                'required',
                Rule::in(['draft', 'published', 'archived']),
            ],

            'publish_at' => ['nullable', 'date'],
            'expires_at' => [
                'nullable',
                'date',
                'after_or_equal:publish_at',
            ],

            // Image removal validation.
            'remove_cover_image' => ['nullable', 'boolean'],
            'remove_screenshots' => ['nullable', 'array'],

            'remove_screenshots.*' => [
                'string',
                'distinct',
                Rule::in($existingScreenshots),
            ],
        ]);

        $validated['is_mandatory'] = $request->boolean('is_mandatory');
        $validated['updated_by'] = auth()->id();

        $disk = Storage::disk('public');
        $newlyUploadedFiles = [];

        /*
        |--------------------------------------------------------------------------
        | Remove Selected Screenshots
        |--------------------------------------------------------------------------
        */

        $requestedRemovals = $validated['remove_screenshots'] ?? [];

        $removedScreenshots = array_values(
            array_intersect(
                $existingScreenshots,
                $requestedRemovals
            )
        );

        // Retain screenshots that are not selected for removal.
        $screenshots = array_values(
            array_diff(
                $existingScreenshots,
                $removedScreenshots
            )
        );

        /*
        |--------------------------------------------------------------------------
        | Handle Cover Image
        |--------------------------------------------------------------------------
        */

        // Retain existing cover unless selected for removal.
        $validated['cover_image'] = $request->boolean('remove_cover_image')
            ? null
            : $oldCoverImage;

        try {

            // A newly uploaded cover takes priority over removal.
            if ($request->hasFile('cover_image')) {

                $coverPath = $request
                    ->file('cover_image')
                    ->store('feature-updates/covers', 'public');

                if (!$coverPath) {
                    throw new \RuntimeException(
                        'Unable to upload cover image.'
                    );
                }

                $validated['cover_image'] = $coverPath;
                $newlyUploadedFiles[] = $coverPath;
            }

            /*
            |--------------------------------------------------------------------------
            | Upload New Screenshots
            |--------------------------------------------------------------------------
            */

            foreach ($request->file('screenshots', []) as $image) {

                $screenshotPath = $image->store(
                    'feature-updates/screenshots',
                    'public'
                );

                if (!$screenshotPath) {
                    throw new \RuntimeException(
                        'Unable to upload screenshot.'
                    );
                }

                $screenshots[] = $screenshotPath;
                $newlyUploadedFiles[] = $screenshotPath;
            }

            $validated['screenshots'] = array_values($screenshots);

            // Remove fields that are not database columns.
            unset(
                $validated['remove_cover_image'],
                $validated['remove_screenshots']
            );

            /*
            |--------------------------------------------------------------------------
            | Update Feature Announcement
            |--------------------------------------------------------------------------
            */

            \Illuminate\Support\Facades\DB::transaction(
                function () use ($featureUpdate, $validated) {

                    if (!$featureUpdate->update($validated)) {
                        throw new \RuntimeException(
                            'Unable to update feature announcement.'
                        );
                    }
                }
            );

        } catch (\Throwable $exception) {

            // Clean up new uploads if saving fails.
            try {
                if (!empty($newlyUploadedFiles)) {
                    $disk->delete($newlyUploadedFiles);
                }
            } catch (\Throwable $cleanupException) {
                report($cleanupException);
            }

            report($exception);

            return back()
                ->withInput()
                ->with('error', 'Unable to update feature announcement.');
        }

        /*
        |--------------------------------------------------------------------------
        | Delete Removed Files After Successful Update
        |--------------------------------------------------------------------------
        */

        $filesToDelete = $removedScreenshots;

        // Delete old cover if removed or replaced.
        if (
            $oldCoverImage &&
            $oldCoverImage !== $validated['cover_image']
        ) {
            $filesToDelete[] = $oldCoverImage;
        }

        // Protect any files still referenced by this feature.
        $activeFiles = array_filter([
            $validated['cover_image'],
            ...$validated['screenshots'],
        ]);

        $filesToDelete = array_values(
            array_diff(
                array_unique($filesToDelete),
                $activeFiles
            )
        );

        $redirect = redirect()
            ->route('feature-settings.index')
            ->with('success', 'Feature announcement updated successfully.');

        try {

            if (!empty($filesToDelete)) {

                if (!$disk->delete($filesToDelete)) {
                    return $redirect->with(
                        'warning',
                        'Feature updated, but some old image files could not be deleted.'
                    );
                }
            }

        } catch (\Throwable $exception) {

            report($exception);

            return $redirect->with(
                'warning',
                'Feature updated, but some old image files could not be deleted.'
            );
        }

        return $redirect;
    }

    /**
     * Delete a feature announcement.
     */
    public function destroy(FeatureUpdate $featureUpdate)
    {
        if ($featureUpdate->cover_image) {
            Storage::disk('public')->delete($featureUpdate->cover_image);
        }

        foreach ($featureUpdate->screenshots ?? [] as $image) {
            Storage::disk('public')->delete($image);
        }

        $featureUpdate->delete();

        return redirect()
            ->route('feature-settings.index')
            ->with('success', 'Feature announcement deleted successfully.');
    }

    /**
     * Generate a unique slug.
     */
    private function generateUniqueSlug(string $title): string
    {
        $slug = Str::slug($title) ?: 'feature-update';
        $originalSlug = $slug;
        $counter = 1;

        while (FeatureUpdate::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $counter++;
        }

        return $slug;
    }
}
