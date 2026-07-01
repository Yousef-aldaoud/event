<?php

namespace Database\Seeders;

use App\Models\Event;
use Illuminate\Database\Seeder;

class PublicEventSeeder extends Seeder
{
    public function run(): void
    {
        Event::create([
            'user_id' => 1,
            'title' => 'مهرجان دمشق الدولي',
            'type' => 'concert',
            'budget' => 10000,
            'event_date' => '2026-08-01',
            'location' => 'دمشق',
            'guests_count' => 500,
            'is_public' => true,
            'status' => 'published'
        ]);

        Event::create([
            'user_id' => 1,
            'title' => 'معرض الكتاب',
            'type' => 'other',
            'budget' => 5000,
            'event_date' => '2026-09-15',
            'location' => 'بيروت',
            'guests_count' => 300,
            'is_public' => true,
            'status' => 'published'
        ]);
    }
}
