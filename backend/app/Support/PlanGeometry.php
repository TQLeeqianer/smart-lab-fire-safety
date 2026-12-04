<?php

namespace App\Support;

/** Points and outlines on a floor plan, all as fractions (0 to 1) of the image width and height. */
class PlanGeometry
{
    /** @param array<int, array<int, float|int>> $polygon */
    public static function contains(array $polygon, float $x, float $y): bool
    {
        $inside = false;
        $count = count($polygon);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $polygon[$i];
            [$xj, $yj] = $polygon[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 0.000001) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
