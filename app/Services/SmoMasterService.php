<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;

abstract class SmoMasterService
{
    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    public function table(): string
    {
        $model = $this->modelClass();
        return (new $model)->getTable();
    }

    public function all(): Collection
    {
        $model = $this->modelClass();
        return $model::query()->ordered()->get();
    }

    public function findOrFail(int $id): Model
    {
        $model = $this->modelClass();
        return $model::query()->findOrFail($id);
    }

    public function create(array $data): Model
    {
        $model = $this->modelClass();
        return $model::query()->create(Arr::only($data, [
            'name', 'code', 'status', 'sort_order',
        ]));
    }

    public function update(int $id, array $data): Model
    {
        $record = $this->findOrFail($id);
        // Codes are stable identifiers and are not changed on edit.
        $record->update(Arr::only($data, ['name', 'status', 'sort_order']));
        return $record;
    }

    public function delete(int $id): bool
    {
        $record = $this->findOrFail($id);

        try {
            return (bool) $record->delete();
        } catch (QueryException $e) {
            // MySQL/MariaDB: parent row referenced by a foreign key.
            if (($e->errorInfo[0] ?? null) === '23000'
                && (int) ($e->errorInfo[1] ?? 0) === 1451) {
                return false;
            }
            throw $e;
        }
    }
}
