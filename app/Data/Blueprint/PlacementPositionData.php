<?php

namespace App\Data\Blueprint;

use Spatie\LaravelData\Data;

class PlacementPositionData extends Data
{
    public function __construct(
        public int $id,
        public string $uuid,
        public string $code,
        public ?string $x,
        public ?string $y,
        public ?string $serialNumber,
        public ?string $status,
    ) {}
}
