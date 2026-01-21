<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\CarePlanTemplate;
use App\Models\User;

class CarePlanTemplateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get first facility admin user
        $admin = User::whereHas('roles', function($q) {
            $q->where('slug', 'facility_admin');
        })->first();

        if (!$admin) {
            $this->command->warn('No facility admin found. Skipping template seeding.');
            return;
        }

        $templates = [
            [
                'name' => 'Standard Personal Care Plan',
                'description' => 'Basic personal care template for daily living activities',
                'is_system' => true,
                'is_active' => true,
                'default_goals' => [
                    [
                        'description' => 'Maintain independence in daily living activities',
                        'target_date' => null
                    ],
                    [
                        'description' => 'Ensure personal hygiene and comfort',
                        'target_date' => null
                    ]
                ],
                'default_interventions' => [
                    [
                        'name' => 'Assist with bathing',
                        'description' => 'Daily bathing assistance as needed',
                        'frequency' => 'daily',
                        'time' => '09:00'
                    ],
                    [
                        'name' => 'Medication administration',
                        'description' => 'Administer prescribed medications',
                        'frequency' => 'daily',
                        'time' => '08:00'
                    ],
                    [
                        'name' => 'Meal assistance',
                        'description' => 'Assist with meals and hydration',
                        'frequency' => 'daily',
                        'time' => '12:00'
                    ]
                ],
                'default_frequency' => [
                    'type' => 'daily',
                    'days' => []
                ],
                'default_responsible_roles' => ['caregiver', 'nurse']
            ],
            [
                'name' => 'Dementia Care Plan',
                'description' => 'Specialized care plan for residents with dementia',
                'is_system' => true,
                'is_active' => true,
                'default_goals' => [
                    [
                        'description' => 'Maintain cognitive function and engagement',
                        'target_date' => null
                    ],
                    [
                        'description' => 'Ensure safety and prevent wandering',
                        'target_date' => null
                    ],
                    [
                        'description' => 'Support family communication and involvement',
                        'target_date' => null
                    ]
                ],
                'default_interventions' => [
                    [
                        'name' => 'Cognitive stimulation activities',
                        'description' => 'Daily activities to engage cognitive function',
                        'frequency' => 'daily',
                        'time' => '10:00'
                    ],
                    [
                        'name' => 'Safety checks',
                        'description' => 'Regular safety and location checks',
                        'frequency' => 'twice_daily',
                        'time' => '09:00'
                    ],
                    [
                        'name' => 'Medication review',
                        'description' => 'Review and administer dementia medications',
                        'frequency' => 'daily',
                        'time' => '08:00'
                    ]
                ],
                'default_frequency' => [
                    'type' => 'daily',
                    'days' => []
                ],
                'default_responsible_roles' => ['nurse', 'caregiver', 'supervisor']
            ],
            [
                'name' => 'Mobility Support Plan',
                'description' => 'Care plan for residents requiring mobility assistance',
                'is_system' => true,
                'is_active' => true,
                'default_goals' => [
                    [
                        'description' => 'Maintain mobility and prevent falls',
                        'target_date' => null
                    ],
                    [
                        'description' => 'Support safe movement and transfers',
                        'target_date' => null
                    ]
                ],
                'default_interventions' => [
                    [
                        'name' => 'Assist with transfers',
                        'description' => 'Help with bed to chair transfers',
                        'frequency' => 'daily',
                        'time' => '08:00'
                    ],
                    [
                        'name' => 'Mobility exercises',
                        'description' => 'Daily range of motion exercises',
                        'frequency' => 'daily',
                        'time' => '14:00'
                    ],
                    [
                        'name' => 'Fall risk assessment',
                        'description' => 'Weekly fall risk assessment',
                        'frequency' => 'weekly',
                        'time' => '10:00'
                    ]
                ],
                'default_frequency' => [
                    'type' => 'weekly',
                    'days' => ['monday', 'wednesday', 'friday']
                ],
                'default_responsible_roles' => ['caregiver', 'nurse']
            ]
        ];

        foreach ($templates as $templateData) {
            CarePlanTemplate::firstOrCreate(
                ['name' => $templateData['name'], 'is_system' => true],
                array_merge($templateData, [
                    'created_by' => $admin->id,
                    'business_id' => $admin->businesses()->first()?->id
                ])
            );
        }

        $this->command->info('Care plan templates seeded successfully.');
    }
}
