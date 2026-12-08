<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'location',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)
            ->whereNull('parent_id')
            ->orderBy('order', 'asc')
            ->with(['children' => function ($query) {
                $query->orderBy('order', 'asc')->with(['children' => function ($q2) {
                    $q2->orderBy('order', 'asc')->with(['children' => function ($q3) {
                        $q3->orderBy('order', 'asc');
                    }]);
                }]);
            }]);
    }

    public function allItems(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('order', 'asc');
    }
}
