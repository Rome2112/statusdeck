<?php

namespace Database\Seeders;

use App\Models\Monitor;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Laravel', 'url' => 'https://laravel.com'],
            ['name' => 'GitHub', 'url' => 'https://github.com'],
            ['name' => 'HTTP Status', 'url' => 'https://httpstat.us/200'],
        ] as $monitor) {
            Monitor::query()->updateOrCreate(
                ['url' => $monitor['url']],
                [
                    'name' => $monitor['name'],
                    'check_interval' => 60,
                    'timeout' => 5,
                    'expected_status' => 200,
                    'next_check_at' => now(),
                ],
            );
        }
    }
}
