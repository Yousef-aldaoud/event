<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Service;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // ✅ أنشئ مزود (Provider)
        $provider = User::create([
            'name' => 'مزود تجريبي',
            'email' => 'provider@test.com',
            'password' => bcrypt('password123'),
            'role' => 'provider',
        ]);

        // ✅ أنشئ منظم (Organizer)
        $organizer = User::create([
            'name' => 'منظم تجريبي',
            'email' => 'yyyy@gmail.com',
            'password' => bcrypt('qwe123'),
            'role' => 'organizer',
        ]);

        // ✅ أنشئ أدمن (Admin)
        User::create([
            'name' => 'أدمن',
            'email' => 'admin@test.com',
            'password' => bcrypt('admin123'),
            'role' => 'admin',
        ]);

        // ✅ أنشئ خدمات
        $services = [
            [
                'name' => 'قاعة أفراح الفاخرة',
                'description' => 'قاعة فاخرة للأعراس والمناسبات، تتسع لـ 500 ضيف',
                'category' => 'venue',
                'price' => 2500.00,
                'location' => 'دمشق - المزة',
                'provider_id' => $provider->id,
                'status' => 'active',  // ✅ استخدم status مش is_active
            ],
            [
                'name' => 'دي جي وموسيقى حية',
                'description' => 'أفضل دي جي مع معدات صوت احترافية وإضاءة',
                'category' => 'entertainment',
                'price' => 800.00,
                'location' => 'دمشق',
                'provider_id' => $provider->id,
                'status' => 'active',
            ],
            [
                'name' => 'تصوير فيديو احترافي',
                'description' => 'تصوير فيديو 4K مع مونتاج احترافي',
                'category' => 'photography',
                'price' => 1200.00,
                'location' => 'دمشق',
                'provider_id' => $provider->id,
                'status' => 'active',
            ],
            [
                'name' => 'بوفيه مفتوح - 100 ضيف',
                'description' => 'بوفيه كامل مع 20 نوع من الأطباق الرئيسية والحلويات',
                'category' => 'catering',
                'price' => 3000.00,
                'location' => 'دمشق - المالكي',
                'provider_id' => $provider->id,
                'status' => 'active',
            ],
            [
                'name' => 'زهور وتنسيق حفلات',
                'description' => 'تنسيق زهور وديكورات للطاولات والقاعة',
                'category' => 'decor',
                'price' => 1500.00,
                'location' => 'دمشق',
                'provider_id' => $provider->id,
                'status' => 'active',
            ],
            [
                'name' => 'كعكة زفاف - 5 طوابق',
                'description' => 'كعكة زفاف فاخرة بتصميم مخصص',
                'category' => 'cake',
                'price' => 600.00,
                'location' => 'دمشق',
                'provider_id' => $provider->id,
                'status' => 'active',
            ],
            [
                'name' => 'سيارة أعراس - مرسيدس',
                'description' => 'سيارة مرسيدس S-Class مع سائق خاص',
                'category' => 'transport',
                'price' => 400.00,
                'location' => 'دمشق',
                'provider_id' => $provider->id,
                'status' => 'active',
            ],
            [
                'name' => 'مكياج وتسريحة عروس',
                'description' => 'مكياج احترافي مع تسريحة من أشهر الخبراء',
                'category' => 'beauty',
                'price' => 350.00,
                'location' => 'دمشق - أبو رمانة',
                'provider_id' => $provider->id,
                'status' => 'active',
            ],
        ];

        foreach ($services as $service) {
            Service::create($service);
        }

        // ✅ أنشئ كوبونات
        \App\Models\Coupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'min_order_amount' => 50,
            'expires_at' => now()->addMonth(),
            'is_active' => true,
        ]);

        \App\Models\Coupon::create([
            'code' => 'FLAT50',
            'discount_type' => 'fixed',
            'discount_value' => 50,
            'min_order_amount' => 200,
            'expires_at' => now()->addMonth(),
            'is_active' => true,
        ]);

        $this->command->info('✅ Database seeded successfully!');
        $this->command->info('👤 Users: organizer (yyyy@gmail.com / qwe123), provider, admin');
        $this->command->info('🎉 Services: ' . count($services) . ' services created');
        $this->command->info('🎫 Coupons: SAVE10, FLAT50');
    }
}