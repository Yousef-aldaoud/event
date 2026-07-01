<?php

namespace Database\Seeders;

use App\Models\EventTemplate;
use Illuminate\Database\Seeder;

class EventTemplateSeeder extends Seeder
{
    public function run(): void
    {
        EventTemplate::create([
            'name' => 'زفاف اقتصادي',
            'type' => 'wedding',
            'title_prefix' => 'زفاف',
            'suggested_budget' => 3000,
            'suggested_location' => 'دمشق',
            'suggested_guests' => 100,
            'suggested_services' => ['قاعة بسيطة', 'طعام', 'تصوير بسيط']
        ]);

        EventTemplate::create([
            'name' => 'زفاف فاخر',
            'type' => 'wedding',
            'title_prefix' => 'زفاف',
            'suggested_budget' => 10000,
            'suggested_location' => 'دمشق',
            'suggested_guests' => 300,
            'suggested_services' => ['قاعة فاخرة', 'طعام فاخر', 'تصوير احترافي', 'ديكور', 'فرقة موسيقية']
        ]);

        EventTemplate::create([
            'name' => 'عيد ميلاد أطفال',
            'type' => 'birthday',
            'title_prefix' => 'عيد ميلاد',
            'suggested_budget' => 500,
            'suggested_location' => 'منزل',
            'suggested_guests' => 20,
            'suggested_services' => ['كيك', 'ألعاب', 'تصوير']
        ]);

        EventTemplate::create([
            'name' => 'مؤتمر شركات',
            'type' => 'corporate',
            'title_prefix' => 'مؤتمر',
            'suggested_budget' => 15000,
            'suggested_location' => 'فندق',
            'suggested_guests' => 200,
            'suggested_services' => ['قاعة مؤتمرات', 'طعام', 'تجهيزات صوت وصورة', 'تصوير']
        ]);
    }
}
