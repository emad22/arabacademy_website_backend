<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Database\Seeder;

class FooterMenuSeeder extends Seeder
{
    public function run(): void
    {
        $footerMenu = Menu::updateOrCreate(
            ['location' => 'footer_main'],
            ['name' => 'Footer Navigation', 'is_active' => true]
        );

        $columns = [
            [
                'title' => 'Programs',
                'url' => '#',
                'is_heading' => true,
                'order' => 1,
                'children' => [
                    ['title' => 'Modern Standard Arabic', 'url' => '/courses/modern-standard-arabic', 'order' => 1],
                    ['title' => 'Egyptian Colloquial', 'url' => '/courses/egyptian-colloquial', 'order' => 2],
                    ['title' => 'Kids & Teens Arabic', 'url' => '/courses/kids-teens', 'order' => 3],
                    ['title' => 'Islamic & Quranic Arabic', 'url' => '/courses/quranic-arabic', 'order' => 4],
                    ['title' => 'Arabic In Cairo Campus', 'url' => '/arabic-in-cairo', 'order' => 5],
                ],
            ],
            [
                'title' => 'Resources',
                'url' => '#',
                'is_heading' => true,
                'order' => 2,
                'children' => [
                    ['title' => 'Free Arabic Lessons', 'url' => '/resources/lessons', 'order' => 1],
                    ['title' => 'Academy Blog', 'url' => '/blog', 'order' => 2],
                    ['title' => 'Demo Videos', 'url' => '/resources/demo-videos', 'order' => 3],
                    ['title' => 'ALPT Proficiency Test', 'url' => 'https://alpt.arabacademy.com', 'target' => '_blank', 'order' => 4],
                    ['title' => 'How It Works', 'url' => '/how-it-works', 'order' => 5],
                ],
            ],
            [
                'title' => 'Access',
                'url' => '#',
                'is_heading' => true,
                'order' => 3,
                'children' => [
                    ['title' => 'Student Login', 'url' => '/signin', 'order' => 1],
                    ['title' => 'AppointmentPlus Hub', 'url' => '/appointment-plus', 'order' => 2],
                    ['title' => 'Student Sign Up', 'url' => '/signup', 'order' => 3],
                    ['title' => 'Tuition & Pricing', 'url' => '/pricing', 'order' => 4],
                ],
            ],
        ];

        foreach ($columns as $colData) {
            $children = $colData['children'] ?? [];
            unset($colData['children']);

            $colItem = MenuItem::updateOrCreate(
                ['menu_id' => $footerMenu->id, 'parent_id' => null, 'title' => $colData['title']],
                array_merge($colData, ['menu_id' => $footerMenu->id, 'parent_id' => null, 'is_active' => true])
            );

            foreach ($children as $childData) {
                MenuItem::updateOrCreate(
                    ['menu_id' => $footerMenu->id, 'parent_id' => $colItem->id, 'title' => $childData['title']],
                    array_merge($childData, ['menu_id' => $footerMenu->id, 'parent_id' => $colItem->id, 'is_active' => true])
                );
            }
        }
    }
}

