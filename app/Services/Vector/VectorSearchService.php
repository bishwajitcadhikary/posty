<?php

namespace App\Services\Vector;

use App\Contracts\VectorSearchDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class VectorSearchService
{
    public function __construct(
        private VectorSearchDriver $driver,
    ) {}

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, float>  $vector
     * @return Collection<int, TModel>
     */
    public function similar(
        Builder $query,
        string $column,
        array $vector,
        float $minSimilarity = 0.75,
        int $limit = 10,
    ): Collection {
        return $this->driver->search($query, $column, $vector, $minSimilarity, $limit);
    }
}
