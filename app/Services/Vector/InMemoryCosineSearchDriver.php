<?php

namespace App\Services\Vector;

use App\Contracts\VectorSearchDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class InMemoryCosineSearchDriver implements VectorSearchDriver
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
        $candidates = $query->whereNotNull($column)->get();

        $scored = $candidates
            ->map(function (Model $model) use ($column, $vector): array {
                $raw = $model->getAttribute($column);
                $candidateVector = is_array($raw) ? array_map('floatval', $raw) : [];

                return [
                    'model' => $model,
                    'similarity' => $this->cosineSimilarity($vector, $candidateVector),
                ];
            })
            ->filter(fn (array $item): bool => $item['similarity'] >= $minSimilarity)
            ->sortByDesc('similarity')
            ->take($limit)
            ->values()
            ->pluck('model')
            ->all();

        /** @var Collection<int, TModel> $result */
        $result = new Collection($scored);

        return $result;
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        $count = count($a);

        if ($count === 0 || $count !== count($b)) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $dot += $a[$i] * $b[$i];
            $normA += $a[$i] ** 2;
            $normB += $b[$i] ** 2;
        }

        $denominator = sqrt($normA) * sqrt($normB);

        if ($denominator <= 0.0) {
            return 0.0;
        }

        return $dot / $denominator;
    }
}
