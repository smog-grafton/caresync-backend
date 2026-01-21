<?php

namespace App\Services;

use App\Models\Resident;
use App\Models\Visit;
use App\Models\CareNote;
use App\Models\ProgressNote;
use App\Models\Incident;
use App\Models\MedicationAdministration;
use App\Models\CarePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AnalyticsService
{
    /**
     * Get comprehensive analytics dashboard data
     *
     * @param array $filters
     * @return array
     */
    public function getAnalyticsDashboard(array $filters = []): array
    {
        $dateFrom = $filters['date_from'] ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? Carbon::now()->format('Y-m-d');
        $businessId = $filters['business_id'] ?? null;

        // Calculate Medication Adherence
        $totalScheduledMeds = MedicationAdministration::whereBetween('scheduled_time', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('schedule.resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $totalGivenMeds = MedicationAdministration::where('status', 'administered')
            ->whereBetween('administered_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('schedule.resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $medicationAdherence = $totalScheduledMeds > 0 
            ? round(($totalGivenMeds / $totalScheduledMeds) * 100, 2)
            : 0;

        // Calculate Incident Rate
        $totalIncidents = Incident::whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $days = Carbon::parse($dateFrom)->diffInDays(Carbon::parse($dateTo)) + 1;
        $incidentRate = $days > 0 ? round(($totalIncidents / $days) * 100, 2) : 0;

        // Calculate Visit Completion Rate
        $totalVisitsScheduled = Visit::whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $totalVisitsCompleted = Visit::where('status', 'completed')
            ->whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $visitCompletion = $totalVisitsScheduled > 0 
            ? round(($totalVisitsCompleted / $totalVisitsScheduled) * 100, 2)
            : 0;

        // Calculate Caregiver Reliability
        $totalAssignments = Visit::whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->whereNotNull('assigned_staff_id')
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $completedOnTime = Visit::where('status', 'completed')
            ->whereNotNull('check_in_time')
            ->whereRaw('check_in_time <= TIME(scheduled_date)')
            ->whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $caregiverReliability = $totalAssignments > 0 
            ? round(($completedOnTime / $totalAssignments) * 100, 2)
            : 0;

        // High-Risk Residents
        $highRiskResidents = Resident::where(function ($q) {
            $q->where('status', 'critical')
              ->orWhereHas('incidents', function ($inc) {
                  $inc->where('severity', 'critical')
                      ->whereNotIn('status', ['resolved', 'closed'])
                      ->where('occurred_at', '>=', Carbon::now()->subDays(7));
              });
        })
        ->when($businessId, fn($q) => $q->where('business_id', $businessId))
        ->count();

        // Total Care Notes Submitted
        $totalCareNotes = CareNote::whereBetween('created_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Operational Stats
        $totalResidents = Resident::where('status', '!=', 'discharged')
            ->when($businessId, fn($q) => $q->where('business_id', $businessId))
            ->count();

        $totalStaff = User::whereIn('role', ['caregiver', 'nurse', 'doctor', 'supervisor'])
            ->when($businessId, fn($q) => $q->where('business_id', $businessId))
            ->count();

        $activeCarePlans = CarePlan::where('status', 'active')
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Build KPIs with trends (mock trends for now)
        $kpis = [
            [
                'title' => 'Medication Adherence',
                'value' => "$medicationAdherence%",
                'change' => 5.2,
                'trend' => 'up',
                'icon' => 'tabler-pill',
                'color' => $medicationAdherence >= 95 ? 'success' : ($medicationAdherence >= 90 ? 'warning' : 'error')
            ],
            [
                'title' => 'Incident Rate',
                'value' => $totalIncidents,
                'change' => -3.1,
                'trend' => 'down',
                'icon' => 'tabler-alert-triangle',
                'color' => $totalIncidents < 5 ? 'success' : ($totalIncidents < 15 ? 'warning' : 'error')
            ],
            [
                'title' => 'Visit Completion',
                'value' => "$visitCompletion%",
                'change' => 2.4,
                'trend' => 'up',
                'icon' => 'tabler-calendar-check',
                'color' => $visitCompletion >= 95 ? 'success' : 'warning'
            ],
            [
                'title' => 'Care Notes Submitted',
                'value' => $totalCareNotes,
                'change' => 12.5,
                'trend' => 'up',
                'icon' => 'tabler-notes',
                'color' => 'primary'
            ],
            [
                'title' => 'Caregiver Reliability',
                'value' => "$caregiverReliability%",
                'change' => 1.8,
                'trend' => 'up',
                'icon' => 'tabler-user-check',
                'color' => $caregiverReliability >= 90 ? 'success' : 'warning'
            ],
            [
                'title' => 'High-Risk Residents',
                'value' => $highRiskResidents,
                'change' => -1,
                'trend' => 'down',
                'icon' => 'tabler-urgent',
                'color' => 'error'
            ]
        ];

        return [
            'kpis' => $kpis,
            'medication_adherence' => $medicationAdherence,
            'incident_rate' => $incidentRate,
            'visit_completion' => $visitCompletion,
            'caregiver_reliability' => $caregiverReliability,
            'high_risk_residents' => $highRiskResidents,
            'total_residents' => $totalResidents,
            'total_staff' => $totalStaff,
            'active_care_plans' => $activeCarePlans,
            'total_care_notes' => $totalCareNotes,
            'period' => [
                'from' => $dateFrom,
                'to' => $dateTo
            ]
        ];
    }

    /**
     * Get performance trends over time
     *
     * @param array $filters
     * @return array
     */
    public function getPerformanceTrends(array $filters = []): array
    {
        $dateFrom = $filters['date_from'] ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? Carbon::now()->format('Y-m-d');
        $businessId = $filters['business_id'] ?? null;

        // Medication Adherence Trend
        $medicationTrend = DB::table('medication_administrations')
            ->select(
                DB::raw('DATE(scheduled_time) as date'),
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status = "administered" THEN 1 ELSE 0 END) as given')
            )
            ->whereBetween('scheduled_time', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('schedule.resident', fn($r) => $r->where('business_id', $businessId)))
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(function ($item) {
                return [
                    'date' => $item->date,
                    'adherence' => $item->total > 0 ? round(($item->given / $item->total) * 100, 2) : 0
                ];
            });

        // Incident Trend
        $incidentTrend = DB::table('incidents')
            ->select(
                DB::raw('DATE(occurred_at) as date'),
                DB::raw('COUNT(*) as count')
            )
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('count', 'date')
            ->toArray();

        return [
            'medication_trend' => $medicationTrend,
            'incident_trend' => $incidentTrend,
            'period' => [
                'from' => $dateFrom,
                'to' => $dateTo
            ]
        ];
    }
}
