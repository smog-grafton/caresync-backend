<?php

namespace App\Services;

use App\Models\Visit;
use App\Models\CareNote;
use App\Models\MedicationAdministration;
use App\Models\Incident;
use App\Models\Resident;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CareReportService
{
    /**
     * Get comprehensive care reports for a given period
     *
     * @param array $filters
     * @return array
     */
    public function getCareReports(array $filters = []): array
    {
        $dateFrom = $filters['date_from'] ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? Carbon::now()->format('Y-m-d');
        $residentId = $filters['resident_id'] ?? null;
        $businessId = $filters['business_id'] ?? null;

        // Base query constraints
        $baseQuery = function ($query) use ($dateFrom, $dateTo, $residentId, $businessId) {
            $query->whereBetween('created_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59']);
            
            if ($residentId) {
                $query->where('resident_id', $residentId);
            }
            
            if ($businessId) {
                $query->whereHas('resident', function ($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });
            }
        };

        // Visits Statistics
        $totalVisitsCompleted = Visit::where('status', 'completed')
            ->whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->when($residentId, fn($q) => $q->where('resident_id', $residentId))
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $totalVisitsScheduled = Visit::whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->when($residentId, fn($q) => $q->where('resident_id', $residentId))
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $completionRate = $totalVisitsScheduled > 0 
            ? round(($totalVisitsCompleted / $totalVisitsScheduled) * 100, 2)
            : 0;

        // Care Notes Statistics
        $totalCareNotes = CareNote::where($baseQuery)->count();

        // Medication Statistics
        $totalMedicationsGiven = MedicationAdministration::where('status', 'administered')
            ->whereBetween('administered_at', [$dateFrom, $dateTo])
            ->when($residentId, fn($q) => $q->whereHas('schedule', fn($s) => $s->where('resident_id', $residentId)))
            ->when($businessId, fn($q) => $q->whereHas('schedule.resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $totalMedicationsMissed = MedicationAdministration::whereIn('status', ['missed', 'refused'])
            ->whereBetween('administered_at', [$dateFrom, $dateTo])
            ->when($residentId, fn($q) => $q->whereHas('schedule', fn($s) => $s->where('resident_id', $residentId)))
            ->when($businessId, fn($q) => $q->whereHas('schedule.resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Incidents Statistics
        $totalIncidents = Incident::whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($residentId, fn($q) => $q->where('resident_id', $residentId))
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Top Residents by Activity
        $topResidents = DB::table('care_notes')
            ->join('residents', 'care_notes.resident_id', '=', 'residents.id')
            ->select(
                'residents.id as resident_id',
                DB::raw("CONCAT(residents.first_name, ' ', residents.last_name) as resident_name"),
                DB::raw('COUNT(care_notes.id) as care_notes_count')
            )
            ->whereBetween('care_notes.created_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->where('residents.business_id', $businessId))
            ->groupBy('residents.id', 'residents.first_name', 'residents.last_name')
            ->orderByDesc('care_notes_count')
            ->limit(10)
            ->get()
            ->map(function ($resident) use ($dateFrom, $dateTo) {
                // Calculate medication adherence for each resident
                $totalScheduled = MedicationAdministration::whereHas('schedule', function ($q) use ($resident) {
                    $q->where('resident_id', $resident->resident_id);
                })
                ->whereBetween('scheduled_time', [$dateFrom, $dateTo])
                ->count();

                $totalGiven = MedicationAdministration::where('status', 'administered')
                    ->whereHas('schedule', function ($q) use ($resident) {
                        $q->where('resident_id', $resident->resident_id);
                    })
                    ->whereBetween('administered_at', [$dateFrom, $dateTo])
                    ->count();

                $resident->medication_adherence = $totalScheduled > 0 
                    ? round(($totalGiven / $totalScheduled) * 100, 2)
                    : 0;

                return $resident;
            });

        return [
            'total_visits_completed' => $totalVisitsCompleted,
            'total_visits_scheduled' => $totalVisitsScheduled,
            'completion_rate' => $completionRate,
            'total_care_notes' => $totalCareNotes,
            'total_medications_given' => $totalMedicationsGiven,
            'total_medications_missed' => $totalMedicationsMissed,
            'total_incidents' => $totalIncidents,
            'top_residents' => $topResidents,
            'period' => [
                'from' => $dateFrom,
                'to' => $dateTo
            ]
        ];
    }

    /**
     * Get care documentation summary
     *
     * @param array $filters
     * @return array
     */
    public function getDocumentationSummary(array $filters = []): array
    {
        $dateFrom = $filters['date_from'] ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? Carbon::now()->format('Y-m-d');
        $businessId = $filters['business_id'] ?? null;

        $careNotesByMood = CareNote::select('mood', DB::raw('count(*) as count'))
            ->whereBetween('created_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->groupBy('mood')
            ->pluck('count', 'mood')
            ->toArray();

        $incidentsByType = Incident::select('type', DB::raw('count(*) as count'))
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->groupBy('type')
            ->pluck('count', 'type')
            ->toArray();

        return [
            'care_notes_by_mood' => $careNotesByMood,
            'incidents_by_type' => $incidentsByType,
            'period' => [
                'from' => $dateFrom,
                'to' => $dateTo
            ]
        ];
    }
}
