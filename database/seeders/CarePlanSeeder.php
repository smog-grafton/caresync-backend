<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\CarePlan;
use App\Models\Resident;
use App\Models\User;
use App\Models\CarePlanTemplate;
use App\Services\CarePlanTaskService;
use Carbon\Carbon;

class CarePlanSeeder extends Seeder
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
            $this->command->warn('No facility admin found. Skipping care plan seeding.');
            return;
        }

        // Get first two active residents
        $residents = Resident::where('is_active', true)->limit(2)->get();

        if ($residents->count() < 2) {
            $this->command->warn('Need at least 2 active residents. Found: ' . $residents->count());
            return;
        }

        // Get a care plan template (optional, for demonstration)
        $template = CarePlanTemplate::first();

        $carePlans = [
            // Care Plan 1: Personal Care & Daily Living Support
            [
                'resident_id' => $residents[0]->id,
                'template_id' => $template?->id,
                'title' => 'Personal Care & Daily Living Support Plan',
                'goals' => [
                    [
                        'description' => 'Maintain independence in daily living activities to the fullest extent possible',
                        'target_date' => Carbon::now()->addMonths(3)->format('Y-m-d'),
                        'status' => 'pending'
                    ],
                    [
                        'description' => 'Ensure personal hygiene and comfort are maintained daily',
                        'target_date' => Carbon::now()->addMonths(1)->format('Y-m-d'),
                        'status' => 'pending'
                    ],
                    [
                        'description' => 'Support safe mobility and prevent falls',
                        'target_date' => Carbon::now()->addMonths(6)->format('Y-m-d'),
                        'status' => 'pending'
                    ]
                ],
                'interventions' => [
                    [
                        'name' => 'Morning Personal Care',
                        'description' => 'Assist with bathing, oral hygiene, and dressing. Ensure resident is comfortable and clean.',
                        'frequency' => 'daily',
                        'time' => '08:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Medication Administration',
                        'description' => 'Administer prescribed medications as per medication schedule. Document any adverse reactions.',
                        'frequency' => 'daily',
                        'time' => '08:30',
                        'days' => []
                    ],
                    [
                        'name' => 'Breakfast Assistance',
                        'description' => 'Assist with breakfast meal, ensuring adequate nutrition and hydration. Monitor food intake.',
                        'frequency' => 'daily',
                        'time' => '09:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Vital Signs Check',
                        'description' => 'Monitor blood pressure, temperature, pulse, and respiratory rate. Document any abnormalities.',
                        'frequency' => 'daily',
                        'time' => '10:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Lunch Assistance',
                        'description' => 'Assist with lunch meal, ensuring dietary requirements are met. Monitor swallowing if applicable.',
                        'frequency' => 'daily',
                        'time' => '12:30',
                        'days' => []
                    ],
                    [
                        'name' => 'Afternoon Activity',
                        'description' => 'Engage resident in light physical activity or social interaction as appropriate.',
                        'frequency' => 'daily',
                        'time' => '14:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Evening Personal Care',
                        'description' => 'Assist with evening hygiene routine, prepare for bed. Ensure comfort and safety.',
                        'frequency' => 'daily',
                        'time' => '19:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Evening Medication',
                        'description' => 'Administer evening medications as prescribed.',
                        'frequency' => 'daily',
                        'time' => '20:00',
                        'days' => []
                    ]
                ],
                'frequency' => [
                    'type' => 'daily',
                    'days' => []
                ],
                'responsible_roles' => ['caregiver', 'nurse'],
                'review_date' => Carbon::now()->addMonths(1)->format('Y-m-d'),
                'status' => 'active',
                'started_at' => Carbon::now()->format('Y-m-d H:i:s'),
                'created_by' => $admin->id
            ],

            // Care Plan 2: Dementia Care & Cognitive Support
            [
                'resident_id' => $residents[1]->id,
                'template_id' => $template?->id,
                'title' => 'Dementia Care & Cognitive Support Plan',
                'goals' => [
                    [
                        'description' => 'Maintain cognitive function and engagement through structured activities',
                        'target_date' => Carbon::now()->addMonths(3)->format('Y-m-d'),
                        'status' => 'pending'
                    ],
                    [
                        'description' => 'Ensure safety and prevent wandering incidents',
                        'target_date' => Carbon::now()->addMonths(1)->format('Y-m-d'),
                        'status' => 'pending'
                    ],
                    [
                        'description' => 'Support family communication and involvement in care',
                        'target_date' => Carbon::now()->addMonths(2)->format('Y-m-d'),
                        'status' => 'pending'
                    ],
                    [
                        'description' => 'Manage behavioral symptoms effectively',
                        'target_date' => Carbon::now()->addMonths(1)->format('Y-m-d'),
                        'status' => 'pending'
                    ]
                ],
                'interventions' => [
                    [
                        'name' => 'Morning Cognitive Stimulation',
                        'description' => 'Engage in memory games, puzzles, or conversation to stimulate cognitive function.',
                        'frequency' => 'daily',
                        'time' => '09:30',
                        'days' => []
                    ],
                    [
                        'name' => 'Medication Review & Administration',
                        'description' => 'Review and administer dementia-specific medications. Monitor for side effects.',
                        'frequency' => 'daily',
                        'time' => '08:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Safety Check',
                        'description' => 'Conduct regular safety checks to ensure resident location and well-being. Check for wandering risks.',
                        'frequency' => 'twice_daily',
                        'time' => '10:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Structured Meal Support',
                        'description' => 'Provide structured meal assistance with visual cues and verbal prompts. Monitor eating patterns.',
                        'frequency' => 'daily',
                        'time' => '12:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Afternoon Activity Program',
                        'description' => 'Participate in group or individual activities designed for cognitive engagement.',
                        'frequency' => 'daily',
                        'time' => '14:30',
                        'days' => []
                    ],
                    [
                        'name' => 'Behavioral Observation',
                        'description' => 'Monitor and document behavioral patterns, triggers, and responses. Report significant changes.',
                        'frequency' => 'daily',
                        'time' => '16:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Evening Routine & Sundowning Support',
                        'description' => 'Implement calming evening routine to manage sundowning symptoms. Ensure safe environment.',
                        'frequency' => 'daily',
                        'time' => '18:00',
                        'days' => []
                    ],
                    [
                        'name' => 'Night Safety Check',
                        'description' => 'Conduct safety check before bed. Ensure bed rails if needed, night light, and call bell accessible.',
                        'frequency' => 'daily',
                        'time' => '21:00',
                        'days' => []
                    ]
                ],
                'frequency' => [
                    'type' => 'daily',
                    'days' => []
                ],
                'responsible_roles' => ['nurse', 'caregiver', 'supervisor'],
                'review_date' => Carbon::now()->addMonths(1)->format('Y-m-d'),
                'status' => 'active',
                'started_at' => Carbon::now()->format('Y-m-d H:i:s'),
                'created_by' => $admin->id
            ]
        ];

        $taskService = new CarePlanTaskService();
        $createdCount = 0;
        $taskCount = 0;

        foreach ($carePlans as $planData) {
            // Check if care plan already exists for this resident
            $existing = CarePlan::where('resident_id', $planData['resident_id'])
                ->where('title', $planData['title'])
                ->first();

            if ($existing) {
                $this->command->info("Care plan '{$planData['title']}' already exists for resident {$planData['resident_id']}. Skipping...");
                continue;
            }

            // Create care plan
            $carePlan = CarePlan::create([
                'resident_id' => $planData['resident_id'],
                'template_id' => $planData['template_id'],
                'title' => $planData['title'],
                'goals' => json_encode($planData['goals']),
                'interventions' => json_encode($planData['interventions']),
                'frequency' => json_encode($planData['frequency']),
                'responsible_roles' => json_encode($planData['responsible_roles']),
                'review_date' => $planData['review_date'],
                'status' => $planData['status'],
                'started_at' => $planData['started_at'],
                'created_by' => $planData['created_by']
            ]);

            $createdCount++;

            // Generate tasks from care plan
            try {
                $generatedTaskIds = $taskService->generateTasks($carePlan);
                $taskCount += count($generatedTaskIds);
                $this->command->info("Created care plan '{$planData['title']}' for resident {$planData['resident_id']} with " . count($generatedTaskIds) . " tasks.");
            } catch (\Exception $e) {
                $this->command->error("Failed to generate tasks for care plan {$carePlan->id}: " . $e->getMessage());
            }
        }

        $this->command->info("Care plan seeder completed: {$createdCount} care plans created, {$taskCount} tasks generated.");
    }
}
