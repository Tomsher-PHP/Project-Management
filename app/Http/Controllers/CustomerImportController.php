<?php

namespace App\Http\Controllers;

use App\Services\CustomerImportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerImportController extends Controller
{
    /**
     * Create a new controller instance with dependencies.
     */
    public function __construct(
        protected CustomerImportService $importService
    ) {}

    /**
     * Display the centralized customer import landing page with the selected module interface.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        if (!$this->importService->hasAnyAccessibleModule($user)) {
            abort(403, 'Unauthorized access to the import section.');
        }

        $availableModules = $this->importService->getAccessibleModules($user);
        $requestedKey = $request->query('module');

        if ($requestedKey !== null && $requestedKey !== '') {
            $selectedModule = $this->importService->resolveModule($requestedKey, $user);
            if (!$selectedModule) {
                abort(404, 'The requested import module was not found or is unavailable.');
            }
        } else {
            $defaultKey = $this->importService->getDefaultModuleKey($user);
            $selectedModule = $this->importService->resolveModule($defaultKey, $user);
        }

        return view('customers.import.index', [
            'pageTitle' => 'Import Customers',
            'availableModules' => $availableModules,
            'selectedModule' => $selectedModule,
            'selectedModuleKey' => $selectedModule['key'] ?? null,
        ]);
    }

    /**
     * Download the preconfigured Excel template for the selected customer import module.
     */
    public function downloadTemplate(Request $request, ?string $module = null): BinaryFileResponse
    {
        $user = $request->user();
        $moduleKey = $module ?? $request->query('module');

        if (empty($moduleKey)) {
            abort(404, 'No import module specified.');
        }

        $allModules = $this->importService->getAllModules();
        if (!isset($allModules[$moduleKey]) || empty($allModules[$moduleKey]['enabled'])) {
            abort(404, 'Import module not found or unavailable.');
        }

        $moduleConfig = $allModules[$moduleKey];

        // Enforce module-specific permission dynamically from config
        if (!$this->importService->userHasModulePermission($user, $moduleConfig)) {
            abort(403, 'Unauthorized to download template for this module.');
        }

        // Resolve template file path securely
        $filePath = $this->importService->getTemplateAbsolutePath($moduleKey, $user);
        if (!$filePath || !file_exists($filePath)) {
            abort(404, 'Import template file was not found on the server.');
        }

        $downloadFilename = $this->importService->getTemplateDownloadFilename($moduleKey, $user)
            ?: basename($filePath);

        return response()->download($filePath, $downloadFilename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
