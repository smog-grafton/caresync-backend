<?php

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;

class FaqSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faqs = [
            // Getting Started
            [
                'question' => 'What is CareSync and how does it work?',
                'answer' => 'CareSync is a comprehensive care management system designed to help healthcare facilities manage residents, staff, care plans, visits, medications, incidents, and billing. The system provides role-based access, ensuring each user sees only what they need based on their role (Facility Admin, Supervisor, Nurse, Caregiver, or Doctor).',
                'category' => 'getting_started',
                'role_visibility' => ['all'],
                'order' => 1,
            ],
            [
                'question' => 'How do I log in to CareSync?',
                'answer' => 'Use your email address and password provided by your facility administrator. If you forgot your password, contact your administrator or use the password reset feature if available.',
                'category' => 'getting_started',
                'role_visibility' => ['all'],
                'order' => 2,
            ],
            [
                'question' => 'What are the different user roles in CareSync?',
                'answer' => 'CareSync has five main roles: Facility Admin (full system access), Supervisor (oversight and management), Nurse (care delivery), Caregiver (direct care), and Doctor (clinical oversight). Each role has specific permissions and access to different features.',
                'category' => 'getting_started',
                'role_visibility' => ['all'],
                'order' => 3,
            ],

            // Care Plans
            [
                'question' => 'What is a Care Plan?',
                'answer' => 'A Care Plan is a comprehensive document that outlines the care needs, goals, and interventions for a resident. It includes tasks, medications, visits, and specific care instructions. Care plans are created by authorized staff and guide daily care activities.',
                'category' => 'care_plans',
                'role_visibility' => ['all'],
                'order' => 1,
            ],
            [
                'question' => 'How do I create a new Care Plan?',
                'answer' => 'Navigate to Care Plans > Create New. Fill in the resident information, care goals, and required interventions. You can assign tasks, link medications, and schedule visits as part of the care plan. Only authorized staff (typically Supervisors and Facility Admins) can create care plans.',
                'category' => 'care_plans',
                'role_visibility' => ['facility_admin', 'supervisor'],
                'order' => 2,
            ],
            [
                'question' => 'How do I update an existing Care Plan?',
                'answer' => 'Go to Care Plans > List, find the care plan you want to update, and click Edit. Make your changes and save. Updates to care plans may trigger notifications to assigned staff members.',
                'category' => 'care_plans',
                'role_visibility' => ['facility_admin', 'supervisor'],
                'order' => 3,
            ],
            [
                'question' => 'Can I assign tasks within a Care Plan?',
                'answer' => 'Yes, you can create and assign tasks directly within a care plan. Tasks can be assigned to specific staff members, have due dates, and priorities. Staff will receive notifications when tasks are assigned to them.',
                'category' => 'care_plans',
                'role_visibility' => ['all'],
                'order' => 4,
            ],

            // Visits & Scheduling
            [
                'question' => 'How do I schedule a visit for a resident?',
                'answer' => 'Go to Visits > Create New Visit. Select the resident, choose the date and time, assign staff members, and link any required tasks. The assigned staff will receive a notification about the visit.',
                'category' => 'visits',
                'role_visibility' => ['all'],
                'order' => 1,
            ],
            [
                'question' => 'How are visits billed?',
                'answer' => 'Visits are automatically tracked and can be included in billing. The system records visit duration, services provided, and any billable events. Facility Admins can review and generate invoices based on visit data.',
                'category' => 'visits',
                'role_visibility' => ['facility_admin', 'supervisor'],
                'order' => 2,
            ],
            [
                'question' => 'Can I reschedule or cancel a visit?',
                'answer' => 'Yes, authorized staff can edit or cancel visits. Go to Visits > List, find the visit, and use the Edit or Cancel option. Staff members will be notified of any changes.',
                'category' => 'visits',
                'role_visibility' => ['all'],
                'order' => 3,
            ],

            // Medications & eMAR
            [
                'question' => 'What is eMAR and how does it work?',
                'answer' => 'eMAR (Electronic Medication Administration Record) is a digital system for tracking medication administration. It records when medications are given, who administered them, and any notes or evidence. This ensures accurate medication management and compliance.',
                'category' => 'medications',
                'role_visibility' => ['all'],
                'order' => 1,
            ],
            [
                'question' => 'How do I record medication administration?',
                'answer' => 'Go to Medications > eMAR Dashboard. Find the medication schedule for the resident, click on the scheduled time, and mark it as administered. You can add notes and upload evidence (photos) if required.',
                'category' => 'medications',
                'role_visibility' => ['nurse', 'caregiver', 'supervisor'],
                'order' => 2,
            ],
            [
                'question' => 'What happens if I miss a medication administration?',
                'answer' => 'Missed medications are flagged in the system. You should document the reason for the missed dose and notify the supervisor or doctor if required. The system tracks missed doses for compliance reporting.',
                'category' => 'medications',
                'role_visibility' => ['nurse', 'caregiver'],
                'order' => 3,
            ],

            // Incidents & Compliance
            [
                'question' => 'How do I report an incident?',
                'answer' => 'Go to Incidents > Report New Incident. Fill in the incident details including type, severity, description, and any evidence. The system will automatically notify supervisors and facility administrators. Assigned staff for the resident will also be notified.',
                'category' => 'incidents',
                'role_visibility' => ['all'],
                'order' => 1,
            ],
            [
                'question' => 'What types of incidents should I report?',
                'answer' => 'Report any event that affects resident safety, health, or well-being. This includes falls, medication errors, behavioral incidents, injuries, and any other significant events that require documentation or follow-up.',
                'category' => 'incidents',
                'role_visibility' => ['all'],
                'order' => 2,
            ],
            [
                'question' => 'How do incidents affect care plans?',
                'answer' => 'Incidents may trigger care plan reviews. Supervisors and Facility Admins can review incidents and update care plans accordingly to prevent future occurrences or adjust care strategies.',
                'category' => 'incidents',
                'role_visibility' => ['facility_admin', 'supervisor'],
                'order' => 3,
            ],

            // Billing & Invoices
            [
                'question' => 'How is billing generated in CareSync?',
                'answer' => 'Billing is generated based on care plans, visits, medications, and other billable events. The system tracks services provided and can automatically generate invoices. Facility Admins can review, edit, and send invoices to residents or their families.',
                'category' => 'billing',
                'role_visibility' => ['facility_admin', 'supervisor'],
                'order' => 1,
            ],
            [
                'question' => 'How do I send an invoice?',
                'answer' => 'Go to Invoices > List, find the invoice, and click Send. The system will email the invoice to the configured recipient. You can customize email settings in Settings > Billing.',
                'category' => 'billing',
                'role_visibility' => ['facility_admin'],
                'order' => 2,
            ],
            [
                'question' => 'How do I track payments?',
                'answer' => 'Go to Payments section to view payment history. You can record payments, mark invoices as paid, and track outstanding balances. The system provides payment reports and statistics.',
                'category' => 'billing',
                'role_visibility' => ['facility_admin', 'supervisor'],
                'order' => 3,
            ],

            // Staff & Roles
            [
                'question' => 'How do staff assignments work?',
                'answer' => 'Staff can be assigned to residents through the Residents section. Assigned staff receive notifications about their residents, including new care plans, incidents, and scheduled visits. This ensures staff stay informed about their assigned residents.',
                'category' => 'staff',
                'role_visibility' => ['all'],
                'order' => 1,
            ],
            [
                'question' => 'How do I update my profile information?',
                'answer' => 'Click on your profile icon in the top right, select "My Profile", and update your information. You can change your name, email, phone, address, and upload a profile photo.',
                'category' => 'staff',
                'role_visibility' => ['all'],
                'order' => 2,
            ],
            [
                'question' => 'How do notifications work?',
                'answer' => 'The system sends notifications for important events like new assignments, incidents, overdue tasks, and care plan updates. You can see notifications in the bell icon in the top navigation. Click on a notification to mark it as read or navigate to the related item.',
                'category' => 'staff',
                'role_visibility' => ['all'],
                'order' => 3,
            ],

            // Security & Access
            [
                'question' => 'How do I change my password?',
                'answer' => 'Go to Settings > Security (if you are a Facility Admin) or contact your administrator to reset your password. For security, passwords must be at least 8 characters long.',
                'category' => 'security',
                'role_visibility' => ['all'],
                'order' => 1,
            ],
            [
                'question' => 'What should I do if I see unauthorized access?',
                'answer' => 'Immediately report any suspicious activity to your Facility Administrator. They can review access logs and take appropriate security measures. Never share your login credentials with anyone.',
                'category' => 'security',
                'role_visibility' => ['all'],
                'order' => 2,
            ],
        ];

        foreach ($faqs as $faq) {
            Faq::create($faq);
        }
    }
}
