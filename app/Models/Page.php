<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Page extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'status',
        'template',

        // HTML Content and Styles
        'builder_html',
        'builder_css',

        // Builder V4 Document Model
        'builder_doc',
        'builder_version',
        'draft_tree',
        'published_tree',
        'schema_version',
        'version',
        'doc_hash',
        'builder_settings',

        // SEO and Meta
        'seo_title',
        'seo_description',
        'seo_keywords',
        'og_image',
        'canonical_url',
        'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'builder_doc' => 'array',
        'builder_version' => 'integer',
        'draft_tree' => 'array',
        'published_tree' => 'array',
        'builder_settings' => 'array',
        'schema_version' => 'integer',
        'version' => 'integer',
    ];

    public function pageForms(): HasMany
    {
        return $this->hasMany(PageForm::class);
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(PageSection::class)->orderBy('order', 'asc');
    }

    public function activeSections(): HasMany
    {
        return $this->hasMany(PageSection::class)
            ->where('is_active', true)
            ->orderBy('order', 'asc');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class)->latest();
    }

    public function v4Revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class)
            ->whereNotNull('doc')
            ->latest();
    }

    public function formSubmissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    /**
     * Complete revision snapshot for legacy rollback support.
     */
    public function revisionSnapshot(): array
    {
        return [
            'title' => $this->title,
            'slug' => $this->slug,
            'status' => $this->status,
            'template' => $this->template,
            'published_at' => $this->published_at?->toISOString(),
            'draft_doc' => $this->draft_doc,
            'published_doc' => $this->published_doc,
            'schema_version' => $this->schema_version,
            'version' => $this->version,
            'doc_hash' => $this->doc_hash,
            'builder_tree' => $this->builder_tree,
            'builder_schema_version' => $this->builder_schema_version,
            'builder_project' => $this->builder_project,
            'builder_html' => $this->builder_html,
            'builder_css' => $this->builder_css,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'seo_keywords' => $this->seo_keywords,
        ];
    }
}
