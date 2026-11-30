<?php

namespace App\Services\Vector;

use App\Contracts\VectorSearchDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class PgVectorSearchDriver implements VectorSearchDriver
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, float>  $vector
     * @return Collection<int, TModel>
     */
    public function search(
        Builder $query,
        string $column,
        array $vector,
        float $minSimilarity = 0.75,
        int $limit = 10,
    ): Collection {
        return $query
            ->whereNotNull($column)
            ->whereVectorSimilarTo($column, $vector, minSimilarity: $minSimilarity)
            ->limit($limit)
            ->get();
    }
}
