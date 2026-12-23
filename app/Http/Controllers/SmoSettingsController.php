<?php

namespace App\Http\Controllers;

use App\Http\Requests\SmoContentTypeRequest;
use App\Http\Requests\SmoPlatformRequest;
use App\Models\SmoContentType;
use App\Models\SmoPlatform;
use App\Models\SmoStatus;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class SmoSettingsController extends Controller
{
    protected string $pageTitle;

    public function __construct()
    {
        $this->pageTitle = 'SMO Settings';

        view()->share([
            'pageTitle' => $this->pageTitle,
        ]);
    }

    public function index(Request $request)
    {
        $perPage = $request->input(
            'per_page',
            config('constants.per_page_count')
        );

        $createPermission = 'smo_settings.create';
        $editPermission = 'smo_settings.edit';
        $deletePermission = 'smo_settings.delete';
        $togglePermission = 'smo_settings.edit';

        if ($request->routeIs('settings.smo-platforms.index')) {

            $records = SmoPlatform::ordered()
                ->paginate($perPage)
                ->withQueryString();

            $nextSortOrder = ((int) SmoPlatform::max('sort_order')) + 1;

            $currentTab = 'platforms';
            $entityLabel = 'Platform';
            $entityPluralLabel = 'Social Media Platforms';

            $storeRoute = route('settings.smo-platforms.store');
            $updateRouteName = 'settings.smo-platforms.update';
            $destroyRouteName = 'settings.smo-platforms.destroy';
            $toggleRoute = 'settings.smo_platform.toggleStatus';

        } elseif ($request->routeIs('settings.smo-content-types.index')) {

            $records = SmoContentType::ordered()
                ->paginate($perPage)
                ->withQueryString();

            $nextSortOrder = ((int) SmoContentType::max('sort_order')) + 1;

            $currentTab = 'content-types';
            $entityLabel = 'Content Type';
            $entityPluralLabel = 'Content Types';

            $storeRoute = route('settings.smo-content-types.store');
            $updateRouteName = 'settings.smo-content-types.update';
            $destroyRouteName = 'settings.smo-content-types.destroy';
            $toggleRoute = 'settings.smo_content_type.toggleStatus';

        } elseif ($request->routeIs('settings.smo-statuses.index')) {

            $query = SmoStatus::query();

            if ($request->filled('search')) {

                $query->where(
                    'name',
                    'like',
                    '%' . $request->input('search') . '%'
                );
            }

            if (in_array((string) $request->input('status'), ['0', '1'], true)) {

                $query->where(
                    'is_active',
                    $request->boolean('status')
                );
            }

            $records = $query
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate($perPage)
                ->withQueryString();

            $nextSortOrder = ((int) SmoStatus::max('sort_order')) + 1;

            $currentTab = 'statuses';
            $entityLabel = 'Status';
            $entityPluralLabel = 'Statuses';

            $storeRoute = route('settings.smo-statuses.store');
            $updateRouteName = 'settings.smo-statuses.update';
            $destroyRouteName = 'settings.smo-statuses.destroy';
            $toggleRoute = 'settings.smo_status.toggleStatus';

        } else {

            abort(403);
        }

        return view('settings.smo-settings.index', [
            'records' => $records,
            'perPage' => $perPage,
            'nextSortOrder' => $nextSortOrder,
            'currentTab' => $currentTab,
            'entityLabel' => $entityLabel,
            'entityPluralLabel' => $entityPluralLabel,
            'createPermission' => $createPermission,
            'editPermission' => $editPermission,
            'deletePermission' => $deletePermission,
            'togglePermission' => $togglePermission,
            'storeRoute' => $storeRoute,
            'updateRouteName' => $updateRouteName,
            'destroyRouteName' => $destroyRouteName,
            'toggleRoute' => $toggleRoute,
        ]);
    }

    public function store(Request $request)
    {
        if ($request->routeIs('settings.smo-platforms.store')) {

            $data = app(SmoPlatformRequest::class)->validated();

            unset($data['icon']);

            $iconPath = null;

            if ($request->hasFile('icon')) {
                $iconPath = $request->file('icon')
                    ->store('smo/platforms', 'public');

                if (! $iconPath) {
                    throw new RuntimeException('Unable to upload platform icon.');
                }

                $data['icon'] = $iconPath;
            }

            try {
                $record = SmoPlatform::create($data);
            } catch (Throwable $e) {

                if ($iconPath) {
                    Storage::disk('public')->delete($iconPath);
                }

                throw $e;
            }

            return response()->json([
                'status' => true,
                'message' => 'Social media platform created successfully.',
                'data' => $record->refresh(),
            ]);

        } elseif ($request->routeIs('settings.smo-content-types.store')) {

            $data = app(SmoContentTypeRequest::class)->validated();

            $record = SmoContentType::create($data);

            return response()->json([
                'status' => true,
                'message' => 'Content type created successfully.',
                'data' => $record,
            ]);
        }

        elseif ($request->routeIs('settings.smo-statuses.store')) {

            $data = $this->validateSmoStatus($request);

            $record = SmoStatus::create([
                ...$data,
                'is_system' => false,
            ]);

            return $this->smoStatusResponse(
                $request,
                'SMO status created successfully.',
                $record
            );
        }

        abort(403);
    }

    public function update(Request $request, $id)
    {
        if ($request->routeIs('settings.smo-platforms.update')) {

            $record = SmoPlatform::findOrFail($id);

            $data = app(SmoPlatformRequest::class)->validated();

            unset($data['icon']);

            $oldIcon = $record->icon;
            $newIcon = null;

            if ($request->hasFile('icon')) {

                $newIcon = $request->file('icon')
                    ->store('smo/platforms', 'public');

                if (! $newIcon) {
                    throw new RuntimeException('Unable to upload platform icon.');
                }

                $data['icon'] = $newIcon;
            }

            try {
                $record->update($data);
            } catch (Throwable $e) {

                if ($newIcon) {
                    Storage::disk('public')->delete($newIcon);
                }

                throw $e;
            }

            if ($newIcon && $oldIcon) {
                Storage::disk('public')->delete($oldIcon);
            }

            return response()->json([
                'status' => true,
                'message' => 'Social media platform updated successfully.',
                'data' => $record->refresh(),
            ]);

        } elseif ($request->routeIs('settings.smo-content-types.update')) {

            $record = SmoContentType::findOrFail($id);

            $data = app(SmoContentTypeRequest::class)->validated();

            $record->update($data);

            return response()->json([
                'status' => true,
                'message' => 'Content type updated successfully.',
                'data' => $record->refresh(),
            ]);
        }
        elseif ($request->routeIs('settings.smo-statuses.update')) {

            $record = SmoStatus::findOrFail($id);

            $data = $this->validateSmoStatus($request, $record);

            $record->update($data);

            return $this->smoStatusResponse(
                $request,
                'SMO status updated successfully.',
                $record->refresh()
            );
        }

        abort(403);
    }

    public function destroy(Request $request, $id)
    {
        $iconPath = null;

        if ($request->routeIs('settings.smo-platforms.destroy')) {

            $record = SmoPlatform::findOrFail($id);

            $routeName = 'settings.smo-platforms.index';
            $entityName = 'Social media platform';

            $iconPath = $record->icon;

        } elseif ($request->routeIs('settings.smo-content-types.destroy')) {

            $record = SmoContentType::findOrFail($id);

            $routeName = 'settings.smo-content-types.index';
            $entityName = 'Content type';

        } elseif ($request->routeIs('settings.smo-statuses.destroy')) {

            $record = SmoStatus::findOrFail($id);

            abort_if(
                $record->is_system,
                403,
                'System workflow statuses cannot be deleted.'
            );

            $record->update([
                'is_active' => false,
            ]);

            return $this->smoStatusResponse(
                $request,
                'SMO status deactivated successfully.',
                $record
            );
        } else {
            abort(403);
        }

        try {

            $record->delete();

        } catch (QueryException $e) {

            if (
                ($e->errorInfo[0] ?? null) === '23000'
                && (int) ($e->errorInfo[1] ?? 0) === 1451
            ) {
                return redirect()
                    ->route($routeName)
                    ->with(
                        'error',
                        "{$entityName} is currently in use and cannot be deleted. You can deactivate it instead."
                    );
            }

            throw $e;
        }

        if ($iconPath) {
            Storage::disk('public')->delete($iconPath);
        }

        return redirect()
            ->route($routeName)
            ->with('success', "{$entityName} deleted successfully.");
    }

    public function toggleStatusSmoPlatform(Request $request)
    {
        $request->validate([
            'id' => ['required', 'integer'],
        ]);

        $record = SmoPlatform::findOrFail($request->id);

        $record->is_active = ! $record->is_active;
        $record->save();

        return response()->json([
            'success' => true,
            'is_active' => $record->is_active,
            'message' => 'Status updated successfully',
        ], Response::HTTP_OK);
    }

    public function toggleStatusSmoContentType(Request $request)
    {
        $request->validate([
            'id' => ['required', 'integer'],
        ]);

        $record = SmoContentType::findOrFail($request->id);

        $record->is_active = ! $record->is_active;
        $record->save();

        return response()->json([
            'success' => true,
            'is_active' => $record->is_active,
            'message' => 'Status updated successfully',
        ], Response::HTTP_OK);
    }

    public function toggleStatusSmoStatus(Request $request)
    {
        $request->validate([
            'id' => ['required', 'integer'],
        ]);

        $record = SmoStatus::findOrFail($request->id);

        if ($record->is_system) {
            return response()->json([
                'success' => false,
                'is_active' => $record->is_active,
                'message' => 'System workflow statuses cannot be deactivated.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $record->update([
            'is_active' => ! $record->is_active,
        ]);

        return response()->json([
            'success' => true,
            'is_active' => $record->is_active,
            'message' => 'Status updated successfully.',
        ], Response::HTTP_OK);
    }

    private function validateSmoStatus(
    Request $request,
    ?SmoStatus $record = null
): array {
    if ($record?->is_system) {
        $request->merge([
            'code' => $record->code,
            'is_active' => true,
        ]);
    }

    $uniqueCode = Rule::unique('smo_statuses', 'code');

    if ($record) {
        $uniqueCode->ignore($record->id);
    }

    return $request->validate([
        'name' => [
            'required',
            'string',
            'max:100',
        ],

        'code' => [
            'required',
            'string',
            'max:60',
            'regex:/^[a-z][a-z0-9_]*$/',
            $uniqueCode,
        ],

        'color' => [
            'required',
            'regex:/^#[0-9a-fA-F]{6}$/',
        ],

        'sort_order' => [
            'required',
            'integer',
            'min:0',
            'max:10000',
        ],

        'is_active' => [
            'required',
            'boolean',
        ],
    ]);
}

private function smoStatusResponse(
    Request $request,
    string $message,
    ?SmoStatus $record = null
) {
    if ($request->expectsJson()) {
        return response()->json([
            'status' => true,
            'success' => true,
            'message' => $message,
            'data' => $record,
        ]);
    }

    return redirect()
        ->route('settings.smo-statuses.index')
        ->with('success', $message);
    }
}
