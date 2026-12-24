@php
    $featureUpdate = $featureUpdate ?? null;

    $isEdit = $featureUpdate !== null;

    $currentScreenshots = $featureUpdate?->screenshots ?? [];
    $removedScreenshots = (array) old('remove_screenshots', []);
@endphp


<div class="space-y-6">

    <div>
        <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
            Feature Title <span class="text-red-500">*</span>
        </label>
        <input type="text" name="title"
            value="{{ old('title', $featureUpdate->title ?? '') }}"
            required maxlength="255"
            placeholder="e.g. Developer Notes"
            class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0
                    bg-white text-gray-900 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400
                       @error('title') border-red-500 focus:ring-red-500 focus:border-red-500 @enderror">
        @error('title') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
            Short Description
        </label>
        <textarea name="short_description" rows="2"
            placeholder="A short summary of this announcement..."
            class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0
                    bg-white text-gray-900 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400
                       @error('short_description') border-red-500 focus:ring-red-500 focus:border-red-500 @enderror">{{ old('short_description', $featureUpdate->short_description ?? '') }}</textarea>
        @error('short_description') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
    </div>

    <div data-feature-quill>
        <label class="mb-2 block text-sm font-medium text-bgray-700 dark:text-bgray-300">
            Full Description
        </label>

        <input type="hidden" name="description" data-quill-input
            value="{{ old('description', $featureUpdate->description ?? '') }}">

        <div class="custom-quill-wrapper rounded-lg border border-gray-300 dark:border-darkblack-400 overflow-hidden">
            <div id="feature_description_editor"
                data-quill-editor
                data-placeholder="Explain what the feature does..."
                class="h-44 bg-white dark:bg-darkblack-500 dark:text-white">
            </div>
        </div>

        @error('description')
            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
        @enderror
    </div>

    <div data-feature-quill>
        <label class="mb-2 block text-sm font-medium text-bgray-700 dark:text-bgray-300">
            Instructions / How to Use
        </label>

        <input type="hidden" name="instructions" data-quill-input
            value="{{ old('instructions', $featureUpdate->instructions ?? '') }}">

        <div class="custom-quill-wrapper rounded-lg border border-gray-300 dark:border-darkblack-400 overflow-hidden">
            <div id="feature_instructions_editor"
                data-quill-editor
                data-placeholder="Explain how users can access and use this feature..."
                class="h-44 bg-white dark:bg-darkblack-500 dark:text-white">
            </div>
        </div>

        @error('instructions')
            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
        @enderror
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Feature Type <span class="text-red-500">*</span>
            </label>
            <select name="feature_type" required
                class="tom-select w-full">
                @foreach([
                    'new_feature' => 'New Feature',
                    'improvement' => 'Improvement',
                    'important_update' => 'Important Update',
                    'bug_fix' => 'Bug Fix',
                ] as $value => $label)
                    <option value="{{ $value }}"
                        @selected(old('feature_type', $featureUpdate->feature_type ?? 'new_feature') === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
            @error('feature_type') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Module Name
            </label>
            <input type="text" name="module_name"
                value="{{ old('module_name', $featureUpdate->module_name ?? '') }}"
                placeholder="e.g. Task Management"
                class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0
                    bg-white text-gray-900 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400
                       @error('module_name') border-red-500 focus:ring-red-500 focus:border-red-500 @enderror">
            @error('module_name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        {{-- <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Icon (optional)
            </label>
            <input type="text" name="icon"
                value="{{ old('icon', $featureUpdate->icon ?? '') }}"
                placeholder="e.g. fa-solid fa-list-check"
                class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0
                    bg-white text-gray-900 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400
                       @error('icon') border-red-500 focus:ring-red-500 focus:border-red-500 @enderror">
            @error('icon') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div> --}}

        <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Priority <span class="text-red-500">*</span>
            </label>
            <select name="priority" required
                class="tom-select w-full">
                @foreach(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'] as $value => $label)
                    <option value="{{ $value }}"
                        @selected(old('priority', $featureUpdate->priority ?? 'normal') === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
            @error('priority') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        {{-- <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Visibility
            </label>
            <select name="target_type"
                class="tom-select w-full">
                <option value="all" @selected(old('target_type', $featureUpdate->target_type ?? 'all') === 'all')>
                    All users
                </option>
                <option value="roles" @selected(old('target_type', $featureUpdate->target_type ?? 'all') === 'roles')>
                    Selected roles
                </option>
                <option value="users" @selected(old('target_type', $featureUpdate->target_type ?? 'all') === 'users')>
                    Selected users
                </option>
            </select>
            <p class="text-xs text-gray-500 mt-1">
                Targeting is intended for the login tour. The Help Center will show all published announcements to all users.
            </p>
            @error('target_type') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div> --}}

        <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Publish Status <span class="text-red-500">*</span>
            </label>
            <select name="status" required
                class="tom-select w-full">
                @foreach(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'] as $value => $label)
                    <option value="{{ $value }}"
                        @selected(old('status', $featureUpdate->status ?? 'draft') === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
            @error('status') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Publish Date
            </label>
            <input type="date" name="publish_at"
                value="{{ old('publish_at', isset($featureUpdate?->publish_at) ? $featureUpdate->publish_at->format('Y-m-d') : '') }}"
                class="datepicker w-full rounded-lg border border-gray-300 p-2.5 text-sm focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white">
            @error('publish_at') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Expiry Date
            </label>
            <input type="date" name="expires_at"
                value="{{ old('expires_at', isset($featureUpdate?->expires_at) ? $featureUpdate->expires_at->format('Y-m-d') : '') }}"
                class="datepicker w-full rounded-lg border border-gray-300 p-2.5 text-sm focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white">
            @error('expires_at') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

        {{-- Cover Image --}}
        <div>
            <label for="cover_image"
                class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Cover Image
            </label>

            @if($isEdit && $featureUpdate->cover_image)
                <div class="mb-3 inline-block rounded-lg border border-gray-200 p-2 dark:border-darkblack-400">

                    <img src="{{ asset('storage/' . $featureUpdate->cover_image) }}"
                        alt="Current cover image"
                        class="max-h-40 rounded-md object-contain">

                    <label class="mt-2 flex cursor-pointer items-center gap-2 text-xs font-medium text-red-500">
                        <input type="checkbox"
                            name="remove_cover_image"
                            value="1"
                            @checked(old('remove_cover_image', false))>

                        <i class="fa-solid fa-trash-can"></i>
                        Remove image
                    </label>

                </div>
            @endif

            <input type="file"
                id="cover_image"
                name="cover_image"
                accept="image/*"
                class="feature-image-upload">

            <p class="mt-1 text-xs text-gray-500">
                Maximum file size: 5 MB.
            </p>

            @error('cover_image')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror

        </div>

        {{-- Screenshots --}}
        <div>
            <label for="screenshots"
                class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
                Screenshots
            </label>

            @if($isEdit && count($currentScreenshots))

                <div class="mb-3 flex flex-wrap gap-3">

                    @foreach($currentScreenshots as $screenshot)

                        <div class="w-32 overflow-hidden rounded-lg border border-gray-200 dark:border-darkblack-400">

                            <img src="{{ asset('storage/' . $screenshot) }}"
                                alt="Feature screenshot"
                                class="h-24 w-full object-cover">

                            <label class="flex cursor-pointer items-center justify-center gap-1.5 bg-red-50 px-2 py-2 text-xs font-medium text-red-500 dark:bg-darkblack-500">

                                <input type="checkbox"
                                    name="remove_screenshots[]"
                                    value="{{ $screenshot }}"
                                    @checked(in_array($screenshot, $removedScreenshots, true))>

                                Remove

                            </label>

                        </div>

                    @endforeach

                </div>

            @endif

            <input type="file"
                id="screenshots"
                name="screenshots[]"
                accept="image/*"
                multiple
                class="feature-image-upload">

            <p class="mt-1 text-xs text-gray-500">
                Select multiple images. Maximum 5 MB per image.
                Selected removals will be applied when you save.
            </p>

            @error('screenshots')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror

            @error('screenshots.*')
                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror

        </div>

    </div>

    <div>
        <label class="block text-sm font-semibold text-bgray-600 dark:text-bgray-50 mb-2">
            Video URL (optional)
        </label>
        <input type="url" name="video_url"
            value="{{ old('video_url', $featureUpdate->video_url ?? '') }}"
            placeholder="https://www.youtube.com/watch?v=..."
            class="w-full rounded-lg border border-gray-300 p-2 focus:border-success-300 focus:ring-0
                    bg-white text-gray-900 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400
                       @error('video_url') border-red-500 focus:ring-red-500 focus:border-red-500 @enderror">
        @error('video_url') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
    </div>

    <div class="flex items-center gap-3 p-4 w-full rounded-lg border border-gray-300 focus:border-success-300 focus:ring-0
                    bg-white text-gray-900 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400">
        <input type="checkbox" name="is_mandatory" value="1" id="is_mandatory"
            @checked(old('is_mandatory', $featureUpdate->is_mandatory ?? false))
            class=" h-5 w-5 cursor-pointer rounded border border-bgray-400 text-success-300 focus:outline-none focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-600">
        <label for="is_mandatory" class="text-sm text-bgray-600 dark:text-bgray-50">
            <span class="font-semibold block">Mark as important / mandatory</span>
            <span class="text-xs text-gray-500 dark:text-gray-400">
                This flag is stored for future tour behaviour. It does not currently block users from using PMS.
            </span>
        </label>
    </div>

</div>


@push('scripts')
    <script>
        function initFeatureUpdateEditors(root = document) {
            root.querySelectorAll('[data-feature-quill]').forEach(wrapper => {
                const editorElement = wrapper.querySelector('[data-quill-editor]');
                const textarea = wrapper.querySelector('[data-quill-input]');

                if (!editorElement || !textarea || editorElement.__quill) {
                    return;
                }

                const editor = new window.Quill(editorElement, {
                    theme: 'snow',
                    placeholder: editorElement.dataset.placeholder || '',
                    modules: {
                        toolbar: [
                            ['bold', 'italic', 'underline'],
                            [{ list: 'ordered' }, { list: 'bullet' }],
                            [{ header: [1, 2, 3, false] }],
                            ['link']
                        ]
                    }
                });

                editorElement.__quill = editor;

                // Load existing content for edit and validation errors.
                if (textarea.value.trim()) {
                    editor.clipboard.dangerouslyPasteHTML(textarea.value);
                }

                // Synchronize editor content with textarea.
                editor.on('text-change', () => {
                    textarea.value = editor.getText().trim()
                        ? editor.root.innerHTML
                        : '';
                });
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            initFeatureUpdateEditors();
        });
    </script>
@endpush
