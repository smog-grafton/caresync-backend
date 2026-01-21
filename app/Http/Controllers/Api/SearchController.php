<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    /**
     * Unified search endpoint for CareSync.
     * Searches across multiple entities based on user role.
     */
    public function search(Request $request)
    {
        try {
            $user = $request->user();
            $query = $request->get('q', '');
            $role = $user->role ?? 'caregiver';
            
            if (empty($query) || strlen(trim($query)) < 2) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                ]);
            }

            $searchTerm = '%' . trim($query) . '%';
            $results = [];

            // Search Residents (role-based)
            if ($this->canSearchResidents($role)) {
                $residents = $this->searchResidents($user, $searchTerm);
                if (!empty($residents)) {
                    $results[] = [
                        'title' => 'Residents',
                        'items' => $residents,
                    ];
                }
            }

            // Search Staff (admin/supervisor only)
            if (in_array($role, ['facility_admin', 'supervisor'])) {
                $staff = $this->searchStaff($searchTerm);
                if (!empty($staff)) {
                    $results[] = [
                        'title' => 'Staff',
                        'items' => $staff,
                    ];
                }
            }

            // Search Care Plans
            if ($this->canSearchCarePlans($role)) {
                $carePlans = $this->searchCarePlans($user, $searchTerm);
                if (!empty($carePlans)) {
                    $results[] = [
                        'title' => 'Care Plans',
                        'items' => $carePlans,
                    ];
                }
            }

            // Search Visits
            $visits = $this->searchVisits($user, $searchTerm);
            if (!empty($visits)) {
                $results[] = [
                    'title' => 'Visits',
                    'items' => $visits,
                ];
            }

            // Search Incidents
            $incidents = $this->searchIncidents($user, $searchTerm);
            if (!empty($incidents)) {
                $results[] = [
                    'title' => 'Incidents',
                    'items' => $incidents,
                ];
            }

            // Search Tasks
            $tasks = $this->searchTasks($user, $searchTerm);
            if (!empty($tasks)) {
                $results[] = [
                    'title' => 'Tasks',
                    'items' => $tasks,
                ];
            }

            // Search Medications (admin/supervisor/nurse)
            if (in_array($role, ['facility_admin', 'supervisor', 'nurse', 'doctor'])) {
                $medications = $this->searchMedications($searchTerm);
                if (!empty($medications)) {
                    $results[] = [
                        'title' => 'Medications',
                        'items' => $medications,
                    ];
                }
            }

            // Search Invoices (admin only)
            if ($role === 'facility_admin') {
                $invoices = $this->searchInvoices($searchTerm);
                if (!empty($invoices)) {
                    $results[] = [
                        'title' => 'Invoices',
                        'items' => $invoices,
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'data' => $results,
            ]);
        } catch (\Exception $e) {
            Log::error('Search failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Search failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function canSearchResidents(string $role): bool
    {
        return in_array($role, ['facility_admin', 'supervisor', 'nurse', 'caregiver', 'doctor']);
    }

    private function canSearchCarePlans(string $role): bool
    {
        return in_array($role, ['facility_admin', 'supervisor', 'nurse', 'doctor']);
    }

    private function searchResidents($user, string $searchTerm): array
    {
        $role = $user->role ?? 'caregiver';
        $limit = 3;

        $query = DB::table('residents')
            ->where(function ($q) use ($searchTerm) {
                $q->where('full_name', 'like', $searchTerm)
                  ->orWhere('nhs_number', 'like', $searchTerm)
                  ->orWhere('internal_id', 'like', $searchTerm)
                  ->orWhere('email', 'like', $searchTerm);
            })
            ->where('deleted_at', null)
            ->where('is_active', true);

        // Staff can only see assigned residents
        if (!in_array($role, ['facility_admin', 'supervisor'])) {
            $assignedResidentIds = DB::table('resident_user')
                ->where('user_id', $user->id)
                ->pluck('resident_id')
                ->toArray();
            
            if (empty($assignedResidentIds)) {
                return [];
            }
            
            $query->whereIn('id', $assignedResidentIds);
        }

        $residents = $query->limit($limit)->get();

        return $residents->map(function ($resident) {
            return [
                'id' => 'resident_' . $resident->id,
                'name' => $resident->full_name ?? 'Resident #' . $resident->id,
                'url' => '/apps/residents/view/' . $resident->id,
                'icon' => 'tabler-user',
            ];
        })->toArray();
    }

    private function searchStaff(string $searchTerm): array
    {
        $limit = 3;

        $staff = DB::table('users')
            ->join('staff_profiles', 'users.id', '=', 'staff_profiles.user_id')
            ->where(function ($q) use ($searchTerm) {
                $q->where('users.name', 'like', $searchTerm)
                  ->orWhere('users.email', 'like', $searchTerm);
            })
            ->where('users.deleted_at', null)
            ->limit($limit)
            ->get(['users.id', 'users.name', 'users.email']);

        return $staff->map(function ($user) {
            return [
                'id' => 'staff_' . $user->id,
                'name' => $user->name,
                'url' => '/apps/staff/view/' . $user->id,
                'icon' => 'tabler-users',
            ];
        })->toArray();
    }

    private function searchCarePlans($user, string $searchTerm): array
    {
        $role = $user->role ?? 'caregiver';
        $limit = 3;

        $query = DB::table('care_plans')
            ->join('residents', 'care_plans.resident_id', '=', 'residents.id')
            ->where(function ($q) use ($searchTerm) {
                $q->where('care_plans.title', 'like', $searchTerm)
                  ->orWhere('care_plans.description', 'like', $searchTerm)
                  ->orWhere('residents.full_name', 'like', $searchTerm);
            })
            ->where('care_plans.deleted_at', null)
            ->where('residents.deleted_at', null)
            ->select('care_plans.id', 'care_plans.title', 'care_plans.resident_id', 'residents.full_name');

        // Staff can only see care plans for assigned residents
        if (!in_array($role, ['facility_admin', 'supervisor'])) {
            $assignedResidentIds = DB::table('resident_user')
                ->where('user_id', $user->id)
                ->pluck('resident_id')
                ->toArray();
            
            if (empty($assignedResidentIds)) {
                return [];
            }
            
            $query->whereIn('care_plans.resident_id', $assignedResidentIds);
        }

        $carePlans = $query->limit($limit)->get();

        return $carePlans->map(function ($plan) {
            $residentName = $plan->full_name ?? '';
            return [
                'id' => 'careplan_' . $plan->id,
                'name' => $plan->title . ($residentName ? ' - ' . $residentName : ''),
                'url' => '/apps/care-plans/view/' . $plan->id,
                'icon' => 'tabler-clipboard-check',
            ];
        })->toArray();
    }

    private function searchVisits($user, string $searchTerm): array
    {
        $role = $user->role ?? 'caregiver';
        $limit = 3;

        $query = DB::table('visits')
            ->join('residents', 'visits.resident_id', '=', 'residents.id')
            ->leftJoin('staff_visit_assignments', 'visits.id', '=', 'staff_visit_assignments.visit_id')
            ->where(function ($q) use ($searchTerm) {
                $q->where('visits.visit_type', 'like', $searchTerm)
                  ->orWhere('visits.notes', 'like', $searchTerm)
                  ->orWhere('residents.full_name', 'like', $searchTerm);
            })
            ->where('visits.deleted_at', null)
            ->where('residents.deleted_at', null)
            ->select('visits.id', 'visits.visit_type', 'visits.scheduled_at', 'visits.resident_id', 'residents.full_name')
            ->distinct();

        // Staff can only see their assigned visits
        if (!in_array($role, ['facility_admin', 'supervisor'])) {
            $query->where('staff_visit_assignments.user_id', $user->id);
        }

        $visits = $query->limit($limit)->get();

        return $visits->map(function ($visit) {
            $residentName = $visit->full_name ?? '';
            $date = $visit->scheduled_at ? date('M d, Y', strtotime($visit->scheduled_at)) : '';
            return [
                'id' => 'visit_' . $visit->id,
                'name' => ($visit->visit_type ?? 'Visit') . ($residentName ? ' - ' . $residentName : '') . ($date ? ' (' . $date . ')' : ''),
                'url' => '/apps/visits/view/' . $visit->id,
                'icon' => 'tabler-calendar-event',
            ];
        })->toArray();
    }

    private function searchIncidents($user, string $searchTerm): array
    {
        $role = $user->role ?? 'caregiver';
        $limit = 3;

        $query = DB::table('incidents')
            ->join('residents', 'incidents.resident_id', '=', 'residents.id')
            ->where(function ($q) use ($searchTerm) {
                $q->where('incidents.type', 'like', $searchTerm)
                  ->orWhere('incidents.description', 'like', $searchTerm)
                  ->orWhere('residents.full_name', 'like', $searchTerm);
            })
            ->where('incidents.deleted_at', null)
            ->where('residents.deleted_at', null)
            ->select('incidents.id', 'incidents.type', 'incidents.incident_date', 'incidents.resident_id', 'residents.full_name');

        // Staff can only see incidents for assigned residents or incidents they reported
        if (!in_array($role, ['facility_admin', 'supervisor'])) {
            $assignedResidentIds = DB::table('resident_user')
                ->where('user_id', $user->id)
                ->pluck('resident_id')
                ->toArray();
            
            $query->where(function ($q) use ($user, $assignedResidentIds) {
                $q->where('incidents.reported_by', $user->id)
                  ->orWhereIn('incidents.resident_id', $assignedResidentIds);
            });
        }

        $incidents = $query->limit($limit)->get();

        return $incidents->map(function ($incident) {
            $residentName = $incident->full_name ?? '';
            return [
                'id' => 'incident_' . $incident->id,
                'name' => ($incident->type ?? 'Incident') . ($residentName ? ' - ' . $residentName : ''),
                'url' => '/apps/incidents/view/' . $incident->id,
                'icon' => 'tabler-alert-triangle',
            ];
        })->toArray();
    }

    private function searchTasks($user, string $searchTerm): array
    {
        $role = $user->role ?? 'caregiver';
        $limit = 3;

        $query = DB::table('tasks')
            ->leftJoin('residents', 'tasks.resident_id', '=', 'residents.id')
            ->where(function ($q) use ($searchTerm) {
                $q->where('tasks.title', 'like', $searchTerm)
                  ->orWhere('tasks.description', 'like', $searchTerm);
            })
            ->where('tasks.deleted_at', null)
            ->select('tasks.id', 'tasks.title', 'tasks.resident_id', 'residents.full_name');

        // Staff can only see their assigned tasks
        if (!in_array($role, ['facility_admin', 'supervisor'])) {
            $query->where('tasks.assigned_to', $user->id);
        }

        $tasks = $query->limit($limit)->get();

        return $tasks->map(function ($task) {
            $residentName = $task->resident_id ? ($task->full_name ?? '') : '';
            return [
                'id' => 'task_' . $task->id,
                'name' => $task->title . ($residentName ? ' - ' . $residentName : ''),
                'url' => '/apps/tasks/view/' . $task->id,
                'icon' => 'tabler-checklist',
            ];
        })->toArray();
    }

    private function searchMedications(string $searchTerm): array
    {
        $limit = 3;

        $medications = DB::table('medications')
            ->where(function ($q) use ($searchTerm) {
                $q->where('name', 'like', $searchTerm)
                  ->orWhere('generic_name', 'like', $searchTerm)
                  ->orWhere('manufacturer', 'like', $searchTerm);
            })
            ->where('deleted_at', null)
            ->limit($limit)
            ->get(['id', 'name', 'generic_name']);

        return $medications->map(function ($medication) {
            return [
                'id' => 'medication_' . $medication->id,
                'name' => $medication->name . ($medication->generic_name ? ' (' . $medication->generic_name . ')' : ''),
                'url' => '/apps/medications/prescriptions/view/' . $medication->id,
                'icon' => 'tabler-pill',
            ];
        })->toArray();
    }

    private function searchInvoices(string $searchTerm): array
    {
        $limit = 3;

        $invoices = DB::table('invoices')
            ->join('residents', 'invoices.resident_id', '=', 'residents.id')
            ->where(function ($q) use ($searchTerm) {
                $q->where('invoices.invoice_number', 'like', $searchTerm)
                  ->orWhere('residents.full_name', 'like', $searchTerm);
            })
            ->where('invoices.deleted_at', null)
            ->where('residents.deleted_at', null)
            ->select('invoices.id', 'invoices.invoice_number', 'invoices.resident_id', 'residents.full_name')
            ->limit($limit)
            ->get();

        return $invoices->map(function ($invoice) {
            $residentName = $invoice->full_name ?? '';
            return [
                'id' => 'invoice_' . $invoice->id,
                'name' => 'Invoice #' . $invoice->invoice_number . ($residentName ? ' - ' . $residentName : ''),
                'url' => '/apps/invoice/preview/' . $invoice->id,
                'icon' => 'tabler-file-dollar',
            ];
        })->toArray();
    }
}
