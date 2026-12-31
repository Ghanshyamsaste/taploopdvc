<?php

namespace Database\Seeders;

use App\Models\CardContact;
use App\Models\CardSection;
use App\Models\CardService;
use App\Models\CardSocialLink;
use App\Models\DigitalCard;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\SmartLink;
use App\Models\Subscription;
use App\Models\Template;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Safe, idempotent, zero-password showcase demo seeder.
 * Creates ONLY fictional demo cards (Prestige, Elite, Nova) when missing.
 * Never truncates, deletes, or overwrites existing client or edited card data.
 */
class ShowcaseDemoSeeder extends Seeder
{
    public function run(): void
    {
        $templates = Template::query()->get()->keyBy('key');
        if (!$templates->has('prestige') || !$templates->has('elite') || !$templates->has('nova')) {
            $this->call(CoreCatalogSeeder::class);
            $templates = Template::query()->get()->keyBy('key');
        }

        $plan = Plan::where('slug', 'executive-business')->first()
            ?? Plan::where('is_active', true)->orderBy('sort_order')->first();

        // Fictional showcase tenant (no real client data)
        $tenant = Tenant::firstOrCreate(
            ['slug' => 'mehta-advisory'],
            [
                'name' => 'Mehta Growth Advisory',
                'contact_name' => 'Aarav Mehta',
                'email' => 'showcase@taploop.example',
                'phone' => '+91 98201 23456',
                'website' => 'https://mehtaadvisory.example',
                'industry' => 'Business Consulting',
                'storage_limit_mb' => 150,
                'status' => 'ACTIVE',
                'notes' => 'Fictional public showcase demo client for Prestige, Elite, and Nova templates.',
            ]
        );

        // Non-loginable demo owner record (random 40-char password; client login is disabled anyway)
        $demoOwner = User::firstOrCreate(
            ['email' => 'showcase@taploop.example'],
            [
                'name' => 'Aarav Mehta',
                'phone' => '+91 98201 23456',
                'role' => User::ROLE_CLIENT_ADMIN,
                'status' => 'INACTIVE',
                'password' => Hash::make(Str::password(40)),
            ]
        );

        Membership::firstOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $demoOwner->id],
            ['role' => User::ROLE_CLIENT_ADMIN, 'is_primary' => true]
        );

        if ($plan && !Subscription::where('tenant_id', $tenant->id)->exists()) {
            Subscription::create([
                'tenant_id' => $tenant->id,
                'plan_id' => $plan->id,
                'status' => 'ACTIVE',
                'starts_at' => now()->toDateString(),
                'ends_at' => now()->addYears(5)->toDateString(),
                'grace_ends_at' => now()->addYears(5)->addDays(14)->toDateString(),
                'amount_paid_cents' => 0,
                'currency' => $plan->currency ?? 'INR',
                'payment_reference' => 'SHOWCASE-DEMO',
            ]);
        }

        $cardsSpec = [
            [
                'slug' => 'aarav-mehta',
                'template_key' => 'prestige',
                'portrait' => '/assets/images/demo/portrait-prestige.webp',
                'bio' => 'I help founders and growing businesses build strategy, scale operations and achieve sustainable growth.',
            ],
            [
                'slug' => 'aarav-mehta-elite',
                'template_key' => 'elite',
                'portrait' => '/assets/images/demo/portrait-elite.webp',
                'bio' => 'Strategy, growth and execution support for ambitious businesses and founders.',
            ],
            [
                'slug' => 'aarav-mehta-nova',
                'template_key' => 'nova',
                'portrait' => '/assets/images/demo/portrait-nova.webp',
                'bio' => 'I partner with business owners to solve challenges, find growth opportunities and build future-ready businesses.',
            ],
        ];

        $prestigeCard = null;

        foreach ($cardsSpec as $spec) {
            $tpl = $templates->get($spec['template_key']);
            if (!$tpl) {
                continue;
            }

            $existing = DigitalCard::withTrashed()->where('slug', $spec['slug'])->first();
            if ($existing) {
                if ($spec['template_key'] === 'prestige' && !$existing->trashed()) {
                    $prestigeCard = $existing;
                }
                continue;
            }

            $card = DigitalCard::create([
                'tenant_id' => $tenant->id,
                'template_id' => $tpl->id,
                'slug' => $spec['slug'],
                'status' => 'PUBLISHED',
                'full_name' => 'Aarav Mehta',
                'designation' => 'Founder · business consultant',
                'company_name' => 'Mehta Growth Advisory',
                'tagline' => 'DIGITAL BUSINESS CARD',
                'bio' => $spec['bio'],
                'company_description' => 'A growth advisory firm that partners with founders and business leaders to build, scale and optimize their businesses.',
                'about_heading' => 'About My Company',
                'about_cta_label' => 'Learn More',
                'about_cta_url' => 'https://mehtaadvisory.example/about',
                'services_heading' => 'Services',
                'work_heading' => 'Work & Insights',
                'connect_heading' => 'Connect With Me',
                'consultation_label' => 'Book a Consultation',
                'consultation_url' => 'https://mehtaadvisory.example/book',
                'consultation_description' => "Let's discuss your business goals and next steps.",
                'services_tile_description' => 'Strategy, growth, operations and business advisory.',
                'google_review_url' => 'https://search.google.com/local/writereview?placeid=DEMO_SHOWCASE',
                'website_url' => 'https://mehtaadvisory.example',
                'location_label' => 'Bandra Kurla Complex, Mumbai',
                'address' => 'Suite 402, Trade Centre, BKC, Mumbai 400051',
                'google_maps_url' => 'https://maps.google.com/?q=Bandra+Kurla+Complex+Mumbai',
                'profile_photo_path' => $spec['portrait'],
                'about_photo_path' => '/assets/images/demo/elite-boardroom.webp',
                'published_at' => now(),
            ]);

            if ($spec['template_key'] === 'prestige') {
                $prestigeCard = $card;
            }

            foreach ([
                ['PHONE', 'Call', '+91 98201 23456', 1],
                ['WHATSAPP', 'WhatsApp', '+91 98201 23456', 2],
                ['EMAIL', 'Email', 'showcase@taploop.example', 3],
            ] as [$type, $label, $value, $order]) {
                CardContact::create([
                    'digital_card_id' => $card->id,
                    'tenant_id' => $tenant->id,
                    'type' => $type,
                    'label' => $label,
                    'value' => $value,
                    'is_primary' => true,
                    'sort_order' => $order,
                ]);
            }

            foreach ([
                ['service', 'Business Strategy', 'Market positioning, annual planning and executive clarity.', '₹25,000', '/assets/images/demo/service-strategy.webp', 1],
                ['service', 'Growth & Scaling', 'Repeatable revenue systems and high-leverage acquisition funnels.', '₹40,000', '/assets/images/demo/service-growth.webp', 2],
                ['service', 'Operations & Efficiency', 'Workflow optimization, KPI dashboards and team playbooks.', '₹30,000', '/assets/images/demo/service-operations.webp', 3],
            ] as [$itemType, $title, $desc, $price, $img, $order]) {
                CardService::create([
                    'digital_card_id' => $card->id,
                    'tenant_id' => $tenant->id,
                    'item_type' => $itemType,
                    'title' => $title,
                    'description' => $desc,
                    'price' => $price,
                    'image_path' => $img,
                    'image_fit' => 'cover',
                    'image_position' => 'center center',
                    'sort_order' => $order,
                    'is_active' => true,
                ]);
            }

            foreach ([
                ['instagram', 'Instagram', 'https://instagram.com/', 1],
                ['linkedin', 'LinkedIn', 'https://linkedin.com/', 2],
                ['github', 'GitHub', 'https://github.com/', 3],
                ['website', 'Website', 'https://mehtaadvisory.example', 4],
            ] as [$platform, $label, $url, $order]) {
                CardSocialLink::create([
                    'digital_card_id' => $card->id,
                    'tenant_id' => $tenant->id,
                    'platform' => $platform,
                    'label' => $label,
                    'url' => $url,
                    'sort_order' => $order,
                    'is_active' => true,
                ]);
            }

            foreach (['hero', 'actions', 'feature_tiles', 'services', 'about', 'enquiry', 'socials'] as $idx => $key) {
                CardSection::create([
                    'digital_card_id' => $card->id,
                    'tenant_id' => $tenant->id,
                    'section_key' => $key,
                    'label' => ucwords(str_replace('_', ' ', $key)),
                    'is_enabled' => true,
                    'sort_order' => $idx + 1,
                ]);
            }
        }

        // Permanent showcase smart links (created only if missing)
        if ($prestigeCard) {
            SmartLink::withTrashed()->firstOrCreate(
                ['code' => 'AX82K5Q'],
                [
                    'tenant_id' => $tenant->id,
                    'label' => 'Showcase Prestige NFC Card',
                    'destination_type' => 'DIGITAL_CARD',
                    'digital_card_id' => $prestigeCard->id,
                    'source_channel' => 'NFC',
                    'is_active' => true,
                ]
            );
        }

        SmartLink::withTrashed()->firstOrCreate(
            ['code' => 'GR74M9P'],
            [
                'tenant_id' => $tenant->id,
                'label' => 'Showcase Google Review Stand',
                'destination_type' => 'GOOGLE_REVIEW',
                'destination_value' => 'https://search.google.com/local/writereview?placeid=DEMO_SHOWCASE',
                'source_channel' => 'NFC',
                'is_active' => true,
            ]
        );

        SmartLink::withTrashed()->firstOrCreate(
            ['code' => 'IG39N2V'],
            [
                'tenant_id' => $tenant->id,
                'label' => 'Showcase Instagram Tag',
                'destination_type' => 'INSTAGRAM',
                'destination_value' => 'https://instagram.com/',
                'source_channel' => 'NFC',
                'is_active' => true,
            ]
        );
    }
}
