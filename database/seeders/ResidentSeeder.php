<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Resident;
use App\Models\Business;
use App\Models\User;
use Carbon\Carbon;

class ResidentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $business = Business::where('slug', 'theotokos-healthcare')->first();
        
        if (!$business) {
            $this->command->warn('Business not found. Please run BusinessSeeder first.');
            return;
        }

        $residents = [
            [
                'business_id' => $business->id,
                'full_name' => 'Margaret Thompson',
                'date_of_birth' => Carbon::now()->subYears(78)->format('Y-m-d'),
                'gender' => 'female',
                'phone' => '+1 (555) 234-5678',
                'email' => 'margaret.thompson@example.com',
                'address' => '456 Oak Street',
                'city' => 'Springfield',
                'state' => 'IL',
                'zip_code' => '62702',
                'country' => 'US',
                'medical_conditions' => ['Hypertension', 'Type 2 Diabetes', 'Arthritis'],
                'allergies' => 'Penicillin, Latex',
                'dietary_preferences' => 'Low sodium, Diabetic diet',
                'mobility_status' => 'walker',
                'cognitive_status' => 'mild_impairment',
                'emergency_contacts' => [
                    [
                        'name' => 'John Thompson',
                        'relationship' => 'Son',
                        'phone' => '+1 (555) 234-5679',
                        'email' => 'john.thompson@example.com',
                        'is_primary' => true,
                    ],
                ],
                'risk_flags' => [
                    [
                        'type' => 'fall_risk',
                        'severity' => 'high',
                        'notes' => 'History of falls, uses walker',
                        'flagged_at' => Carbon::now()->subMonths(2)->toIso8601String(),
                    ],
                ],
                'is_active' => true,
                'admission_date' => Carbon::now()->subMonths(6)->format('Y-m-d'),
            ],
            [
                'business_id' => $business->id,
                'full_name' => 'Robert Chen',
                'date_of_birth' => Carbon::now()->subYears(82)->format('Y-m-d'),
                'gender' => 'male',
                'phone' => '+1 (555) 345-6789',
                'email' => 'robert.chen@example.com',
                'address' => '789 Maple Avenue',
                'city' => 'Springfield',
                'state' => 'IL',
                'zip_code' => '62703',
                'country' => 'US',
                'medical_conditions' => ['Dementia', 'Parkinson\'s Disease', 'Heart Disease'],
                'allergies' => 'None known',
                'dietary_preferences' => 'Pureed diet, Thickened liquids',
                'mobility_status' => 'wheelchair',
                'cognitive_status' => 'moderate_impairment',
                'emergency_contacts' => [
                    [
                        'name' => 'Lisa Chen',
                        'relationship' => 'Daughter',
                        'phone' => '+1 (555) 345-6790',
                        'email' => 'lisa.chen@example.com',
                        'is_primary' => true,
                    ],
                ],
                'risk_flags' => [
                    [
                        'type' => 'elopement_risk',
                        'severity' => 'medium',
                        'notes' => 'Wanders, requires supervision',
                        'flagged_at' => Carbon::now()->subMonths(1)->toIso8601String(),
                    ],
                ],
                'is_active' => true,
                'admission_date' => Carbon::now()->subMonths(12)->format('Y-m-d'),
            ],
            [
                'business_id' => $business->id,
                'full_name' => 'Dorothy Williams',
                'date_of_birth' => Carbon::now()->subYears(85)->format('Y-m-d'),
                'gender' => 'female',
                'phone' => '+1 (555) 456-7890',
                'email' => 'dorothy.williams@example.com',
                'address' => '321 Elm Street',
                'city' => 'Springfield',
                'state' => 'IL',
                'zip_code' => '62704',
                'country' => 'US',
                'medical_conditions' => ['Osteoporosis', 'Chronic Pain', 'Depression'],
                'allergies' => 'Aspirin',
                'dietary_preferences' => 'Regular diet',
                'mobility_status' => 'assisted',
                'cognitive_status' => 'normal',
                'emergency_contacts' => [
                    [
                        'name' => 'Michael Williams',
                        'relationship' => 'Son',
                        'phone' => '+1 (555) 456-7891',
                        'email' => 'michael.williams@example.com',
                        'is_primary' => true,
                    ],
                ],
                'advance_care_plans' => [
                    [
                        'type' => 'poa',
                        'document_name' => 'Power of Attorney - Michael Williams',
                        'effective_date' => Carbon::now()->subYears(2)->format('Y-m-d'),
                    ],
                ],
                'is_active' => true,
                'admission_date' => Carbon::now()->subMonths(8)->format('Y-m-d'),
            ],
            [
                'business_id' => $business->id,
                'full_name' => 'James Anderson',
                'date_of_birth' => Carbon::now()->subYears(79)->format('Y-m-d'),
                'gender' => 'male',
                'phone' => '+1 (555) 567-8901',
                'email' => 'james.anderson@example.com',
                'address' => '654 Pine Road',
                'city' => 'Springfield',
                'state' => 'IL',
                'zip_code' => '62705',
                'country' => 'US',
                'medical_conditions' => ['COPD', 'Sleep Apnea'],
                'allergies' => 'None known',
                'dietary_preferences' => 'Regular diet',
                'mobility_status' => 'independent',
                'cognitive_status' => 'normal',
                'emergency_contacts' => [
                    [
                        'name' => 'Sarah Anderson',
                        'relationship' => 'Wife',
                        'phone' => '+1 (555) 567-8902',
                        'email' => 'sarah.anderson@example.com',
                        'is_primary' => true,
                    ],
                ],
                'is_active' => true,
                'admission_date' => Carbon::now()->subMonths(3)->format('Y-m-d'),
            ],
            [
                'business_id' => $business->id,
                'full_name' => 'Helen Martinez',
                'date_of_birth' => Carbon::now()->subYears(91)->format('Y-m-d'),
                'gender' => 'female',
                'phone' => '+1 (555) 678-9012',
                'email' => 'helen.martinez@example.com',
                'address' => '987 Cedar Lane',
                'city' => 'Springfield',
                'state' => 'IL',
                'zip_code' => '62706',
                'country' => 'US',
                'medical_conditions' => ['Alzheimer\'s Disease', 'Osteoporosis', 'Vision Impairment'],
                'allergies' => 'None known',
                'dietary_preferences' => 'Soft diet, Finger foods',
                'mobility_status' => 'bedridden',
                'cognitive_status' => 'severe_impairment',
                'emergency_contacts' => [
                    [
                        'name' => 'Carlos Martinez',
                        'relationship' => 'Grandson',
                        'phone' => '+1 (555) 678-9013',
                        'email' => 'carlos.martinez@example.com',
                        'is_primary' => true,
                    ],
                ],
                'advance_care_plans' => [
                    [
                        'type' => 'dnr',
                        'document_name' => 'Do Not Resuscitate Order',
                        'effective_date' => Carbon::now()->subMonths(6)->format('Y-m-d'),
                        'notes' => 'Family decision based on advanced directives',
                    ],
                ],
                'risk_flags' => [
                    [
                        'type' => 'nutrition_risk',
                        'severity' => 'high',
                        'notes' => 'Requires feeding assistance, weight monitoring',
                        'flagged_at' => Carbon::now()->subMonths(3)->toIso8601String(),
                    ],
                ],
                'is_active' => true,
                'admission_date' => Carbon::now()->subMonths(18)->format('Y-m-d'),
            ],
        ];

        foreach ($residents as $residentData) {
            // Calculate age
            if (isset($residentData['date_of_birth'])) {
                $residentData['age'] = Carbon::parse($residentData['date_of_birth'])->age;
            }

            $resident = Resident::updateOrCreate(
                [
                    'business_id' => $residentData['business_id'],
                    'full_name' => $residentData['full_name'],
                ],
                $residentData
            );

            // Assign some caregivers if they exist
            $caregivers = User::whereHas('roles', function($query) {
                $query->whereIn('slug', ['caregiver', 'nurse']);
            })->limit(2)->get();

            if ($caregivers->count() > 0) {
                $syncData = [];
                foreach ($caregivers as $index => $caregiver) {
                    $syncData[$caregiver->id] = [
                        'is_primary' => $index === 0,
                        'assigned_at' => Carbon::now()->subDays(rand(1, 30)),
                        'is_active' => true,
                    ];
                }
                $resident->users()->sync($syncData);
            }
        }

        $this->command->info('Residents seeded successfully!');
    }
}
