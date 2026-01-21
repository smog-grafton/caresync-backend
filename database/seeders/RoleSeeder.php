<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            [
                'name' => 'Facility Admin',
                'slug' => 'facility_admin',
                'description' => 'Business administrator with full system access',
                'is_system' => true,
            ],
            [
                'name' => 'Supervisor',
                'slug' => 'supervisor',
                'description' => 'Supervisor with oversight and management capabilities',
                'is_system' => true,
            ],
            [
                'name' => 'Nurse',
                'slug' => 'nurse',
                'description' => 'Registered nurse with care delivery responsibilities',
                'is_system' => true,
            ],
            [
                'name' => 'Caregiver',
                'slug' => 'caregiver',
                'description' => 'Direct care provider for residents',
                'is_system' => true,
            ],
            [
                'name' => 'Doctor',
                'slug' => 'doctor',
                'description' => 'Medical doctor with clinical oversight',
                'is_system' => true,
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['slug' => $role['slug']],
                $role
            );
        }
    }
}
