<?php

namespace App\Domain\Grading;

class GradeBandResolver
{
    /**
     * Resolve the highest matching grade band for a score.
     *
     * @param  list<array{grade: string, min: int|float}>  $bands
     */
    public function resolve(array $bands, float $score, string $fallbackGrade): string
    {
        usort(
            $bands,
            static fn (array $a, array $b): int => (float) $b['min'] <=> (float) $a['min'],
        );

        foreach ($bands as $band) {
            if ($score >= (float) $band['min']) {
                return $band['grade'];
            }
        }

        return $fallbackGrade;
    }
}
