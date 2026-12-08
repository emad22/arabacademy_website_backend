<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CmsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PageTemplatesSeeder::class);

        // 1. Ensure default admin user exists
        $admin = User::firstOrCreate(
            ['email' => 'admin@arabacademy.com'],
            [
                'name' => 'Arab Academy Admin',
                'password' => Hash::make('password123'),
                'role' => 'admin',
                'phone' => '+201000000000',
                'is_active' => true,
            ]
        );

        // 2. Global Site Settings
        $settings = [
            ['key' => 'site_name', 'value' => 'Arab Academy', 'group' => 'general', 'type' => 'text'],
            ['key' => 'site_tagline', 'value' => 'The trusted way to learn Arabic', 'group' => 'general', 'type' => 'text'],
            ['key' => 'primary_color', 'value' => '#9C2444', 'group' => 'appearance', 'type' => 'text'],
            ['key' => 'logo_text', 'value' => 'ArabAcademy', 'group' => 'appearance', 'type' => 'text'],
            ['key' => 'contact_email', 'value' => 'info@arabacademy.com', 'group' => 'contact', 'type' => 'text'],
            ['key' => 'contact_phone', 'value' => '+1 (800) 555-ARAB', 'group' => 'contact', 'type' => 'text'],
            ['key' => 'alpt_login_url', 'value' => 'https://alpt.arabacademy.com', 'group' => 'header', 'type' => 'text'],
            ['key' => 'copyright_text', 'value' => '© ' . date('Y') . ' Arab Academy. All Rights Reserved.', 'group' => 'footer', 'type' => 'text'],
        ];

        foreach ($settings as $setting) {
            SiteSetting::updateOrCreate(['key' => $setting['key']], $setting);
        }

        // 3. Header Menu
        $mainMenu = Menu::updateOrCreate(
            ['location' => 'header_main'],
            ['name' => 'Main Navigation', 'is_active' => true]
        );

        $menuItems = [
            ['title' => 'How it Works', 'url' => '/how-it-works', 'order' => 1],
            ['title' => 'Courses', 'url' => '/courses', 'order' => 2, 'children' => [
                ['title' => 'Modern Standard Arabic', 'url' => '/courses/modern-standard-arabic', 'order' => 1],
                ['title' => 'Egyptian Colloquial Arabic', 'url' => '/courses/egyptian-colloquial', 'order' => 2],
                ['title' => 'Arabic for Kids & Teens', 'url' => '/courses/kids-teens', 'order' => 3],
                ['title' => 'Islamic & Quranic Arabic', 'url' => '/courses/quranic-arabic', 'order' => 4],
            ]],
            ['title' => 'Pricing', 'url' => '/pricing', 'order' => 3],
            ['title' => 'Arabic In Cairo', 'url' => '/arabic-in-cairo', 'order' => 4],
            ['title' => 'Resources', 'url' => '/resources', 'order' => 5, 'children' => [
                ['title' => 'Free Arabic Lessons', 'url' => '/resources/lessons', 'order' => 1],
                ['title' => 'Academy Blog', 'url' => '/blog', 'order' => 2],
                ['title' => 'Demo Videos', 'url' => '/resources/demo-videos', 'order' => 3],
                ['title' => 'ALPT Proficiency Test', 'url' => '/resources/alpt', 'order' => 4],
            ]],
            ['title' => 'Contact', 'url' => '/contact', 'order' => 6],
        ];

        foreach ($menuItems as $itemData) {
            $children = $itemData['children'] ?? [];
            unset($itemData['children']);

            $item = MenuItem::updateOrCreate(
                ['menu_id' => $mainMenu->id, 'title' => $itemData['title']],
                array_merge($itemData, ['menu_id' => $mainMenu->id, 'parent_id' => null])
            );

            foreach ($children as $childData) {
                MenuItem::updateOrCreate(
                    ['menu_id' => $mainMenu->id, 'title' => $childData['title']],
                    array_merge($childData, ['menu_id' => $mainMenu->id, 'parent_id' => $item->id])
                );
            }
        }

        // 4. Home Page & Page Sections
        $homePage = Page::updateOrCreate(
            ['slug' => 'home'],
            [
                'title' => 'Home',
                'status' => 'published',
                'template' => 'landing',
                'seo_title' => 'Arab Academy | Learn Arabic Online - Kids, Teens & Adults',
                'seo_description' => 'The trusted way to learn Arabic online. Courses for kids, teens, and adults available 24/7 with certified native speakers.',
                'published_at' => now(),
            ]
        );

        // Hero Section (Exact match to screenshot!)
        PageSection::updateOrCreate(
            ['page_id' => $homePage->id, 'section_type' => 'hero'],
            [
                'title' => 'Hero Banner',
                'order' => 1,
                'is_active' => true,
                'content' => [
                    'headline' => 'Start Your Journey to Fluency with Arab Academy',
                    'subheadline' => 'Our Online Arabic courses for kids, teens, and adults are available 24/7 for all levels (beginner to advanced).',
                    'primary_btn_text' => 'START LEARNING TODAY',
                    'primary_btn_url' => '/courses',
                    'secondary_btn_text' => 'FREE LESSON',
                    'secondary_btn_url' => '/courses',
                    'hero_badge' => 'THE TRUSTED WAY TO LEARN ARABIC',
                    'image' => '/images/hero/arabacademy_hero_student.png',
                ],
                'settings' => [
                    'style' => 'light',
                    'align' => 'left',
                    'primary_color' => '#9C2444',
                ],
            ]
        );

        // Courses Highlights Section
        PageSection::updateOrCreate(
            ['page_id' => $homePage->id, 'section_type' => 'courses'],
            [
                'title' => 'Our Core Arabic Programs',
                'order' => 2,
                'is_active' => true,
                'content' => [
                    'title' => 'Comprehensive Arabic Courses for Every Learner',
                    'subtitle' => 'Whether you need conversational fluency, academic mastery, or religious comprehension.',
                    'courses' => [
                        [
                            'title' => 'Modern Standard Arabic (MSA)',
                            'tag' => 'Most Popular',
                            'level' => 'All Levels (Beginner to Advanced)',
                            'desc' => 'The universal language of Arab media, literature, diplomacy, and higher education across 22 nations.',
                            'link' => '/courses/modern-standard-arabic',
                        ],
                        [
                            'title' => 'Egyptian Colloquial Arabic (ECA)',
                            'tag' => 'Spoken Arabic',
                            'level' => 'Everyday Fluency',
                            'desc' => 'Understand and converse naturally in the most widely understood spoken Arabic dialect across the Middle East.',
                            'link' => '/courses/egyptian-colloquial',
                        ],
                        [
                            'title' => 'Arabic for Kids & Teens',
                            'tag' => 'Ages 5 - 16',
                            'level' => 'Interactive & Fun',
                            'desc' => 'Specially designed engaging curriculum with games, stories, songs, and patient certified tutors.',
                            'link' => '/courses/kids-teens',
                        ],
                        [
                            'title' => 'Islamic & Quranic Arabic',
                            'tag' => 'Classical',
                            'level' => 'Tafseer & Recitation',
                            'desc' => 'Master classical Quranic vocabulary, grammar, and pronunciation under accredited Islamic scholars.',
                            'link' => '/courses/quranic-arabic',
                        ],
                    ],
                ],
                'settings' => [
                    'background' => '#FBFBFB',
                ],
            ]
        );

        // Why Choose Us / Features Section
        PageSection::updateOrCreate(
            ['page_id' => $homePage->id, 'section_type' => 'features'],
            [
                'title' => 'Why Choose Arab Academy',
                'order' => 3,
                'is_active' => true,
                'content' => [
                    'title' => 'Why Over 150,000 Students Trust Arab Academy',
                    'features' => [
                        [
                            'icon' => 'calendar',
                            'title' => '24/7 Scheduling Flexibility',
                            'desc' => 'Book one-on-one sessions whenever fits your timetable across any global time zone.',
                        ],
                        [
                            'icon' => 'academic',
                            'title' => 'Certified Native Instructors',
                            'desc' => 'Expert, university-educated Arabic educators trained in modern second-language pedagogy.',
                        ],
                        [
                            'icon' => 'certificate',
                            'title' => 'ALPT Accredited Certifications',
                            'desc' => 'Official proficiency assessments recognized by international universities and employers.',
                        ],
                        [
                            'icon' => 'device',
                            'title' => 'Interactive Learning Platform',
                            'desc' => 'Self-paced multimedia exercises, voice recognition practice, and comprehensive progress tracking.',
                        ],
                    ],
                ],
            ]
        );

        // Testimonials Section
        PageSection::updateOrCreate(
            ['page_id' => $homePage->id, 'section_type' => 'testimonials'],
            [
                'title' => 'Student Success Stories',
                'order' => 4,
                'is_active' => true,
                'content' => [
                    'title' => 'Loved by Diplomatic Services, Universities & Students Worldwide',
                    'testimonials' => [
                        [
                            'name' => 'Sarah Jenkins',
                            'role' => 'Middle East Analyst, Washington D.C.',
                            'text' => 'Arab Academy helped me go from zero to reading Arabic newspapers and having professional conversations in just 9 months!',
                            'rating' => 5,
                        ],
                        [
                            'name' => 'Omar Farooq',
                            'role' => 'Parent of 2 students, London',
                            'text' => 'My kids look forward to every lesson. The teachers are incredibly patient, kind, and use interactive methods that keep them hooked.',
                            'rating' => 5,
                        ],
                        [
                            'name' => 'David Miller',
                            'role' => 'Expat residing in Cairo',
                            'text' => 'The Egyptian Colloquial course transformed my daily life in Egypt. I can now negotiate, chat with taxi drivers, and make local friends effortlessly.',
                            'rating' => 5,
                        ],
                    ],
                ],
            ]
        );

        // CTA Section
        PageSection::updateOrCreate(
            ['page_id' => $homePage->id, 'section_type' => 'cta'],
            [
                'title' => 'Call to Action',
                'order' => 5,
                'is_active' => true,
                'content' => [
                    'title' => 'Start Your Arabic Learning Adventure Today',
                    'subtitle' => 'Join thousands of students achieving fluency with the pioneers of online Arabic education.',
                    'button_text' => 'GET STARTED NOW',
                    'button_url' => '/courses',
                ],
            ]
        );

        // 5. Blog Categories & Sample Posts
        $cat1 = PostCategory::updateOrCreate(['slug' => 'learning-tips'], ['name' => 'Arabic Learning Tips', 'description' => 'Best practices for accelerated learning.']);
        $cat2 = PostCategory::updateOrCreate(['slug' => 'culture'], ['name' => 'Culture & Dialects', 'description' => 'Exploring the rich Arab world.']);

        Post::updateOrCreate(
            ['slug' => 'how-to-learn-arabic-alphabet-fast'],
            [
                'title' => 'How to Master the Arabic Alphabet in Just One Week',
                'category_id' => $cat1->id,
                'author_id' => $admin->id,
                'excerpt' => 'Learn the proven step-by-step techniques to read and write Arabic letters effortlessly.',
                'content' => '<p>The Arabic alphabet might look intimidating at first, but with the right phonics and shape groupings, you can easily read words in days...</p>',
                'status' => 'published',
                'published_at' => now(),
            ]
        );
    }
}
