<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Business;
use App\Models\Role;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ensure business exists (theotokos-healthcare)
        $business = Business::firstOrCreate(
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

        // Ensure facility_admin role exists
        $adminRole = Role::firstOrCreate(
            ['slug' => 'facility_admin'],
            [
                'name' => 'Facility Admin',
                'slug' => 'facility_admin',
                'description' => 'Business administrator with full system access',
                'is_system' => true,
            ]
        );

        // Create or update the user
        $user = User::updateOrCreate(
            ['email' => 'smografton@gmail.com'],
            [
                'name' => 'smog coders',
                'email' => 'smografton@gmail.com',
                'password' => Hash::make('9898@Morgan21@9898'),
                'email_verified_at' => now(),
            ]
        );

        // Attach user to business if not already attached
        if (!$user->businesses()->where('business_id', $business->id)->exists()) {
            $user->businesses()->attach($business->id, [
                'is_active' => true,
                'joined_at' => now(),
            ]);
        }

        // Attach facility_admin role to user if not already attached
        if (!$user->roles()->where('role_id', $adminRole->id)->exists()) {
            $user->roles()->attach($adminRole->id);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Optionally remove the user (commented out to prevent accidental deletion)
        // $user = User::where('email', 'smografton@gmail.com')->first();
        // if ($user) {
        //     $user->delete();
        // }
    }
};
