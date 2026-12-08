<?php

use App\Models\Page;
use App\Models\PageSection;

// Create home page if not exists
$home = Page::firstOrCreate(
    ['slug' => 'home'],
    [
        'title' => 'Home',
        'status' => 'published',
        'template' => 'default',
        'seo_title' => 'Arab Academy | Learn Arabic Online',
        'seo_description' => 'The trusted way to learn Arabic online.',
    ]
);
echo "Home page ID: {$home->id}\n";

if ($home->sections()->count() == 0) {
    PageSection::create([
        'page_id' => $home->id, 'section_type' => 'hero', 'title' => 'Hero Banner', 'order' => 1, 'is_active' => true,
        'content' => [
            'headline' => 'Start Your Journey to Fluency with Arab Academy',
            'subheadline' => 'Online Arabic courses for kids, teens, and adults — 24/7 with certified native speakers.',
            'primary_btn_text' => 'START LEARNING TODAY', 'primary_btn_url' => '/courses',
            'secondary_btn_text' => 'FREE LESSON', 'secondary_btn_url' => '/courses',
            'badge_text' => 'Trusted by 150,000+ Students',
            'bg_color' => '#1a1a2e', 'text_color' => '#ffffff',
        ],
    ]);
    PageSection::create([
        'page_id' => $home->id, 'section_type' => 'stats', 'title' => 'Stats', 'order' => 2, 'is_active' => true,
        'content' => [
            'title' => 'Arab Academy by the Numbers',
            'items' => [
                ['value' => '150,000+', 'label' => 'Students'],
                ['value' => '25+', 'label' => 'Years'],
                ['value' => '50+', 'label' => 'Teachers'],
                ['value' => '95%', 'label' => 'Satisfaction Rate'],
            ],
        ],
    ]);
    PageSection::create([
        'page_id' => $home->id, 'section_type' => 'courses', 'title' => 'Our Courses', 'order' => 3, 'is_active' => true,
        'content' => ['title' => 'Comprehensive Arabic Courses', 'subtitle' => 'Tailored tracks for all levels and dialects'],
    ]);
    PageSection::create([
        'page_id' => $home->id, 'section_type' => 'features', 'title' => 'Why Choose Us', 'order' => 4, 'is_active' => true,
        'content' => [
            'title' => 'Why 150,000 Students Trust Arab Academy',
            'items' => [
                ['icon' => '🎓', 'title' => 'Certified Teachers', 'desc' => 'Native Egyptians with formal certifications.'],
                ['icon' => '🌍', 'title' => '150k+ Students', 'desc' => 'Trusted by students in 90+ countries worldwide.'],
                ['icon' => '📅', 'title' => 'Flexible Schedule', 'desc' => 'Book sessions 24/7 at your convenience.'],
                ['icon' => '📋', 'title' => 'ALPT Prep', 'desc' => 'Official Arabic Language Proficiency Test preparation.'],
            ],
        ],
    ]);
    PageSection::create([
        'page_id' => $home->id, 'section_type' => 'testimonials', 'title' => 'Testimonials', 'order' => 5, 'is_active' => true,
        'content' => [
            'title' => 'Loved by Students Worldwide',
            'items' => [
                ['name' => 'Sarah J.', 'role' => 'US Diplomat', 'text' => 'Arab Academy transformed my Arabic. The teachers are incredible.', 'stars' => 5],
                ['name' => 'Ahmed K.', 'role' => 'Business Professional', 'text' => 'Best online Arabic course I have ever taken. Highly recommend!', 'stars' => 5],
            ],
        ],
    ]);
    PageSection::create([
        'page_id' => $home->id, 'section_type' => 'faq', 'title' => 'FAQ', 'order' => 6, 'is_active' => true,
        'content' => [
            'title' => 'Frequently Asked Questions',
            'items' => [
                ['q' => 'What Arabic dialects do you teach?', 'a' => 'We teach Modern Standard Arabic (MSA), Egyptian Arabic, and Quranic Arabic.'],
                ['q' => 'How long to reach basic fluency?', 'a' => 'Most students achieve basic conversational skills within 3-6 months with regular lessons.'],
                ['q' => 'Do you offer group or private lessons?', 'a' => 'We offer both private 1-on-1 lessons and small group sessions.'],
                ['q' => 'What is the ALPT exam?', 'a' => 'The Arabic Language Proficiency Test (ALPT) is the official standardized test. Arab Academy is an official exam center.'],
            ],
        ],
    ]);
    PageSection::create([
        'page_id' => $home->id, 'section_type' => 'cta', 'title' => 'CTA', 'order' => 7, 'is_active' => true,
        'content' => [
            'title' => 'Start Your Arabic Learning Journey Today',
            'subtitle' => 'Book a free trial lesson with one of our expert Cairo educators.',
            'button_text' => 'Get Started Free',
            'button_url' => '/courses',
        ],
    ]);
    echo "Home sections created!\n";
} else {
    echo "Home sections already exist: " . $home->sections()->count() . "\n";
}

// Create Contact page
$contact = Page::firstOrCreate(
    ['slug' => 'contact'],
    ['title' => 'Contact Us', 'status' => 'published', 'template' => 'default']
);
if ($contact->sections()->count() == 0) {
    PageSection::create([
        'page_id' => $contact->id, 'section_type' => 'contact', 'title' => 'Contact Form', 'order' => 1, 'is_active' => true,
        'content' => ['title' => 'Get in Touch', 'subtitle' => 'Our team is ready to help you start learning Arabic.', 'show_map' => true],
    ]);
    echo "Contact page created!\n";
}

// Create About page
$about = Page::firstOrCreate(
    ['slug' => 'about'],
    ['title' => 'About Arab Academy', 'status' => 'published', 'template' => 'default']
);
if ($about->sections()->count() == 0) {
    PageSection::create([
        'page_id' => $about->id, 'section_type' => 'hero', 'title' => 'About Hero', 'order' => 1, 'is_active' => true,
        'content' => [
            'headline' => 'About Arab Academy',
            'subheadline' => 'For 25+ years, we have been the world\'s leading online Arabic learning institution — trusted by governments, universities, and individual learners alike.',
            'primary_btn_text' => 'Start Learning', 'primary_btn_url' => '/courses',
            'bg_color' => '#1e3a5f', 'text_color' => '#ffffff',
        ],
    ]);
    PageSection::create([
        'page_id' => $about->id, 'section_type' => 'stats', 'title' => 'Stats', 'order' => 2, 'is_active' => true,
        'content' => [
            'title' => 'Our Impact in Numbers',
            'items' => [
                ['value' => '25+', 'label' => 'Years of Excellence'],
                ['value' => '150,000+', 'label' => 'Students Taught'],
                ['value' => '90+', 'label' => 'Countries Reached'],
                ['value' => '50+', 'label' => 'Expert Teachers'],
            ],
        ],
    ]);
    PageSection::create([
        'page_id' => $about->id, 'section_type' => 'partners', 'title' => 'Our Partners', 'order' => 3, 'is_active' => true,
        'content' => ['title' => 'Trusted By Leading Institutions Worldwide'],
    ]);
    echo "About page created!\n";
}

echo "Done!\n";
