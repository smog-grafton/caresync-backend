<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Role;
use App\Models\Business;
use App\Models\StaffProfile;
use App\Models\StaffSkill;
use App\Models\StaffCertification;
use App\Models\StaffAvailability;
use Illuminate\Support\Facades\Hash;

class StaffSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get or create roles
        $caregiverRole = Role::where('slug', 'caregiver')->first();
        $nurseRole = Role::where('slug', 'nurse')->first();
        $supervisorRole = Role::where('slug', 'supervisor')->first();
        $doctorRole = Role::where('slug', 'doctor')->first();

        // Get first business
        $business = Business::first();

        // Create test staff member (smogcoders@gmail.com)
        $staff = User::updateOrCreate(
            ['email' => 'smogcoders@gmail.com'],
            [
                'name' => 'Smog Coders',
                'password' => Hash::make('9898@Akiibu21@9898'),
            ]
        );

        // Assign caregiver role
        if ($caregiverRole && !$staff->hasRole('caregiver')) {
            $staff->roles()->attach($caregiverRole->id);
        }

        // Assign to business
        if ($business && !$staff->businesses()->where('business_id', $business->id)->exists()) {
            $staff->businesses()->attach($business->id, [
                'is_active' => true,
                'joined_at' => now(),
            ]);
        }

        // Create staff profile
        StaffProfile::updateOrCreate(
            ['user_id' => $staff->id],
            [
                'phone' => '+1234567890',
                'address' => '123 Test Street',
                'city' => 'Test City',
                'state' => 'Test State',
                'zip_code' => '12345',
                'country' => 'US',
                'date_of_birth' => '1990-01-01',
                'gender' => 'male',
                'employee_id' => 'EMP001',
                'hire_date' => now()->subMonths(6),
                'employment_status' => 'active',
                'bio' => 'Experienced caregiver with a passion for senior care.',
                'emergency_contacts' => [
                    [
                        'name' => 'Emergency Contact',
                        'relationship' => 'Spouse',
                        'phone' => '+1234567891',
                        'email' => 'emergency@example.com',
                        'is_primary' => true,
                    ],
                ],
            ]
        );

        // Add skills
        $skills = [
            ['skill_name' => 'Personal Care', 'proficiency_level' => 'advanced', 'years_experience' => 5],
            ['skill_name' => 'Medication Administration', 'proficiency_level' => 'intermediate', 'years_experience' => 3],
            ['skill_name' => 'Dementia Care', 'proficiency_level' => 'advanced', 'years_experience' => 4],
        ];

        foreach ($skills as $skillData) {
            StaffSkill::updateOrCreate(
                [
                    'user_id' => $staff->id,
                    'skill_name' => $skillData['skill_name'],
                ],
                [
                    'proficiency_level' => $skillData['proficiency_level'],
                    'years_experience' => $skillData['years_experience'],
                ]
            );
        }

        // Add certifications
        $certifications = [
            [
                'certification_name' => 'CPR Certification',
                'issuing_organization' => 'American Red Cross',
                'certification_number' => 'CPR-2024-001',
                'issue_date' => now()->subMonths(12),
                'expiry_date' => now()->addMonths(12),
            ],
            [
                'certification_name' => 'First Aid',
                'issuing_organization' => 'American Red Cross',
                'certification_number' => 'FA-2024-001',
                'issue_date' => now()->subMonths(12),
                'expiry_date' => now()->addMonths(12),
            ],
        ];

        foreach ($certifications as $certData) {
            StaffCertification::updateOrCreate(
                [
                    'user_id' => $staff->id,
                    'certification_name' => $certData['certification_name'],
                ],
                $certData
            );
        }

        // Add availability (Monday to Friday, 8 AM to 5 PM)
        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
        foreach ($days as $day) {
            StaffAvailability::updateOrCreate(
                [
                    'user_id' => $staff->id,
                    'day_of_week' => $day,
                ],
                [
                    'start_time' => '08:00:00',
                    'end_time' => '17:00:00',
                    'is_available' => true,
                ]
            );
        }

        $this->command->info('Staff member created: smogcoders@gmail.com');
        $this->command->info('Password: 9898@Akiibu21@9898');
    }
}
