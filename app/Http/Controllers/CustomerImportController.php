<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessCustomerImportJob;
use App\Services\CustomerImportService;
use App\Services\ProjectImportTrackingManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class CustomerImportController extends Controller
{
    /**
     * Create a new controller instance with dependencies.
     */
    public function __construct(
        protected CustomerImportService $importService,
        protected ProjectImportTrackingManager $trackingManager
    ) {}

    /**
     * Display the centralized customer import landing page with the selected module interface.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        if (! $this->importService->hasAnyAccessibleModule($user)) {
            abort(403, 'Unauthorized access to the import section.');
        }

        $availableModules = $this->importService->getAccessibleModules($user);
        $requestedKey = $request->query('module');

        if ($requestedKey !== null && $requestedKey !== '') {
            $selectedModule = $this->importService->resolveModule($requestedKey, $user);
            if (! $selectedModule) {
                abort(404, 'The requested import module was not found or is unavailable.');
            }
        } else {
            $defaultKey = $this->importService->getDefaultModuleKey($user);
            $selectedModule = $this->importService->resolveModule($defaultKey, $user);
        }

        $activeImport = null;
        if ($request->filled('import_id')) {
            $importId = (string) $request->query('import_id');
            $tracked = $this->trackingManager->getTracking($importId);

            if ($tracked && ($tracked['module_key'] ?? null) === ($selectedModule['key'] ?? null)) {
                if ((int) ($tracked['user_id'] ?? 0) === (int) $user?->id || ! empty($user?->is_super_admin)) {
                    $activeImport = (object) $tracked;
                }
            }

            if (! $activeImport) {
                session()->flash('warning', 'The requested import results have expired or were not found.');
            }
        }

        return view('customers.import.index', [
            'pageTitle' => 'Import Customers',
            'availableModules' => $availableModules,
            'selectedModule' => $selectedModule,
            'selectedModuleKey' => $selectedModule['key'] ?? null,
            'activeImport' => $activeImport,
        ]);
    }

    /**
     * Download the preconfigured Excel template for the selected customer import module.
     */
    public function downloadTemplate(Request $request, ?string $module = null): BinaryFileResponse
    {
        $user = $request->user();
        $moduleKey = $module ?? $request->query('module');

        $moduleConfig = $this->authorizeModule($user, $moduleKey, 'Unauthorized to download template for this module.');

        $filePath = $this->importService->getTemplateAbsolutePath($moduleKey, $user);
        if (! $filePath || ! file_exists($filePath)) {
            abort(404, 'Import template file was not found on the server.');
        }

        $downloadFilename = $this->importService->getTemplateDownloadFilename($moduleKey, $user)
            ?: basename($filePath);

        return response()->download($filePath, $downloadFilename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Validate uploaded workbook, store it in private storage, and dispatch queued import job.
     */
    public function startImport(Request $request, ?string $module = null): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $moduleKey = $module ?? $request->query('module');

        $moduleConfig = $this->authorizeModule($user, $moduleKey, 'Unauthorized to import records for this module.');

        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx',
                'max:20480',
            ],
        ], [
            'file.required' => 'Please select an Excel (.xlsx) file to import.',
            'file.mimes' => 'The uploaded file must be a valid .xlsx Excel workbook.',
            'file.max' => 'The file size cannot exceed 20 MB.',
        ]);

        $uploadedFile = $request->file('file');

        // Validate workbook structure before queueing
        $validatorClass = $moduleConfig['validator_class'] ?? null;
        if ($validatorClass && class_exists($validatorClass)) {
            $validator = app($validatorClass);
            if (method_exists($validator, 'validateWorkbook')) {
                $structureCheck = $validator->validateWorkbook($uploadedFile);
                if (empty($structureCheck['is_valid_structure'])) {
                    $errorMessage = (string) ($structureCheck['structure_error'] ?? 'Invalid Excel workbook structure.');

                    if ($request->expectsJson()) {
                        return response()->json([
                            'status' => false,
                            'message' => $errorMessage,
                            'errors' => ['file' => [$errorMessage]],
                        ], Response::HTTP_UNPROCESSABLE_ENTITY);
                    }

                    return redirect()
                        ->route('customers.import.index', ['module' => $moduleKey])
                        ->withErrors(['file' => $errorMessage]);
                }
            }
        }

        $importId = (string) Str::uuid();
        $storedDir = $this->trackingManager->getImportDirectory($importId);
        $storedPath = $uploadedFile->storeAs($storedDir, 'source.xlsx', ProjectImportTrackingManager::DISK);

        if ($storedPath === false || ! Storage::disk(ProjectImportTrackingManager::DISK)->exists($storedPath)) {
            throw new RuntimeException('The uploaded import file could not be safely stored.');
        }

        $this->trackingManager->initTracking(
            importId: $importId,
            moduleKey: (string) $moduleKey,
            fileName: $uploadedFile->getClientOriginalName(),
            filePath: $storedPath,
            userId: (int) $user->id
        );

        ProcessCustomerImportJob::dispatch($importId)->afterCommit();

        $message = "The {$moduleConfig['label']} import has been queued and is processing in the background.";

        if ($request->expectsJson()) {
            return response()->json([
                'status' => true,
                'message' => $message,
                'data' => [
                    'id' => $importId,
                    'module_key' => $moduleKey,
                    'status' => ProjectImportTrackingManager::STATUS_PENDING,
                    'file_name' => $uploadedFile->getClientOriginalName(),
                    'status_url' => route('customers.import.status', ['module' => $moduleKey, 'import' => $importId]),
                ],
            ], Response::HTTP_ACCEPTED);
        }

        return redirect()->route('customers.import.index', [
            'module' => $moduleKey,
            'import_id' => $importId,
        ])->with('success', $message);
    }

    /**
     * Retrieve current progress, status, and row-level results for a queued import.
     */
    public function importStatus(Request $request, string $module, string $import): JsonResponse
    {
        $user = $request->user();
        $allModules = $this->importService->getAllModules();

        if (! isset($allModules[$module]) || empty($allModules[$module]['enabled'])) {
            return response()->json([
                'status' => false,
                'message' => 'Import module not found or unavailable.',
            ], Response::HTTP_NOT_FOUND);
        }

        if (! $this->importService->userHasModulePermission($user, $allModules[$module])) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthorized to view import status for this module.',
            ], Response::HTTP_FORBIDDEN);
        }

        $tracking = $this->trackingManager->getTracking($import);
        if (! $tracking || ($tracking['module_key'] ?? '') !== $module) {
            return response()->json([
                'status' => false,
                'expired' => true,
                'message' => 'Import results have expired or were not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ((int) ($tracking['user_id'] ?? 0) !== (int) $user?->id && empty($user?->is_super_admin)) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthorized access to this import record.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isFinished = in_array($tracking['status'], [
            ProjectImportTrackingManager::STATUS_COMPLETED,
            ProjectImportTrackingManager::STATUS_COMPLETED_WITH_ERRORS,
            ProjectImportTrackingManager::STATUS_FAILED,
            ProjectImportTrackingManager::STATUS_INTERRUPTED,
        ], true);

        return response()->json([
            'status' => true,
            'data' => [
                'id' => $tracking['id'],
                'module_key' => $tracking['module_key'],
                'status' => $tracking['status'],
                'file_name' => $tracking['file_name'],
                'total_rows' => $tracking['total_rows'],
                'processed_rows' => $tracking['processed_rows'],
                'successful_rows' => $tracking['successful_rows'],
                'created_rows' => $tracking['created_rows'] ?? 0,
                'updated_rows' => $tracking['updated_rows'] ?? 0,
                'skipped_rows' => $tracking['skipped_rows'] ?? 0,
                'failed_rows' => $tracking['failed_rows'],
                'error_message' => $tracking['error_message'],
                'row_results' => $tracking['row_results'],
                'is_finished' => $isFinished,
                'download_failed_url' => route('customers.import.download.failed', ['module' => $module, 'import' => $tracking['id']]),
                'download_results_url' => route('customers.import.download.results', ['module' => $module, 'import' => $tracking['id']]),
                'created_at' => $tracking['created_at'],
                'completed_at' => $tracking['completed_at'],
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Retrieve recent non-expired customer import history for the authenticated user.
     */
    public function history(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->importService->hasAnyAccessibleModule($user)) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthorized access to import history.',
            ], Response::HTTP_FORBIDDEN);
        }

        $accessibleModuleKeys = array_keys($this->importService->getAccessibleModules($user));
        $history = $this->trackingManager->getTrackingHistory(
            (int) $user->id,
            ! empty($user->is_super_admin),
            $accessibleModuleKeys
        );

        return response()->json([
            'status' => true,
            'data' => $history,
        ], Response::HTTP_OK);
    }

    /**
     * Download the Failed Rows Excel workbook.
     */
    public function downloadFailedRows(Request $request, string $module, string $import): BinaryFileResponse
    {
        $user = $request->user();
        $this->authorizeModule($user, $module, 'Unauthorized to download import results for this module.');

        $tracking = $this->trackingManager->getTracking($import);
        if (! $tracking || ($tracking['module_key'] ?? '') !== $module) {
            abort(404, 'Import results have expired or were not found.');
        }

        if ((int) ($tracking['user_id'] ?? 0) !== (int) $user?->id && empty($user?->is_super_admin)) {
            abort(403, 'Unauthorized access to this import report.');
        }

        if (($tracking['failed_rows'] ?? 0) === 0) {
            abort(400, 'There are no failed rows to download for this import.');
        }

        $filePath = $this->trackingManager->generateFailedRowsFile($import);
        if (! $filePath || ! file_exists($filePath)) {
            abort(500, 'Unable to generate failed rows spreadsheet.');
        }

        return response()->download($filePath, "failed-{$module}-records-{$import}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Download the All Results Excel workbook.
     */
    public function downloadAllResults(Request $request, string $module, string $import): BinaryFileResponse
    {
        $user = $request->user();
        $this->authorizeModule($user, $module, 'Unauthorized to download import results for this module.');

        $tracking = $this->trackingManager->getTracking($import);
        if (! $tracking || ($tracking['module_key'] ?? '') !== $module) {
            abort(404, 'Import results have expired or were not found.');
        }

        if ((int) ($tracking['user_id'] ?? 0) !== (int) $user?->id && empty($user?->is_super_admin)) {
            abort(403, 'Unauthorized access to this import report.');
        }

        $filePath = $this->trackingManager->generateAllResultsFile($import);
        if (! $filePath || ! file_exists($filePath)) {
            abort(500, 'Unable to generate all results spreadsheet.');
        }

        return response()->download($filePath, "all-{$module}-results-{$import}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Validate module existence, enabled state, and user permission.
     *
     * @return array<string, mixed>
     */
    protected function authorizeModule(mixed $user, ?string $moduleKey, string $unauthorizedMessage): array
    {
        if (empty($moduleKey)) {
            abort(404, 'No import module specified.');
        }

        $allModules = $this->importService->getAllModules();
        if (! isset($allModules[$moduleKey]) || empty($allModules[$moduleKey]['enabled'])) {
            abort(404, 'Import module not found or unavailable.');
        }

        $moduleConfig = $allModules[$moduleKey];
        if (! $this->importService->userHasModulePermission($user, $moduleConfig)) {
            abort(403, $unauthorizedMessage);
        }

        return $moduleConfig;
    }
}
