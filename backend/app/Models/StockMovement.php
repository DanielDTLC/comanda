<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
