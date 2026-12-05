<?php

declare(strict_types=1);

namespace App\Shared\Repositories;

use App\Shared\Contracts\RepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Abstract base repository implementing standard CRUD operations.
 *
 * All module repositories should extend this class and never mutate
 * Eloquent models belonging to another module.
 *
 * @template TModel of Model
 *
 * @implements RepositoryInterface<TModel>
 */
abstract class BaseRepository implements RepositoryInterface
{
    /**
     * @param  TModel  $model
     */
    public function __construct(
        protected readonly Model $model,
    ) {}

    /**
     * @return Builder<TModel>
     */
    protected function query(): Builder
    {
        return $this->model->newQuery();
    }

    public function findById(string $id, array $columns = ['*'], array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id, $columns);
    }

    public function findOrFail(string $id, array $columns = ['*'], array $relations = []): Model
    {
        return $this->query()->with($relations)->findOrFail($id, $columns);
    }

    public function all(array $columns = ['*'], array $relations = []): Collection
    {
        return $this->query()->with($relations)->get($columns);
    }

    public function paginate(int $perPage = 15, array $columns = ['*'], array $relations = []): LengthAwarePaginator
    {
        return $this->query()->with($relations)->paginate($perPage, $columns);
    }

    public function create(array $attributes): Model
    {
        return $this->query()->create($attributes);
    }

    public function update(Model $model, array $attributes): Model
    {
        $model->fill($attributes);
        $model->save();

        return $model->refresh();
    }

    public function delete(Model $model): bool
    {
        return (bool) $model->delete();
    }
}
