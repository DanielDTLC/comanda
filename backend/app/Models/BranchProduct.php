<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchProduct extends Model
{
    use BelongsToBranch;

    protected $guarded = ['id'];

    protected $attributes = ['stock' => 0, 'min_stock' => 0, 'is_available' => true];

    protected function casts(): array
    {
        return ['is_available' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
