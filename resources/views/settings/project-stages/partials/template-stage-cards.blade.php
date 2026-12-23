@foreach ($items as $index => $item)
    @include('settings.project-stages.partials.template-stage-card', [
        'item' => $item,
        'index' => $index,
        'canEditStageSettings' => $canEditStageSettings ?? false,
    ])
@endforeach
