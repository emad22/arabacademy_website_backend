<?php

namespace Database\Seeders;

use App\Models\PageTemplate;
use Illuminate\Database\Seeder;

class PageTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'name' => 'Home Page',
                'slug' => 'home',
                'description' => 'Homepage layout with courses, academy highlights, student reviews, and a call to action.',
                'tree' => $this->pageTree('home', [
                    $this->node('home-hero', 'hero', 'Home Hero', [
                        'badge_text' => 'THE TRUSTED WAY TO LEARN ARABIC',
                        'headline' => 'Start Your Journey to Fluency with Arab Academy',
                        'subheadline' => 'Online Arabic courses for kids, teens, and adults, available 24/7 with certified native speakers.',
                        'primary_btn_text' => 'START LEARNING TODAY',
                        'primary_btn_url' => '/courses',
                        'secondary_btn_text' => 'FREE LESSON',
                        'secondary_btn_url' => '/contact',
                    ]),
                    $this->node('home-courses', 'courses', 'Arabic Courses', [
                        'title' => 'Comprehensive Arabic Courses for Every Learner',
                        'subtitle' => 'Choose a program that fits your goals and experience.',
                    ]),
                    $this->node('home-stats', 'stats', 'Academy by the Numbers', [
                        'title' => 'Arab Academy by the Numbers',
                        'items' => [
                            ['value' => '150,000+', 'label' => 'Students'],
                            ['value' => '25+', 'label' => 'Years of Experience'],
                            ['value' => '50+', 'label' => 'Certified Teachers'],
                            ['value' => '95%', 'label' => 'Student Satisfaction'],
                        ],
                    ]),
                    $this->node('home-features', 'features', 'Why Arab Academy', [
                        'title' => 'Why Students Choose Arab Academy',
                        'features' => [
                            ['title' => 'Flexible Scheduling', 'desc' => 'Book lessons around your schedule, wherever you are.'],
                            ['title' => 'Certified Native Teachers', 'desc' => 'Learn with experienced Arabic language educators.'],
                            ['title' => 'Personal Learning Plans', 'desc' => 'Follow a program tailored to your level and goals.'],
                            ['title' => 'Learn Online', 'desc' => 'Join interactive lessons from home or on the go.'],
                        ],
                    ]),
                    $this->node('home-testimonials', 'testimonials', 'Student Stories', [
                        'title' => 'Student Success Stories',
                    ]),
                    $this->node('home-cta', 'cta', 'Home Call to Action', [
                        'title' => 'Start Your Arabic Learning Journey',
                        'subtitle' => 'Book a free lesson and meet your learning advisor.',
                        'button_text' => 'BOOK A FREE LESSON',
                        'button_url' => '/contact',
                    ]),
                ]),
            ],
            [
                'name' => 'Contact Us Page',
                'slug' => 'contact-us',
                'description' => 'Contact page with an introduction, contact form, and common questions.',
                'tree' => $this->pageTree('contact-us', [
                    $this->node('contact-hero', 'hero', 'Contact Hero', [
                        'badge_text' => 'WE ARE HERE TO HELP',
                        'headline' => 'Talk to Our Arabic Learning Advisors',
                        'subheadline' => 'Tell us what you want to learn and we will help you choose the right program.',
                        'primary_btn_text' => 'SEND US A MESSAGE',
                        'primary_btn_url' => '#contact-form',
                        'secondary_btn_text' => 'EXPLORE COURSES',
                        'secondary_btn_url' => '/courses',
                    ]),
                    $this->node('contact-form', 'contact', 'Contact Form', [
                        'title' => 'Get in Touch',
                        'subtitle' => 'Our team is ready to answer your questions.',
                    ]),
                    $this->node('contact-faq', 'faq', 'Contact Questions', [
                        'title' => 'Before You Contact Us',
                        'items' => [
                            ['q' => 'Can I try a lesson before enrolling?', 'a' => 'Contact our advisors to arrange a free introductory lesson.'],
                            ['q' => 'How do online lessons work?', 'a' => 'Lessons are live and one-to-one with a qualified Arabic teacher.'],
                            ['q' => 'Can I choose my lesson times?', 'a' => 'Yes. Our advisors will help you find a schedule that works for you.'],
                        ],
                    ]),
                ]),
            ],
            [
                'name' => 'About Us Page',
                'slug' => 'about-us',
                'description' => 'About page introducing Arab Academy, its teaching approach, and its educators.',
                'tree' => $this->pageTree('about-us', [
                    $this->node('about-hero', 'hero', 'About Hero', [
                        'badge_text' => 'ABOUT ARAB ACADEMY',
                        'headline' => 'Making Arabic Learning Personal and Accessible',
                        'subheadline' => 'We connect learners around the world with expert teachers and practical Arabic programs.',
                        'primary_btn_text' => 'EXPLORE OUR COURSES',
                        'primary_btn_url' => '/courses',
                        'secondary_btn_text' => 'CONTACT OUR TEAM',
                        'secondary_btn_url' => '/contact',
                    ]),
                    $this->node('about-story', 'rich_text', 'Our Story', [
                        'content' => '<h2>Our Mission</h2><p>Arab Academy helps students build real-world Arabic skills through personal instruction, flexible online learning, and a curriculum shaped around each learner.</p><p>Our teachers support students at every stage, from their first Arabic letters to advanced conversation and professional study.</p>',
                        'max_width' => 'wide',
                    ]),
                    $this->node('about-stats', 'stats', 'Our Impact', [
                        'title' => 'Learning Without Borders',
                        'items' => [
                            ['value' => '150,000+', 'label' => 'Students'],
                            ['value' => '90+', 'label' => 'Countries'],
                            ['value' => '25+', 'label' => 'Years of Experience'],
                            ['value' => '24/7', 'label' => 'Flexible Learning'],
                        ],
                    ]),
                    $this->node('about-team', 'team', 'Meet Our Teachers', [
                        'title' => 'Meet Our Expert Teachers',
                        'subtitle' => 'Learn with qualified, supportive Arabic language educators.',
                    ]),
                    $this->node('about-cta', 'cta', 'About Call to Action', [
                        'title' => 'Begin Learning Arabic with Us',
                        'subtitle' => 'Find the right course for your goals.',
                        'button_text' => 'VIEW COURSES',
                        'button_url' => '/courses',
                    ]),
                ]),
            ],
        ];

        foreach ($templates as $template) {
            PageTemplate::updateOrCreate(
                ['slug' => $template['slug']],
                [
                    'name' => $template['name'],
                    'category' => 'block',
                    'description' => $template['description'],
                    'tree' => $template['tree'],
                    'user_id' => null,
                    'is_global' => true,
                ]
            );
        }
    }

    private function pageTree(string $slug, array $children): array
    {
        return [
            'id' => 'template-' . $slug,
            'type' => 'container',
            'name' => 'Page Content',
            'layout' => ['direction' => 'column', 'gap' => '0px', 'wrap' => false],
            'style' => [],
            'advanced' => [],
            'children' => $children,
        ];
    }

    private function node(string $id, string $type, string $name, array $content): array
    {
        return [
            'id' => 'template-' . $id,
            'type' => $type,
            'name' => $name,
            'content' => $content,
            'style' => [],
            'advanced' => [],
        ];
    }
}