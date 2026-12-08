<?php

namespace App\Services\Shortcodes;

use App\Models\Course;

class CoursesShortcode implements ShortcodeInterface
{
    public function name(): string
    {
        return 'courses';
    }

    public function description(): string
    {
        return 'Pulls live published courses filtered by category, level, or featured status.';
    }

    public function attributes(): array
    {
        return [
            'category' => [
                'type' => 'string',
                'default' => '',
                'description' => 'Filter by category name (e.g. "MSA", "Egyptian Colloquial"). Multiple can be comma-separated.',
            ],
            'ids' => [
                'type' => 'string',
                'default' => '',
                'description' => 'Specific course IDs (e.g. "1,2,5").',
            ],
            'limit' => [
                'type' => 'integer',
                'default' => 6,
                'description' => 'Maximum number of courses to display (1 to 24).',
            ],
            'order' => [
                'type' => 'enum',
                'options' => ['latest', 'title', 'manual'],
                'default' => 'manual',
                'description' => 'Order of results.',
            ],
            'level' => [
                'type' => 'string',
                'default' => '',
                'description' => 'Filter by level (e.g. "Beginner", "Intermediate", "Advanced").',
            ],
            'featured' => [
                'type' => 'boolean',
                'default' => false,
                'description' => 'Only return featured courses.',
            ],
            'btn' => [
                'type' => 'string',
                'default' => 'Show details',
                'description' => 'Label for the card action button.',
            ],
        ];
    }

    public function resolve(array $attrs): array
    {
        $query = Course::query()->published();

        // 1. Filter by category
        if (!empty($attrs['category'])) {
            $categories = array_map('trim', explode(',', (string) $attrs['category']));
            $query->where(function ($q) use ($categories) {
                foreach ($categories as $cat) {
                    $q->orWhere('category', 'like', "%{$cat}%");
                }
            });
        }

        // 2. Filter by specific IDs
        if (!empty($attrs['ids'])) {
            $ids = array_filter(array_map('intval', explode(',', (string) $attrs['ids'])));
            if (!empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }

        // 3. Filter by level
        if (!empty($attrs['level'])) {
            $query->where('level', 'like', '%' . trim((string) $attrs['level']) . '%');
        }

        // 4. Featured filter
        if (!empty($attrs['featured']) && filter_var($attrs['featured'], FILTER_VALIDATE_BOOLEAN)) {
            $query->where('is_featured', true);
        }

        // 5. Order
        $order = $attrs['order'] ?? 'manual';
        if ($order === 'latest') {
            $query->orderBy('id', 'desc');
        } elseif ($order === 'title') {
            $query->orderBy('title', 'asc');
        } else {
            $query->orderBy('order', 'asc')->orderBy('id', 'asc');
        }

        // 6. Limit
        $limit = isset($attrs['limit']) ? max(1, min(24, (int) $attrs['limit'])) : 6;
        $courses = $query->take($limit)->get();

        $buttonLabel = !empty($attrs['btn']) ? (string) $attrs['btn'] : 'Show details';

        $items = $courses->map(function (Course $c) use ($buttonLabel) {
            $priceStr = '';
            if ($c->price) {
                $curr = $c->currency ?: '$';
                $priceStr = $curr . number_format($c->price, 0);
            }

            return [
                'id' => $c->id,
                'cat' => $c->category ?: 'General',
                'title' => $c->title,
                'desc' => $c->description ?: ($c->overview ?: ''),
                'img' => $c->thumbnail_url ?: '',
                'url' => '/courses/' . $c->slug,
                'price' => $priceStr,
                'btn' => $buttonLabel,
            ];
        })->values()->all();

        return ['items' => $items];
    }
}
