<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PageForm extends Model
{
    use HasFactory;

    protected $fillable = [
        'page_id',
        'node_id',
        'form_key',
        'definition',
    ];

    protected $casts = [
        'definition' => 'array',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
