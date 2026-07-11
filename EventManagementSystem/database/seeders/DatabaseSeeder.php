<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        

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
        $this->command->info('🎫 Coupons: SAVE10, FLAT50');
    }
}
