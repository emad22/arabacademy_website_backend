<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    use HasFactory;

    /** Maximum nesting depth allowed (mega → column → link → sub-link) */
    const MAX_DEPTH = 4;

    protected $fillable = [
        'menu_id',
        'parent_id',
        'title',
        'url',
        'type',           // custom | page | course | category | external
        'linkable_id',    // polymorphic ID pointing to Page, Course, PostCategory
        'display_type',   // link | dropdown | mega  (top-level only)
        'target',         // _self | _blank
        'icon',
        'image',
        'description',
        'badge',
        'css_class',
        'is_heading',     // true → column header inside a mega panel
        'is_active',
        'order',
        'settings',       // JSON: mega panel config (columns, width, featured …)
    ];

    protected $casts = [
        'order'        => 'integer',
        'linkable_id'  => 'integer',
        'is_active'    => 'boolean',
        'is_heading'   => 'boolean',
        'settings'     => 'array',
    ];

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'parent_id');
    }

    /**
     * Eager-loadable recursive children (ordered).
     * The controller loads them to MAX_DEPTH levels manually.
     */
    public function children(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'parent_id')->orderBy('order', 'asc');
    }

    /**
     * Active children only — used by showByLocation().
     */
    public function activeChildren(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'parent_id')
            ->where('is_active', true)
            ->orderBy('order', 'asc');
    }
}
