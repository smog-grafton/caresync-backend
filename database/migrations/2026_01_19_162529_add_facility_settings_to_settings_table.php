<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\Setting;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Facility Information Settings
        Setting::set('facility_name', 'CareSync', 'facility', 'Facility/Company name');
        Setting::set('facility_address', '', 'facility', 'Facility address');
        Setting::set('facility_city', '', 'facility', 'Facility city');
        Setting::set('facility_state', '', 'facility', 'Facility state/province');
        Setting::set('facility_zip', '', 'facility', 'Facility ZIP/postal code');
        Setting::set('facility_country', 'USA', 'facility', 'Facility country');
        Setting::set('facility_phone', '', 'facility', 'Facility phone number');
        Setting::set('facility_email', '', 'facility', 'Facility email address');
        Setting::set('facility_website', '', 'facility', 'Facility website URL');
        
        // Branding Settings
        Setting::set('facility_logo', '', 'facility', 'Facility logo file path');
        Setting::set('facility_favicon', '', 'facility', 'Facility favicon file path');
        
        // Invoice Settings
        Setting::set('invoice_prefix', 'INV', 'invoice', 'Invoice number prefix');
        Setting::set('invoice_terms', '', 'invoice', 'Default invoice terms and conditions');
        Setting::set('invoice_notes', '', 'invoice', 'Default invoice notes');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $keys = [
            'facility_name', 'facility_address', 'facility_city', 'facility_state', 
            'facility_zip', 'facility_country', 'facility_phone', 'facility_email',
            'facility_website', 'facility_logo', 'facility_favicon',
            'invoice_prefix', 'invoice_terms', 'invoice_notes'
        ];
        
        Setting::whereIn('key', $keys)->delete();
    }
};
