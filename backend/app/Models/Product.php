<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class);
    }

    /** Foto para los correos, con dirección completa. Las del sistema tienen una versión redonda y liviana. */
    public function mailPhoto(): string
    {
        if (str_starts_with((string) $this->image_url, 'https://')) {
            return $this->image_url;
        }
        $name = pathinfo((string) $this->image_url, PATHINFO_FILENAME);

        return url('/img/correo/'.($name && is_file(public_path("img/correo/{$name}.png")) ? $name : 'plato').'.png');
    }
}
