<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MediaFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'file_name',
        'file_path',
        'disk',
        'mime_type',
        'file_size',
        'width',
        'height',
        'folder',
        'alt_text',
        'caption',
        'focal_x',
        'focal_y',
        'webp_path',
        'thumb_path',
        'folder_id',
        'usage_count',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'focal_x' => 'float',
        'focal_y' => 'float',
        'usage_count' => 'integer',
    ];

    protected $appends = ['url', 'webp_url', 'thumb_url'];

    public function getUrlAttribute(): string
    {
        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }
        return asset('storage/' . ltrim($this->file_path, '/'));
    }

    public function getWebpUrlAttribute(): ?string
    {
        if (!$this->webp_path) {
            return null;
        }
        if (str_starts_with($this->webp_path, 'http://') || str_starts_with($this->webp_path, 'https://')) {
            return $this->webp_path;
        }
        return asset('storage/' . ltrim($this->webp_path, '/'));
    }

    public function getThumbUrlAttribute(): ?string
    {
        if (!$this->thumb_path) {
            return null;
        }
        if (str_starts_with($this->thumb_path, 'http://') || str_starts_with($this->thumb_path, 'https://')) {
            return $this->thumb_path;
        }
        return asset('storage/' . ltrim($this->thumb_path, '/'));
    }
}
