@if(isset($pendingFeatureUpdates) && $pendingFeatureUpdates->isNotEmpty())

<div
    class="modal fixed inset-0 z-[70] items-center justify-center overflow-y-auto flex"
    data-feature-tour-modal
>
    {{-- Backdrop - clicking outside should not close the modal --}}
    <div
        class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70"
    ></div>

    <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">

        <div class="relative z-10 flex max-h-[90vh] w-full max-w-5xl flex-col overflow-hidden rounded-[8px] bg-white shadow-2xl dark:bg-darkblack-600">

            {{-- Header --}}
            <div class="flex flex-shrink-0 items-center justify-between border-b border-bgray-200 px-5 py-4 dark:border-darkblack-400 sm:px-6">

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-success-300">
                        What's New in PMS
                    </p>

                    <h3 class="mt-1 text-lg font-semibold text-bgray-900 dark:text-white">
                        Discover the latest updates
                    </h3>
                </div>

                <button
                    type="button"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-transparent bg-bgray-100 text-bgray-700 transition duration-200 hover:border-red-200 hover:bg-red-50 hover:text-red-500 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:border-red-900/40 dark:hover:bg-darkblack-400 dark:hover:text-red-300"
                    data-feature-tour-close
                >
                    ✕
                </button>

            </div>

            {{-- Scrollable Content --}}
            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6"
                data-feature-tour-content>

                @foreach($pendingFeatureUpdates as $index => $feature)

                    <div class="feature-tour-slide  {{ $index === 0 ? '' : 'hidden' }}"
                        data-index="{{ $index }}"
                        data-feature-id="{{ $feature->id }}">

                        {{-- Feature Header --}}
                        <div class="space-y-3 border-b border-bgray-200 pb-5 dark:border-darkblack-400">

                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-md bg-success-50 px-3 py-1 text-xs font-semibold text-success-300">
                                    <i class="fa-solid fa-sparkles mr-1"></i>
                                    {{ ucwords(str_replace('_', ' ', $feature->feature_type)) }}
                                </span>

                                @if($feature->module_name)
                                    <span class="rounded-md bg-bgray-100 px-2.5 py-1 text-xs font-medium text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                                        {{ $feature->module_name }}
                                    </span>
                                @endif
                            </div>

                            <h2 class="text-xl font-bold leading-snug text-bgray-900 dark:text-white sm:text-2xl">
                                {{ $feature->title }}
                            </h2>

                            @if($feature->short_description)
                                <p class="border-l-2 border-success-300 pl-3 text-sm leading-6 text-bgray-600 dark:text-bgray-300">
                                    {{ $feature->short_description }}
                                </p>
                            @endif

                        </div>

                        {{-- Cover Image --}}
                        @if($feature->cover_image)
                            <div class="overflow-hidden rounded-lg border border-bgray-200 dark:border-darkblack-400">
                                <img
                                    src="{{ asset('storage/' . $feature->cover_image) }}"
                                    alt="{{ $feature->title }}"
                                    class="max-h-[280px] w-full object-contain"
                                >
                            </div>
                        @endif

                        {{-- Description --}}
                        @if($feature->description)
                            <div class="feature-tour-rich-content ql-editor text-bgray-700 dark:text-bgray-300">
                                {!! $feature->description !!}
                            </div>
                        @endif

                        {{-- Instructions --}}
                        @if($feature->instructions)
                            <div class="rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">

                                <div class="mb-3 flex items-center gap-2">
                                    <i class="fa-solid fa-circle-info text-success-300"></i>

                                    <h4 class="text-sm font-semibold text-bgray-900 dark:text-white">
                                        How to use
                                    </h4>
                                </div>

                                <div class="feature-tour-rich-content ql-editor text-bgray-700 dark:text-bgray-300">
                                    {!! $feature->instructions !!}
                                </div>

                            </div>
                        @endif

                        {{-- Screenshots --}}
                        @if(!empty($feature->screenshots))
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                                @foreach($feature->screenshots as $screenshot)
                                    <div class="overflow-hidden rounded-lg border border-bgray-200 dark:border-darkblack-400">
                                        <img
                                            src="{{ asset('storage/' . $screenshot) }}"
                                            alt="Feature screenshot"
                                            class="w-full object-contain"
                                        >
                                    </div>
                                @endforeach

                            </div>
                        @endif

                        {{-- Video --}}
                        @if($feature->video_url)
                            <a href="{{ $feature->video_url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-2 text-sm font-semibold text-success-300 transition hover:text-success-400">

                                <i class="fa-solid fa-circle-play"></i>
                                Watch feature video

                            </a>
                        @endif

                    </div>

                @endforeach

            </div>

            {{-- Footer --}}
            <div class="flex flex-shrink-0 flex-wrap items-center justify-between gap-3 border-t border-bgray-200 px-5 py-4 dark:border-darkblack-400 sm:px-6">

                <div class="flex items-center gap-3">
                    <p
                        class="text-xs text-bgray-500 dark:text-bgray-400"
                        data-feature-tour-counter
                    >
                        1 of {{ $pendingFeatureUpdates->count() }}
                    </p>

                    <button
                        type="button"
                        class="mt-1 text-sm font-medium rounded-lg border border-bgray-300 bg-white px-5 py-2 text-bgray-700 transition duration-200 hover:border-bgray-400 hover:bg-bgray-100 hover:text-bgray-900 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:border-darkblack-300"
                        data-feature-tour-skip
                    >
                        Skip for now
                    </button>
                </div>

                <div class="flex items-center gap-2">

                    <button
                        type="button"
                        class="hidden rounded-lg border border-bgray-200 bg-white px-4 py-2 text-sm font-medium text-bgray-700 transition hover:border-bgray-300 hover:text-bgray-900 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300"
                        data-feature-tour-previous
                    >
                        Previous
                    </button>

                    <button
                        type="button"
                        class="rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400"
                        data-feature-tour-next
                    >
                        Next
                    </button>

                    <button
                        type="button"
                        class="hidden rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-50"
                        data-feature-tour-got-it
                    >
                        Got it
                    </button>

                </div>

            </div>

        </div>
    </div>
</div>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const modal = document.querySelector('[data-feature-tour-modal]');

    if (!modal) return;

    modal.querySelectorAll('.feature-tour-rich-content').forEach(content => {

        const isEmptyParagraph = element =>
            element?.tagName === 'P' &&
            !element.textContent.trim() &&
            Array.from(element.children).every(child => child.tagName === 'BR');

        while (isEmptyParagraph(content.firstElementChild)) {
            content.firstElementChild.remove();
        }

        while (isEmptyParagraph(content.lastElementChild)) {
            content.lastElementChild.remove();
        }

        });

    const slides = Array.from(
        modal.querySelectorAll('.feature-tour-slide')
    );

    if (!slides.length) return;

    let currentIndex = 0;
    let isSaving = false;

    const previousButton = modal.querySelector('[data-feature-tour-previous]');
    const nextButton = modal.querySelector('[data-feature-tour-next]');
    const gotItButton = modal.querySelector('[data-feature-tour-got-it]');
    const skipButton = modal.querySelector('[data-feature-tour-skip]');
    const closeButtons = modal.querySelectorAll('[data-feature-tour-close]');
    const counter = modal.querySelector('[data-feature-tour-counter]');

    function showSlide(index) {

        currentIndex = index;

        slides.forEach((slide, i) => {
            slide.classList.toggle('hidden', i !== index);
        });

        counter.textContent = `${index + 1} of ${slides.length}`;

        previousButton.classList.toggle('hidden', index === 0);
        nextButton.classList.toggle('hidden', index === slides.length - 1);
        gotItButton.classList.toggle('hidden', index !== slides.length - 1);
    }

    function closeTour() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    /**
     * Save the status of all features currently displayed in the modal.
     *
     * acknowledge = Got it
     * skip = Skip for now / Close button
     */
    async function saveFeatureUpdates(action) {

        if (isSaving) return;

        isSaving = true;

        gotItButton.disabled = true;
        skipButton.disabled = true;
        previousButton.disabled = true;
        nextButton.disabled = true;

        closeButtons.forEach(button => {
            button.disabled = true;
        });

        try {

            const csrfToken = document.querySelector(
                'meta[name="csrf-token"]'
            )?.content;

            if (!csrfToken) {
                throw new Error('CSRF token not found.');
            }

            // Save the status for every pending feature in this modal.
            for (const slide of slides) {

                const featureId = slide.dataset.featureId;

                const response = await fetch(
                    `/feature-updates/${featureId}/${action}`,
                    {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({})
                    }
                );

                if (!response.ok) {
                    throw new Error(
                        `Unable to save feature ${featureId}.`
                    );
                }

                const result = await response.json();

                if (!result.success) {
                    throw new Error('Unable to save feature status.');
                }
            }

            // Close only after all feature statuses are saved.
            closeTour();

        } catch (error) {

            console.error('Feature update status error:', error);

            alert(
                'Unable to save the feature update status. Please try again.'
            );

        } finally {

            isSaving = false;

            gotItButton.disabled = false;
            skipButton.disabled = false;
            previousButton.disabled = false;
            nextButton.disabled = false;

            closeButtons.forEach(button => {
                button.disabled = false;
            });
        }
    }

    // Next feature
    nextButton.addEventListener('click', function () {

        if (currentIndex < slides.length - 1) {
            showSlide(currentIndex + 1);
        }

    });

    // Previous feature
    previousButton.addEventListener('click', function () {

        if (currentIndex > 0) {
            showSlide(currentIndex - 1);
        }

    });

    // Got it: mark all displayed features as read.
    gotItButton.addEventListener('click', function () {
        saveFeatureUpdates('acknowledge');
    });

    // Skip for now: dismiss all displayed features but keep them unread.
    skipButton.addEventListener('click', function () {
        saveFeatureUpdates('skip');
    });

    // Close button and backdrop: dismiss all displayed features but keep them unread.
    closeButtons.forEach(button => {

        button.addEventListener('click', function () {
            saveFeatureUpdates('skip');
        });

    });

    // Show the first feature.
    showSlide(0);

    modal.classList.remove('hidden');
    modal.classList.add('flex');

});

</script>

@endif
