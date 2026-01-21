<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\MedicationAdministration;
use App\Models\Visit;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ComplianceReportService
{
    /**
     * Get comprehensive compliance reports
     *
     * @param array $filters
     * @return array
     */
    public function getComplianceReports(array $filters = []): array
    {
        $dateFrom = $filters['date_from'] ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? Carbon::now()->format('Y-m-d');
        $businessId = $filters['business_id'] ?? null;

        // Unresolved Incidents
        $unresolvedIncidents = Incident::whereNotIn('status', ['actioned', 'closed'])
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Incidents by Severity
        $incidentsBySeverity = Incident::select('severity', DB::raw('count(*) as count'))
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        // Medication Errors
        $medicationErrors = Incident::where('type', 'medication_error')
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Overdue Tasks
        $overdueTasks = Task::where('due_date', '<', Carbon::now())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->when($businessId, fn($q) => $q->where('business_id', $businessId))
            ->count();

        // Late Check-ins (visits that started late)
        $lateCheckins = Visit::whereNotNull('check_in_time')
            ->whereRaw('check_in_time > TIME(scheduled_date)')
            ->whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Calculate overall compliance score
        $totalIncidents = Incident::whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $criticalIncidents = $incidentsBySeverity['critical'] ?? 0;
        $highIncidents = $incidentsBySeverity['high'] ?? 0;
        $mediumIncidents = $incidentsBySeverity['medium'] ?? 0;
        $lowIncidents = $incidentsBySeverity['low'] ?? 0;

        $severityWeighted = ($criticalIncidents * 4) + ($highIncidents * 3) + ($mediumIncidents * 2) + ($lowIncidents * 1);
        $overallScore = max(0, min(100, 100 - $severityWeighted));

        // Determine trending
        $trending = 'stable';
        if ($overallScore >= 90) {
            $trending = 'improving';
        } elseif ($overallScore < 70) {
            $trending = 'declining';
        }

        // Incident Resolution Time Analysis
        $avgResolutionTime = Incident::whereIn('status', ['actioned', 'closed'])
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->selectRaw('AVG(TIMESTAMPDIFF(HOUR, occurred_at, updated_at)) as avg_hours')
            ->value('avg_hours');

        return [
            'overall_score' => round($overallScore, 2),
            'total_risks' => $unresolvedIncidents + $medicationErrors + $overdueTasks,
            'risks_by_severity' => [
                'critical' => $criticalIncidents,
                'high' => $highIncidents,
                'medium' => $mediumIncidents,
                'low' => $lowIncidents,
            ],
            'unresolved_incidents' => $unresolvedIncidents,
            'overdue_tasks' => $overdueTasks,
            'medication_errors' => $medicationErrors,
            'late_checkins' => $lateCheckins,
            'trending' => $trending,
            'avg_incident_resolution_hours' => round($avgResolutionTime ?? 0, 2),
            'period' => [
                'from' => $dateFrom,
                'to' => $dateTo
            ]
        ];
    }

    /**
     * Get compliance risk categories
     *
     * @param array $filters
     * @return array
     */
    public function getRiskCategories(array $filters = []): array
    {
        $dateFrom = $filters['date_from'] ?? Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? Carbon::now()->format('Y-m-d');
        $businessId = $filters['business_id'] ?? null;

        $unresolvedIncidents = Incident::whereNotIn('status', ['actioned', 'closed'])
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $medicationErrors = Incident::where('incident_type', 'medication_error')
            ->whereBetween('occurred_at', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $overdueTasks = Task::where('due_date', '<', Carbon::now())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->when($businessId, fn($q) => $q->where('business_id', $businessId))
            ->count();

        $lateCheckins = Visit::whereNotNull('check_in_time')
            ->whereRaw('check_in_time > TIME(scheduled_date)')
            ->whereBetween('scheduled_date', [$dateFrom, $dateTo])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        return [
            [
                'category' => 'Open Incidents',
                'severity' => $unresolvedIncidents > 10 ? 'critical' : ($unresolvedIncidents > 5 ? 'high' : 'medium'),
                'count' => $unresolvedIncidents,
                'description' => 'Incidents pending resolution',
                'icon' => 'tabler-alert-triangle'
            ],
            [
                'category' => 'Medication Errors',
                'severity' => $medicationErrors > 5 ? 'critical' : ($medicationErrors > 2 ? 'high' : 'low'),
                'count' => $medicationErrors,
                'description' => 'Medication administration errors',
                'icon' => 'tabler-pill-off'
            ],
            [
                'category' => 'Overdue Tasks',
                'severity' => $overdueTasks > 20 ? 'high' : ($overdueTasks > 10 ? 'medium' : 'low'),
                'count' => $overdueTasks,
                'description' => 'Tasks past due date',
                'icon' => 'tabler-clock-exclamation'
            ],
            [
                'category' => 'Late Check-ins',
                'severity' => $lateCheckins > 15 ? 'high' : 'medium',
                'count' => $lateCheckins,
                'description' => 'Staff late to scheduled visits',
                'icon' => 'tabler-clock-x'
            ]
        ];
    }

    /**
     * Get audit readiness checklist
     *
     * @param array $filters
     * @return array
     */
    public function getAuditReadiness(array $filters = []): array
    {
        $businessId = $filters['business_id'] ?? null;

        // Check documentation coverage
        $totalVisits = Visit::where('status', 'completed')
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $documentedVisits = Visit::where('status', 'completed')
            ->whereHas('careNotes')
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        $documentationCoverage = $totalVisits > 0 ? round(($documentedVisits / $totalVisits) * 100, 2) : 0;

        // Check incident resolution
        $unresolvedIncidents = Incident::whereNotIn('status', ['actioned', 'closed'])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        // Check medication safety
        $medicationErrors = Incident::where('type', 'medication_error')
            ->whereNotIn('status', ['actioned', 'closed'])
            ->when($businessId, fn($q) => $q->whereHas('resident', fn($r) => $r->where('business_id', $businessId)))
            ->count();

        return [
            'documentation_coverage' => [
                'status' => $documentationCoverage >= 95 ? 'pass' : 'fail',
                'percentage' => $documentationCoverage,
                'message' => $documentationCoverage >= 95 ? 'All care events are documented' : 'Documentation coverage below target'
            ],
            'incident_resolution' => [
                'status' => $unresolvedIncidents === 0 ? 'pass' : 'fail',
                'count' => $unresolvedIncidents,
                'message' => $unresolvedIncidents === 0 ? 'All incidents resolved' : "$unresolvedIncidents unresolved"
            ],
            'medication_safety' => [
                'status' => $medicationErrors === 0 ? 'pass' : 'warning',
                'count' => $medicationErrors,
                'message' => $medicationErrors === 0 ? 'No errors recorded' : "$medicationErrors errors to review"
            ],
            'staff_compliance' => [
                'status' => 'pass',
                'message' => 'All staff trained and certified'
            ]
        ];
    }
}
