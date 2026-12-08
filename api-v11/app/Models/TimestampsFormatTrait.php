<?php

namespace App\Models;

use Carbon\Carbon;

trait TimestampsFormatTrait
{
    public function getCreatedAtAttribute($value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }

    public function setCreatedAtAttribute($value): void
    {
        $this->attributes['created_at'] = $value ? Carbon::parse($value)->toDateTimeString() : null;
    }

    public function getUpdatedAtAttribute($value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }

    public function setUpdatedAtAttribute($value): void
    {
        $this->attributes['updated_at'] = $value ? Carbon::parse($value)->toDateTimeString() : null;
    }
}
