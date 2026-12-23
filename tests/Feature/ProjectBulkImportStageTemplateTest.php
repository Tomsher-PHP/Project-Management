<?php

namespace Tests\Feature;

use App\Jobs\ProcessProjectImportJob;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectStageHistory;
use App\Models\ProjectStageRoadmap;
use App\Models\ProjectStatus;
use App\Models\StageTemplate;
use App\Models\User;
use App\Services\ProjectBulkImportValidator;
use App\Services\ProjectImportTrackingManager;
use App\Services\ProjectStageRoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProjectBulkImportStageTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Customer $customer;
    private ProjectStatus $status;
    private ProjectStage $stageA;
    private ProjectStage $stageB;
    private StageTemplate $defaultTemplate;
    private StageTemplate $validTemplate;
    private StageTemplate $inactiveTemplate;
    private StageTemplate $deletedTemplate;
    private StageTemplate $emptyTemplate;

    protected function setUp(): void
    {
        $compiledViewsPath = sys_get_temp_dir() . '/pm_test_views';
        if (! is_dir($compiledViewsPath)) {
            mkdir($compiledViewsPath, 0777, true);
        }
        putenv("VIEW_COMPILED_PATH={$compiledViewsPath}");
        $_ENV['VIEW_COMPILED_PATH'] = $compiledViewsPath;
        $_SERVER['VIEW_COMPILED_PATH'] = $compiledViewsPath;

        parent::setUp();

        $this->user = User::factory()->create();
        foreach (['project.view', 'project.view_all_projects', 'project.create', 'project.edit'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            $this->user->givePermissionTo($perm);
        }

        $this->customer = Customer::create([
            'customer_code' => 'CUST-IMP-01',
            'name' => 'Import Customer',
            'email' => 'import@example.com',
            'is_active' => true,
        ]);

        $this->status = ProjectStatus::create([
            'name' => 'In Progress',
            'code' => ProjectStatus::generateUniqueCode(),
            'color' => '#3B82F6',
            'type' => ProjectStatus::TYPE_IN_PROGRESS,
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->stageA = ProjectStage::create([
            'name' => 'Planning',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#111111',
            'sort_order' => 1,
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->stageB = ProjectStage::create([
            'name' => 'Handover',
            'code' => ProjectStage::generateUniqueCode(),
            'color' => '#222222',
            'sort_order' => 2,
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->defaultTemplate = StageTemplate::create([
            'name' => 'General Project',
            'is_default' => true,
            'is_active' => true,
        ]);
        $this->defaultTemplate->items()->create(['project_stage_id' => $this->stageA->id, 'sort_order' => 1]);

        $this->validTemplate = StageTemplate::create([
            'name' => 'Website Delivery',
            'is_default' => false,
            'is_active' => true,
        ]);
        $this->validTemplate->items()->create(['project_stage_id' => $this->stageA->id, 'sort_order' => 1]);
        $this->validTemplate->items()->create(['project_stage_id' => $this->stageB->id, 'sort_order' => 2]);

        $this->inactiveTemplate = StageTemplate::create([
            'name' => 'Inactive Template',
            'is_default' => false,
            'is_active' => false,
        ]);
        $this->inactiveTemplate->items()->create(['project_stage_id' => $this->stageA->id, 'sort_order' => 1]);

        $this->deletedTemplate = StageTemplate::create([
            'name' => 'Deleted Template',
            'is_default' => false,
            'is_active' => true,
        ]);
        $this->deletedTemplate->items()->create(['project_stage_id' => $this->stageA->id, 'sort_order' => 1]);
        $this->deletedTemplate->delete();

        $this->emptyTemplate = StageTemplate::create([
            'name' => 'Empty Template',
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    private function createWorkbook(array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(ProjectBulkImportValidator::WORKSHEET_NAME);

        foreach (ProjectBulkImportValidator::EXPECTED_HEADERS as $col => $header) {
            $sheet->setCellValue("{$col}1", $header);
        }

        foreach ($rows as $idx => $row) {
            $excelRow = $idx + 2;
            foreach ($row as $col => $value) {
                $sheet->setCellValue("{$col}{$excelRow}", $value);
            }
        }

        $path = sys_get_temp_dir() . '/bulk_import_stage_template_' . uniqid('', true) . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    public function test_bulk_import_allocates_valid_template_ignores_invalid_and_skips_update_template(): void
    {
        // Existing project with allocated template and active stage + history
        $existingProject = Project::create([
            'project_code' => Project::generateProjectCode(),
            'name' => 'Existing Import Target',
            'customer_id' => $this->customer->id,
            'project_flow' => 'agile',
            'priority' => 'medium',
            'status_id' => $this->status->id,
            'project_stage_id' => null,
        ]);
        app(ProjectStageRoadmapService::class)->allocateTemplate($existingProject, $this->defaultTemplate->id);
        $existingProject->update(['project_stage_id' => $this->stageA->id]);
        ProjectStageHistory::create([
            'project_id' => $existingProject->id,
            'from_stage_id' => null,
            'stage_id' => $this->stageA->id,
            'added_by' => $this->user->id,
        ]);

        $workbook = $this->createWorkbook([
            // Row 2: Valid active Stage Template
            [
                'B' => 'Import Valid Template',
                'C' => $this->customer->customer_code,
                'D' => 'agile',
                'E' => 'high',
                'G' => 'Website Delivery',
            ],
            // Row 3: Invalid template name -> succeeds without template
            [
                'B' => 'Import Invalid Template',
                'C' => $this->customer->customer_code,
                'D' => 'agile',
                'E' => 'medium',
                'G' => 'Nonexistent Template',
            ],
            // Row 4: Inactive template -> succeeds without template
            [
                'B' => 'Import Inactive Template',
                'C' => $this->customer->customer_code,
                'D' => 'agile',
                'E' => 'medium',
                'G' => 'Inactive Template',
            ],
            // Row 5: Deleted template -> succeeds without template
            [
                'B' => 'Import Deleted Template',
                'C' => $this->customer->customer_code,
                'D' => 'agile',
                'E' => 'medium',
                'G' => 'Deleted Template',
            ],
            // Row 6: Empty template (no items) -> succeeds without template
            [
                'B' => 'Import Empty Template',
                'C' => $this->customer->customer_code,
                'D' => 'agile',
                'E' => 'medium',
                'G' => 'Empty Template',
            ],
            // Row 7: Blank template -> succeeds without auto-allocating default template
            [
                'B' => 'Import Blank Template',
                'C' => $this->customer->customer_code,
                'D' => 'agile',
                'E' => 'low',
                'G' => '',
            ],
            // Row 8: Update existing project with different Stage Template -> completely ignored
            [
                'A' => $existingProject->project_code,
                'B' => 'Existing Import Target Renamed',
                'G' => 'Website Delivery',
            ],
        ]);

        try {
            $validator = app(ProjectBulkImportValidator::class);
            $validation = $validator->validate($workbook, $this->user);

            $this->assertTrue($validation['is_valid_structure']);
            $this->assertTrue($validation['is_all_valid']);
            $this->assertSame(7, $validation['valid_rows_count']);

            $trackingManager = app(ProjectImportTrackingManager::class);
            $importId = (string) Str::uuid();
            $storedPath = $trackingManager->getImportDirectory($importId) . '/source.xlsx';
            Storage::disk(ProjectImportTrackingManager::DISK)->put($storedPath, file_get_contents($workbook));

            $trackingManager->initTracking(
                importId: $importId,
                moduleKey: 'projects',
                fileName: basename($workbook),
                filePath: $storedPath,
                userId: $this->user->id
            );

            Auth::logout();
            ProcessProjectImportJob::dispatchSync($importId);
            $meta = $trackingManager->getTracking($importId);
            $trackingManager->deleteTrackingDirectory($importId);
        } finally {
            @unlink($workbook);
        }

        $this->assertSame(6, $meta['created_rows']);
        $this->assertSame(1, $meta['updated_rows']);
        $this->assertSame(0, $meta['failed_rows']);

        // Valid template project
        $validProject = Project::where('name', 'Import Valid Template')->firstOrFail();
        $this->assertNull($validProject->project_stage_id);
        $this->assertSame($this->validTemplate->id, $validProject->stage_template_id);
        $this->assertSame('Website Delivery', $validProject->stage_template_name);
        $this->assertSame(['Planning', 'Handover'], $validProject->stageRoadmaps()->pluck('stage_name')->all());
        $this->assertSame(0, ProjectStageHistory::where('project_id', $validProject->id)->count());

        // Invalid / inactive / deleted / empty / blank template projects
        foreach ([
            'Import Invalid Template',
            'Import Inactive Template',
            'Import Deleted Template',
            'Import Empty Template',
            'Import Blank Template',
        ] as $name) {
            $proj = Project::where('name', $name)->firstOrFail();
            $this->assertNull($proj->project_stage_id, "Expected null project_stage_id for {$name}");
            $this->assertNull($proj->stage_template_id, "Expected null stage_template_id for {$name}");
            $this->assertNull($proj->stage_template_name, "Expected null stage_template_name for {$name}");
            $this->assertSame(0, ProjectStageRoadmap::where('project_id', $proj->id)->count(), "Expected 0 roadmaps for {$name}");
            $this->assertSame(0, ProjectStageHistory::where('project_id', $proj->id)->count(), "Expected 0 stage histories for {$name}");
        }

        // Existing project update preserved template, roadmap, stage, and history
        $existingProject->refresh();
        $this->assertSame('Existing Import Target Renamed', $existingProject->name);
        $this->assertSame($this->defaultTemplate->id, $existingProject->stage_template_id);
        $this->assertSame('General Project', $existingProject->stage_template_name);
        $this->assertSame($this->stageA->id, $existingProject->project_stage_id);
        $this->assertSame(['Planning'], $existingProject->stageRoadmaps()->pluck('stage_name')->all());
        $this->assertSame(1, $existingProject->stageHistories()->count());
    }
}
