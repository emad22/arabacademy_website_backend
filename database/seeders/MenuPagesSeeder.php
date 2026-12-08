<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Models\PageSection;
use Illuminate\Database\Seeder;

class MenuPagesSeeder extends Seeder
{
    public function run(): void
    {
        // =========================================================================
        // 1. HOME PAGE (slug: 'home')
        // =========================================================================
        $home = Page::updateOrCreate(
            ['slug' => 'home'],
            [
                'title' => 'Home',
                'status' => 'published',
                'template' => 'default',
                'seo_title' => 'Arab Academy | Learn Arabic Online - Kids, Teens & Adults',
                'seo_description' => 'The trusted way to learn Arabic online. Courses for kids, teens, and adults available 24/7 with certified native speakers from Cairo.',
                'seo_keywords' => 'arabic online, learn arabic, arabic courses, cairo arabic, alpt test',
                'published_at' => now(),
            ]
        );

        if ($home->sections()->count() == 0) {
            PageSection::create([
                'page_id' => $home->id, 'section_type' => 'hero', 'title' => 'Hero Banner', 'order' => 1, 'is_active' => true,
                'content' => [
                    'headline' => 'Start Your Journey to Fluency with Arab Academy',
                    'subheadline' => 'Online Arabic courses for kids, teens, and adults — 24/7 with certified native speakers from Cairo.',
                    'primary_btn_text' => 'START LEARNING TODAY', 'primary_btn_url' => '/courses',
                    'secondary_btn_text' => 'FREE LESSON', 'secondary_btn_url' => '/contact-us',
                    'badge_text' => 'THE TRUSTED WAY TO LEARN ARABIC',
                    'image' => '/images/hero/arabacademy_hero_student.png',
                ],
            ]);
            PageSection::create([
                'page_id' => $home->id, 'section_type' => 'courses', 'title' => 'Our Core Arabic Programs', 'order' => 2, 'is_active' => true,
                'content' => [
                    'title' => 'Comprehensive Arabic Courses for Every Learner',
                    'subtitle' => 'Whether you need conversational fluency, academic mastery, or religious comprehension.',
                ],
            ]);
            PageSection::create([
                'page_id' => $home->id, 'section_type' => 'stats', 'title' => 'Arab Academy by the Numbers', 'order' => 3, 'is_active' => true,
                'content' => [
                    'title' => 'Arab Academy by the Numbers',
                    'items' => [
                        ['value' => '150,000+', 'label' => 'Students Taught'],
                        ['value' => '25+', 'label' => 'Years of Excellence'],
                        ['value' => '50+', 'label' => 'Certified Cairo Teachers'],
                        ['value' => '95%', 'label' => 'Satisfaction Rate'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $home->id, 'section_type' => 'features', 'title' => 'Why Choose Us', 'order' => 4, 'is_active' => true,
                'content' => [
                    'title' => 'Why 150,000 Students Trust Arab Academy',
                    'items' => [
                        ['icon' => '🎓', 'title' => 'Certified Native Teachers', 'desc' => 'University-educated Egyptian educators specialized in teaching Arabic to non-native speakers.'],
                        ['icon' => '🌍', 'title' => 'Global Community', 'desc' => 'Trusted by students, diplomats, and institutions in 90+ countries worldwide.'],
                        ['icon' => '📅', 'title' => 'Flexible 24/7 Scheduling', 'desc' => 'Book 1-on-1 sessions at any time that fits your schedule across any time zone.'],
                        ['icon' => '📋', 'title' => 'ALPT Official Prep', 'desc' => 'Prepare for the official Arabic Language Proficiency Test with an accredited exam center.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $home->id, 'section_type' => 'testimonials', 'title' => 'Loved by Students Worldwide', 'order' => 5, 'is_active' => true,
                'content' => [
                    'title' => 'Loved by Students Worldwide',
                    'items' => [
                        ['name' => 'Sarah J.', 'role' => 'US Diplomat', 'text' => 'Arab Academy transformed my Arabic. The 1-on-1 teachers are incredible and patient.', 'stars' => 5],
                        ['name' => 'Ahmed K.', 'role' => 'Business Professional', 'text' => 'Best online Arabic course I have ever taken. The scheduling flexibility made all the difference.', 'stars' => 5],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $home->id, 'section_type' => 'faq', 'title' => 'Frequently Asked Questions', 'order' => 6, 'is_active' => true,
                'content' => [
                    'title' => 'Frequently Asked Questions',
                    'items' => [
                        ['q' => 'What Arabic dialects do you teach?', 'a' => 'We teach Modern Standard Arabic (MSA), Egyptian Colloquial Arabic (ECA), and Classical Quranic Arabic.'],
                        ['q' => 'How long does it take to reach conversational fluency?', 'a' => 'Most students achieve practical conversational skills within 3-6 months with 2-3 weekly 1-on-1 lessons.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $home->id, 'section_type' => 'cta', 'title' => 'Start Your Arabic Learning Journey Today', 'order' => 7, 'is_active' => true,
                'content' => [
                    'title' => 'Start Your Arabic Learning Journey Today',
                    'subtitle' => 'Book a free trial lesson with one of our expert Cairo educators.',
                    'button_text' => 'Get Started Free',
                    'button_url' => '/courses',
                ],
            ]);
        }

        // =========================================================================
        // 2. HOW IT WORKS PAGE (slug: 'how-it-works')
        // =========================================================================
        $howItWorks = Page::updateOrCreate(
            ['slug' => 'how-it-works'],
            [
                'title' => 'How it Works',
                'status' => 'published',
                'template' => 'default',
                'seo_title' => 'How It Works | Arab Academy Online Arabic Learning',
                'seo_description' => 'Learn how Arab Academy works. Our proven 4-step system connects you 1-on-1 with certified native instructors in Cairo with 24/7 flexibility.',
                'seo_keywords' => 'how it works, arabic learning method, online arabic lessons, 1-on-1 arabic tutoring',
                'published_at' => now(),
            ]
        );

        if ($howItWorks->sections()->count() == 0) {
            PageSection::create([
                'page_id' => $howItWorks->id, 'section_type' => 'hero', 'title' => 'How It Works Hero', 'order' => 1, 'is_active' => true,
                'content' => [
                    'headline' => 'How Arab Academy Works: Your Proven Path to Arabic Fluency',
                    'subheadline' => 'A clear, 4-step framework combining certified native instructors from Cairo, interactive multimedia coursework, and 24/7 flexible scheduling.',
                    'primary_btn_text' => 'VIEW COURSES', 'primary_btn_url' => '/courses',
                    'secondary_btn_text' => 'SEE PRICING PLANS', 'secondary_btn_url' => '/pricing',
                    'badge_text' => 'THE 4-STEP PROVEN FRAMEWORK',
                    'bg_color' => '#1a1a2e', 'text_color' => '#ffffff',
                ],
            ]);
            PageSection::create([
                'page_id' => $howItWorks->id, 'section_type' => 'features', 'title' => 'The 4-Step Process', 'order' => 2, 'is_active' => true,
                'content' => [
                    'title' => 'How You Learn Arabic With Us in 4 Simple Steps',
                    'subtitle' => 'From day one to confident conversation — our structured methodology makes learning smooth and enjoyable.',
                    'items' => [
                        ['icon' => '1️⃣', 'title' => 'Step 1: Free Assessment & Goal Setting', 'desc' => 'Take our free online proficiency assessment or consult with an academic advisor.'],
                        ['icon' => '2️⃣', 'title' => 'Step 2: Choose Your Track & 24/7 Schedule', 'desc' => 'Select Modern Standard Arabic, Egyptian Colloquial, or Quranic studies and book sessions 24/7.'],
                        ['icon' => '3️⃣', 'title' => 'Step 3: Live 1-on-1 Lessons with Cairo Educators', 'desc' => 'Engage in live virtual sessions with certified Egyptian teachers for authentic practice.'],
                        ['icon' => '4️⃣', 'title' => 'Step 4: Track Progress & Earn Official Certification', 'desc' => 'Reinforce learning with multimedia exercises and earn accredited certificates.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $howItWorks->id, 'section_type' => 'stats', 'title' => 'Impact by the Numbers', 'order' => 3, 'is_active' => true,
                'content' => [
                    'title' => 'The Arab Academy Advantage',
                    'items' => [
                        ['value' => '4 Steps', 'label' => 'To Real Fluency'],
                        ['value' => '24/7', 'label' => 'Global Lesson Availability'],
                        ['value' => '1-on-1', 'label' => 'Personalized Tutoring'],
                        ['value' => '100%', 'label' => 'Certified Native Teachers'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $howItWorks->id, 'section_type' => 'testimonials', 'title' => 'Student Experiences', 'order' => 4, 'is_active' => true,
                'content' => [
                    'title' => 'Hear From Our Students',
                    'items' => [
                        ['name' => 'Michael T.', 'role' => 'Journalist', 'text' => 'The step-by-step structure is what kept me going. I went from zero Arabic to interviewing locals in Cairo within 9 months.', 'stars' => 5],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $howItWorks->id, 'section_type' => 'faq', 'title' => 'How It Works FAQ', 'order' => 5, 'is_active' => true,
                'content' => [
                    'title' => 'Frequently Asked Questions About Our Process',
                    'items' => [
                        ['q' => 'What do I need to attend live classes?', 'a' => 'Just a computer, laptop, or tablet with internet access, a webcam, and a headset.'],
                        ['q' => 'How long is each live lesson?', 'a' => 'Live 1-on-1 sessions are 50 minutes long.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $howItWorks->id, 'section_type' => 'cta', 'title' => 'Ready to Start?', 'order' => 6, 'is_active' => true,
                'content' => [
                    'title' => 'Ready to Experience Arab Academy?',
                    'subtitle' => 'Book your free trial lesson and start speaking Arabic from your very first session.',
                    'button_text' => 'Explore Our Courses',
                    'button_url' => '/courses',
                ],
            ]);
        }

        // =========================================================================
        // 3. COURSES PAGE (slug: 'courses')
        // =========================================================================
        $courses = Page::updateOrCreate(
            ['slug' => 'courses'],
            [
                'title' => 'Courses',
                'status' => 'published',
                'template' => 'default',
                'seo_title' => 'Arabic Courses Online | Modern Standard, Egyptian & Quranic - Arab Academy',
                'seo_description' => 'Explore accredited Arabic courses for all ages and proficiency levels. Modern Standard Arabic (MSA), Egyptian Colloquial, Quranic Arabic, and Kids programs.',
                'seo_keywords' => 'arabic courses, learn modern standard arabic, egyptian arabic lessons, arabic for kids, quranic arabic',
                'published_at' => now(),
            ]
        );

        if ($courses->sections()->count() == 0) {
            PageSection::create([
                'page_id' => $courses->id, 'section_type' => 'hero', 'title' => 'Courses Hero', 'order' => 1, 'is_active' => true,
                'content' => [
                    'headline' => 'Comprehensive Arabic Courses for Every Learner & Goal',
                    'subheadline' => 'Master Modern Standard Arabic, speak fluent Egyptian colloquial, or study classical Quranic Arabic with certified native educators from Cairo.',
                    'primary_btn_text' => 'VIEW PRICING & PLANS', 'primary_btn_url' => '/pricing',
                    'secondary_btn_text' => 'FREE CONSULTATION', 'secondary_btn_url' => '/contact-us',
                    'badge_text' => 'ACCREDITED ARABIC CURRICULA',
                    'bg_color' => '#1e3a5f', 'text_color' => '#ffffff',
                ],
            ]);
            PageSection::create([
                'page_id' => $courses->id, 'section_type' => 'courses', 'title' => 'Our Core Courses', 'order' => 2, 'is_active' => true,
                'content' => [
                    'title' => 'Explore Our Arabic Language Tracks',
                    'subtitle' => 'Tailored curricula designed for all age groups, skill levels, and learning ambitions.',
                ],
            ]);
            PageSection::create([
                'page_id' => $courses->id, 'section_type' => 'features', 'title' => 'Course Features', 'order' => 3, 'is_active' => true,
                'content' => [
                    'title' => 'What Every Arab Academy Course Includes',
                    'items' => [
                        ['icon' => '👨‍🏫', 'title' => '1-on-1 Native Instruction', 'desc' => 'Live private tutoring with certified Egyptian educators.'],
                        ['icon' => '📚', 'title' => 'Digital Learning Portal', 'desc' => 'Unlimited 24/7 access to interactive textbooks and audios.'],
                        ['icon' => '🎯', 'title' => 'Structured CEFR Alignment', 'desc' => 'Curricula structured from beginner to advanced.'],
                        ['icon' => '📜', 'title' => 'Accredited Certificates', 'desc' => 'Official certificates of completion for each level.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $courses->id, 'section_type' => 'stats', 'title' => 'Course Statistics', 'order' => 4, 'is_active' => true,
                'content' => [
                    'title' => 'World-Class Arabic Pedagogy',
                    'items' => [
                        ['value' => '6 Tracks', 'label' => 'Specialized Programs'],
                        ['value' => '50+', 'label' => 'Certified Educators'],
                        ['value' => '150,000+', 'label' => 'Enrolled Learners'],
                        ['value' => '95%', 'label' => 'Exam Pass Rate'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $courses->id, 'section_type' => 'faq', 'title' => 'Courses FAQ', 'order' => 5, 'is_active' => true,
                'content' => [
                    'title' => 'Course Selection Questions',
                    'items' => [
                        ['q' => 'Which course is best for absolute beginners?', 'a' => 'For reading and formal media, start with Modern Standard Arabic. For travel and daily speaking, start with Egyptian Colloquial.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $courses->id, 'section_type' => 'cta', 'title' => 'Need Help Choosing?', 'order' => 6, 'is_active' => true,
                'content' => [
                    'title' => 'Not Sure Which Course to Pick?',
                    'subtitle' => 'Our Cairo academic advisors will evaluate your background and recommend the ideal course for you.',
                    'button_text' => 'Speak with an Advisor',
                    'button_url' => '/contact-us',
                ],
            ]);
        }

        // =========================================================================
        // 4. PRICING PAGE (slug: 'pricing')
        // =========================================================================
        $pricing = Page::updateOrCreate(
            ['slug' => 'pricing'],
            [
                'title' => 'Pricing',
                'status' => 'published',
                'template' => 'default',
                'seo_title' => 'Affordable Pricing & Plans | Arab Academy Online Arabic Lessons',
                'seo_description' => 'Flexible, transparent pricing for 1-on-1 online Arabic tutoring. Choose Starter, Standard, or Intensive immersion plans. No long-term contracts.',
                'seo_keywords' => 'arabic lesson pricing, online arabic costs, 1-on-1 arabic tutoring prices, cheap arabic courses',
                'published_at' => now(),
            ]
        );

        if ($pricing->sections()->count() == 0) {
            PageSection::create([
                'page_id' => $pricing->id, 'section_type' => 'hero', 'title' => 'Pricing Hero', 'order' => 1, 'is_active' => true,
                'content' => [
                    'headline' => 'Simple, Transparent Pricing with No Hidden Fees',
                    'subheadline' => 'Affordable monthly plans featuring private 1-on-1 live instruction with certified native Cairo teachers. Pause or cancel anytime.',
                    'primary_btn_text' => 'VIEW PRICING PLANS', 'primary_btn_url' => '#pricing',
                    'secondary_btn_text' => 'TRY A FREE LESSON', 'secondary_btn_url' => '/contact-us',
                    'badge_text' => '100% SATISFACTION GUARANTEE',
                    'bg_color' => '#1a1a2e', 'text_color' => '#ffffff',
                ],
            ]);
            PageSection::create([
                'page_id' => $pricing->id, 'section_type' => 'pricing', 'title' => 'Membership Plans', 'order' => 2, 'is_active' => true,
                'content' => [
                    'title' => 'Choose the Right Learning Plan for Your Budget',
                    'subtitle' => 'All plans include live 1-on-1 lessons, 24/7 digital portal access, and accredited certificates.',
                ],
            ]);
            PageSection::create([
                'page_id' => $pricing->id, 'section_type' => 'features', 'title' => 'What is Included', 'order' => 3, 'is_active' => true,
                'content' => [
                    'title' => 'Every Arab Academy Plan Includes',
                    'items' => [
                        ['icon' => '👤', 'title' => 'Dedicated Native Tutor', 'desc' => 'Work consistently with your preferred certified native instructor.'],
                        ['icon' => '📖', 'title' => 'All Learning Materials Included', 'desc' => 'Full 24/7 access to digital textbooks and portals.'],
                        ['icon' => '🔄', 'title' => 'Flexible Rescheduling', 'desc' => 'Reschedule classes up to 12 hours in advance without penalty.'],
                        ['icon' => '🏅', 'title' => 'Official Certificate', 'desc' => 'Verifiable completion certificate for each level.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $pricing->id, 'section_type' => 'stats', 'title' => 'Guaranteed Value', 'order' => 4, 'is_active' => true,
                'content' => [
                    'title' => 'Invest in Your Arabic Fluency',
                    'items' => [
                        ['value' => '100%', 'label' => 'Money-Back Guarantee'],
                        ['value' => '0', 'label' => 'Hidden Fees or Contracts'],
                        ['value' => '24/7', 'label' => 'Class Time Availability'],
                        ['value' => '150,000+', 'label' => 'Students Satisfied'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $pricing->id, 'section_type' => 'faq', 'title' => 'Pricing FAQ', 'order' => 5, 'is_active' => true,
                'content' => [
                    'title' => 'Billing & Subscription Questions',
                    'items' => [
                        ['q' => 'Can I cancel or pause my subscription at any time?', 'a' => 'Yes! There are no lock-in contracts. You can easily pause or cancel at any time.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $pricing->id, 'section_type' => 'cta', 'title' => 'Start Your Arabic Journey Risk-Free', 'order' => 6, 'is_active' => true,
                'content' => [
                    'title' => 'Start Your Arabic Journey Risk-Free Today',
                    'subtitle' => 'Sign up for a free introductory lesson and meet your native Cairo instructor.',
                    'button_text' => 'Get Started Free',
                    'button_url' => '/contact-us',
                ],
            ]);
        }

        // =========================================================================
        // 5. CONTACT US PAGE (slug: 'contact-us')
        // =========================================================================
        $contact = Page::updateOrCreate(
            ['slug' => 'contact-us'],
            [
                'title' => 'Contact us',
                'status' => 'published',
                'template' => 'default',
                'seo_title' => 'Contact Arab Academy | Reach Our Cairo Advisors',
                'seo_description' => 'Get in touch with Arab Academy. Our Cairo academic advisors are available via live chat, WhatsApp, phone, and email to answer your questions.',
                'seo_keywords' => 'contact arab academy, customer support, cairo arabic school, arabic advisor',
                'published_at' => now(),
            ]
        );

        if ($contact->sections()->count() == 0) {
            PageSection::create([
                'page_id' => $contact->id, 'section_type' => 'hero', 'title' => 'Contact Hero', 'order' => 1, 'is_active' => true,
                'content' => [
                    'headline' => 'Get in Touch with Our Arabic Advisors',
                    'subheadline' => 'Have questions about course selection, levels, or schedules? Our Cairo academic team is here to assist you.',
                    'primary_btn_text' => 'SEND US A MESSAGE', 'primary_btn_url' => '#contact-form',
                    'secondary_btn_text' => 'EXPLORE COURSES', 'secondary_btn_url' => '/courses',
                    'badge_text' => 'WE ARE HERE TO HELP',
                    'bg_color' => '#1a1a2e', 'text_color' => '#ffffff',
                ],
            ]);
            PageSection::create([
                'page_id' => $contact->id, 'section_type' => 'contact', 'title' => 'Contact Form', 'order' => 2, 'is_active' => true,
                'content' => [
                    'title' => 'Send Us a Message',
                    'subtitle' => 'Fill out the form below and one of our Cairo educational advisors will reply within 24 hours.',
                ],
            ]);
            PageSection::create([
                'page_id' => $contact->id, 'section_type' => 'faq', 'title' => 'Contact FAQ', 'order' => 3, 'is_active' => true,
                'content' => [
                    'title' => 'Before You Contact Us',
                    'items' => [
                        ['q' => 'Can I test my level before enrolling?', 'a' => 'Yes, our advisors will guide you through our free diagnostic assessment.'],
                    ],
                ],
            ]);
        }

        // =========================================================================
        // 6. ABOUT US PAGE (slug: 'about-us')
        // =========================================================================
        $about = Page::updateOrCreate(
            ['slug' => 'about-us'],
            [
                'title' => 'About Us',
                'status' => 'published',
                'template' => 'default',
                'seo_title' => 'About Arab Academy | 25+ Years Teaching Arabic Online',
                'seo_description' => 'Founded in Cairo in 1999, Arab Academy is the world pioneer in online Arabic language education, trusted by 150,000+ students and global organizations.',
                'seo_keywords' => 'about arab academy, cairo arabic academy, 25 years teaching arabic, native arabic teachers',
                'published_at' => now(),
            ]
        );

        if ($about->sections()->count() == 0) {
            PageSection::create([
                'page_id' => $about->id, 'section_type' => 'hero', 'title' => 'About Hero', 'order' => 1, 'is_active' => true,
                'content' => [
                    'headline' => '25+ Years of Excellence in Arabic Language Education',
                    'subheadline' => 'Pioneering online Arabic instruction since 1999 from Cairo — trusted by global diplomats, leading universities, and over 150,000 learners worldwide.',
                    'primary_btn_text' => 'EXPLORE COURSES', 'primary_btn_url' => '/courses',
                    'secondary_btn_text' => 'CONTACT OUR TEAM', 'secondary_btn_url' => '/contact-us',
                    'badge_text' => 'ESTABLISHED IN CAIRO (1999)',
                    'bg_color' => '#1e3a5f', 'text_color' => '#ffffff',
                ],
            ]);
            PageSection::create([
                'page_id' => $about->id, 'section_type' => 'stats', 'title' => 'Our Impact in Numbers', 'order' => 2, 'is_active' => true,
                'content' => [
                    'title' => 'Our Impact in Numbers',
                    'items' => [
                        ['value' => '25+', 'label' => 'Years of Excellence'],
                        ['value' => '150,000+', 'label' => 'Graduated Learners'],
                        ['value' => '90+', 'label' => 'Countries Reached'],
                        ['value' => '50+', 'label' => 'Certified Educators in Cairo'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $about->id, 'section_type' => 'features', 'title' => 'Our Mission & Philosophy', 'order' => 3, 'is_active' => true,
                'content' => [
                    'title' => 'Why Arab Academy Was Founded',
                    'items' => [
                        ['icon' => '🏛️', 'title' => 'Rooted in Cairo Heritage', 'desc' => 'Cairo is the historic cultural capital of the Arab world.'],
                        ['icon' => '💡', 'title' => 'Pioneering Online EdTech', 'desc' => 'We were among the very first institutions worldwide to bring language learning online.'],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $about->id, 'section_type' => 'partners', 'title' => 'Our Global Partners', 'order' => 4, 'is_active' => true,
                'content' => [
                    'title' => 'Trusted by Leading Global Institutions',
                ],
            ]);
            PageSection::create([
                'page_id' => $about->id, 'section_type' => 'testimonials', 'title' => 'Student Testimonials', 'order' => 5, 'is_active' => true,
                'content' => [
                    'title' => 'Loved by Students Worldwide',
                    'items' => [
                        ['name' => 'David M.', 'role' => 'Middle East Policy Analyst', 'text' => 'The teachers at Arab Academy are second to none.', 'stars' => 5],
                    ],
                ],
            ]);
            PageSection::create([
                'page_id' => $about->id, 'section_type' => 'cta', 'title' => 'Join Arab Academy Today', 'order' => 6, 'is_active' => true,
                'content' => [
                    'title' => 'Begin Your Arabic Journey with Us',
                    'subtitle' => 'Join over 150,000 learners and experience the most respected Arabic learning program in the world.',
                    'button_text' => 'Explore Our Courses',
                    'button_url' => '/courses',
                ],
            ]);
        }
    }
}
