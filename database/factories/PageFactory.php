<?php

namespace Database\Factories;

use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Page>
 */
class PageFactory extends Factory
{
    protected $model = Page::class;

    public function definition(): array
    {
        $title = fake()->sentence(3);
        return [
            'title' => $title,
            'slug' => Str::slug($title) . '-' . fake()->unique()->numberBetween(1000, 99999),
            'status' => 'draft',
            'template' => 'default',
            'schema_version' => 4,
            'version' => 1,
            'draft_tree' => [],
            'published_tree' => null,
            'builder_settings' => ['dir' => 'ltr', 'lang' => 'en'],
        ];
    }
}
