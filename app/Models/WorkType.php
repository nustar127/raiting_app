<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkType extends Model
{
    protected $fillable = ['name', 'code'];

    public function weightCoefficients(): HasMany
    {
        return $this->hasMany(WeightCoefficient::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }
}
