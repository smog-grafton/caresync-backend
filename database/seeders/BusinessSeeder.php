<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Business;

class BusinessSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Business::updateOrCreate(
            ['slug' => 'theotokos-healthcare'],
            [
                'name' => 'Theotokos Health Care',
                'slug' => 'theotokos-healthcare',
                'email' => 'admin@theotokoshealthcare.com',
                'phone' => '+1 (555) 123-4567',
                'address' => '123 Healthcare Avenue',
                'city' => 'Springfield',
                'state' => 'IL',
                'zip_code' => '62701',
                'country' => 'US',
                'timezone' => 'America/Chicago',
                'is_active' => true,
                'settings' => [
                    'currency' => 'USD',
                    'date_format' => 'Y-m-d',
                    'time_format' => 'H:i',
                ],
            ]
        );
    }
}
