<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectStageRequest;
use App\Http\Requests\StageTemplateItemsRequest;
use App\Http\Requests\StageTemplateRequest;
use App\Models\ProjectStage;
use App\Models\StageTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ProjectStageController extends Controller
{
    protected string $pageTitle;

    public function __construct()
    {
        $this->pageTitle = 'Project Stages';
        view()->share(['pageTitle' => $this->pageTitle]);
    }

    public function index(Request $request)
    {
        $perPage = $request->input('per_page', config('constants.per_page_count'));

        $projectStagesQuery = ProjectStage::filter($request->all());
        if ($request->filled('sort_by')) {
            $projectStagesQuery->sort($request->all());
        } else {
            $projectStagesQuery->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
        }

        $projectStages = $projectStagesQuery->paginate($perPage)->withQueryString();
        $nextSortOrder = ((int) ProjectStage::max('sort_order')) + 1;

        $stageTemplates = StageTemplate::query()
            ->with(['items.projectStage'])
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $activeMasterStages = ProjectStage::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'color', 'sort_order', 'is_default', 'is_active']);

        $requestedTemplateId = $request->integer('template_id');
        $selectedTemplate = $requestedTemplateId
            ? $stageTemplates->firstWhere('id', $requestedTemplateId)
            : null;
        if (! $selectedTemplate) {
            $selectedTemplate = $stageTemplates->firstWhere('is_default', true)
                ?? $stageTemplates->first();
        }

        $templatesPayload = $stageTemplates
            ->map(fn(StageTemplate $template) => $this->formatTemplatePayload($template))
            ->values()
            ->all();

        return view('settings.project-stages.index', compact(
            'projectStages',
            'perPage',
            'nextSortOrder',
            'stageTemplates',
            'activeMasterStages',
            'selectedTemplate',
            'templatesPayload'
        ));
    }

    public function store(ProjectStageRequest $request)
    {
        $data = $request->validated();
        $data['code'] = $data['code'] ?? ProjectStage::generateUniqueCode();
        $data['is_default'] = $request->boolean('is_default');

        $projectStage = DB::transaction(function () use ($data) {
            if ($data['is_default']) {
                $this->clearExistingDefaults();
            }

            return ProjectStage::create($data);
        });

        return response()->json([
            'status' => true,
            'message' => 'Project stage created successfully.',
            'data' => $projectStage
        ]);
    }

    public function update(ProjectStageRequest $request, ProjectStage $projectStage)
    {
        $data = $request->validated();
        if (empty($projectStage->code) || ! preg_match('/^\d{6}$/', (string) $projectStage->code)) {
            $data['code'] = ProjectStage::generateUniqueCode();
        }
        $data['is_default'] = $request->boolean('is_default');

        $projectStage = DB::transaction(function () use ($projectStage, $data) {
            if ($data['is_default']) {
                $this->clearExistingDefaults($projectStage->id);
            }

            $projectStage->update($data);

            return $projectStage->refresh();
        });

        return response()->json([
            'status' => true,
            'message' => 'Project stage updated successfully.',
            'data' => $projectStage
        ]);
    }

    public function destroy(ProjectStage $projectStage)
    {
        if ($projectStage->is_system) {
            return redirect()
                ->route('settings.project_stages.index')
                ->with('error', 'System project stage cannot be deleted.');
        }

        $projectStage->delete();

        return redirect()
            ->route('settings.project-stages.index')
            ->with('success', 'Project stage deleted successfully.');
    }

    public function toggleStatus(Request $request)
    {
        $projectStage = ProjectStage::findOrFail($request->id);
        $projectStage->is_active = !$projectStage->is_active;
        $projectStage->save();

        return response()->json([
            'success' => true,
            'is_active' => $projectStage->is_active,
            'message' => 'Status updated successfully'
        ], Response::HTTP_OK);
    }

    protected function clearExistingDefaults(?int $exceptId = null): void
    {
        $query = ProjectStage::query();

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        $query->update([
            'is_default' => false,
        ]);
    }

    public function storeTemplate(StageTemplateRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;
        $isDefault = $isActive && $request->boolean('is_default');
        $stageIds = array_values(array_map('intval', $validated['stage_ids']));

        $template = DB::transaction(function () use ($validated, $isActive, $isDefault, $stageIds) {
            if ($isDefault) {
                $this->clearExistingDefaultTemplates();
            }

            $template = StageTemplate::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_active' => $isActive,
                'is_default' => $isDefault,
            ]);

            $this->replaceTemplateItems($template, $stageIds);

            return $template->load(['items.projectStage']);
        });

        return response()->json([
            'status' => true,
            'message' => 'Stage template created successfully.',
            'data' => $this->formatTemplatePayload($template),
        ], Response::HTTP_CREATED);
    }

    public function updateTemplate(StageTemplateRequest $request, StageTemplate $stageTemplate): JsonResponse
    {
        $validated = $request->validated();
        $isActive = $request->has('is_active') ? $request->boolean('is_active') : $stageTemplate->is_active;
        $isDefault = $isActive && $request->boolean('is_default');

        $template = DB::transaction(function () use ($stageTemplate, $validated, $isActive, $isDefault) {
            if ($isDefault) {
                $this->clearExistingDefaultTemplates($stageTemplate->id);
            }

            $stageTemplate->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_active' => $isActive,
                'is_default' => $isDefault,
            ]);

            return $stageTemplate->refresh()->load(['items.projectStage']);
        });

        return response()->json([
            'status' => true,
            'message' => 'Stage template updated successfully.',
            'data' => $this->formatTemplatePayload($template),
        ]);
    }

    public function destroyTemplate(Request $request, StageTemplate $stageTemplate)
    {
        $stageTemplate->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => true,
                'message' => 'Stage template deleted successfully.',
            ]);
        }

        return redirect()
            ->route('settings.project-stages.index')
            ->with('success', 'Stage template deleted successfully.');
    }

    public function toggleTemplateStatus(StageTemplate $stageTemplate): JsonResponse
    {
        $template = DB::transaction(function () use ($stageTemplate) {
            $newActive = ! $stageTemplate->is_active;
            $stageTemplate->is_active = $newActive;

            if (! $newActive && $stageTemplate->is_default) {
                $stageTemplate->is_default = false;
            }

            $stageTemplate->save();

            return $stageTemplate->refresh()->load(['items.projectStage']);
        });

        return response()->json([
            'success' => true,
            'status' => true,
            'is_active' => $template->is_active,
            'is_default' => $template->is_default,
            'message' => 'Template status updated successfully.',
            'data' => $this->formatTemplatePayload($template),
        ], Response::HTTP_OK);
    }

    public function syncTemplateItems(StageTemplateItemsRequest $request, StageTemplate $stageTemplate): JsonResponse
    {
        $stageIds = array_values(array_map('intval', $request->validated()['stage_ids']));

        $template = DB::transaction(function () use ($stageTemplate, $stageIds) {
            $this->replaceTemplateItems($stageTemplate, $stageIds);

            return $stageTemplate->refresh()->load(['items.projectStage']);
        });

        return response()->json([
            'status' => true,
            'message' => 'Template stages saved successfully.',
            'data' => $this->formatTemplatePayload($template),
        ]);
    }

    protected function replaceTemplateItems(StageTemplate $template, array $stageIds): void
    {
        $template->items()->delete();

        foreach ($stageIds as $index => $stageId) {
            $template->items()->create([
                'project_stage_id' => $stageId,
                'sort_order' => $index + 1,
            ]);
        }
    }

    protected function clearExistingDefaultTemplates(?int $exceptId = null): void
    {
        $query = StageTemplate::query();

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        $query->update([
            'is_default' => false,
        ]);
    }

    protected function formatTemplatePayload(StageTemplate $template): array
    {
        $template->loadMissing(['items.projectStage']);

        $items = $template->items->map(function ($item) {
            $stage = $item->projectStage;

            return [
                'id' => $item->id,
                'project_stage_id' => $item->project_stage_id,
                'sort_order' => $item->sort_order,
                'name' => $stage?->name ?? 'Unknown Stage',
                'code' => $stage?->code ?? '--',
                'color' => $stage?->color ?: '#9CA3AF',
                'is_active' => (bool) ($stage?->is_active ?? false),
                'is_trashed' => (bool) ($stage?->trashed() ?? false),
            ];
        })->values()->all();

        $canEditStageSettings = auth()->user()?->can('project_settings.edit') ?? false;

        return [
            'id' => $template->id,
            'name' => $template->name,
            'description' => $template->description,
            'is_default' => (bool) $template->is_default,
            'is_active' => (bool) $template->is_active,
            'update_url' => route('settings.project_stages.templates.update', $template->id),
            'destroy_url' => route('settings.project_stages.templates.destroy', $template->id),
            'toggle_status_url' => route('settings.project_stages.templates.toggleStatus', $template->id),
            'sync_items_url' => route('settings.project_stages.templates.syncItems', $template->id),
            'items' => $items,
            'items_html' => view('settings.project-stages.partials.template-stage-cards', [
                'items' => $items,
                'canEditStageSettings' => $canEditStageSettings,
            ])->render(),
        ];
    }
}
