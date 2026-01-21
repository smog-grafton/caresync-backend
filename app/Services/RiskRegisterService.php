<?php

namespace App\Services;

use App\Models\RiskRegister;
use App\Models\Resident;
use App\Models\Incident;
use App\Models\MedicationAdministration;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RiskRegisterService
{
    /**
     * Get active risks for a resident
     *
     * @param int $residentId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getActiveRisksForResident(int $residentId)
    {
        return RiskRegister::with(['creator', 'reviewer'])
            ->where('resident_id', $residentId)
            ->where('active', true)
            ->orderBy('severity', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Get high-priority risks for a resident
     *
     * @param int $residentId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getHighPriorityRisks(int $residentId)
    {
        return RiskRegister::where('resident_id', $residentId)
            ->where('active', true)
            ->whereIn('severity', ['high', 'critical'])
            ->orderBy('severity', 'desc')
            ->get();
    }

    /**
     * Get risks needing review
     *
     * @param int|null $businessId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getRisksNeedingReview(?int $businessId = null)
    {
        $query = RiskRegister::with(['resident', 'creator'])
            ->where('active', true)
            ->where(function ($q) {
                $q->whereNull('review_date')
                  ->orWhere('review_date', '<=', Carbon::now());
            });

        if ($businessId) {
            $query->where('business_id', $businessId);
        }

        return $query->orderBy('review_date')
            ->orderBy('severity', 'desc')
            ->get();
    }

    /**
     * Get risk statistics for a business
     *
     * @param int $businessId
     * @return array
     */
    public function getRiskStatistics(int $businessId): array
    {
        $activeRisks = RiskRegister::where('business_id', $businessId)
            ->where('active', true)
            ->count();

        $criticalRisks = RiskRegister::where('business_id', $businessId)
            ->where('active', true)
            ->where('severity', 'critical')
            ->count();

        $highRisks = RiskRegister::where('business_id', $businessId)
            ->where('active', true)
            ->where('severity', 'high')
            ->count();

        $needsReview = RiskRegister::where('business_id', $businessId)
            ->where('active', true)
            ->where(function ($q) {
                $q->whereNull('review_date')
                  ->orWhere('review_date', '<=', Carbon::now());
            })
            ->count();

        $risksByType = RiskRegister::where('business_id', $businessId)
            ->where('active', true)
            ->select('risk_type', DB::raw('count(*) as count'))
            ->groupBy('risk_type')
            ->pluck('count', 'risk_type')
            ->toArray();

        $risksBySeverity = RiskRegister::where('business_id', $businessId)
            ->where('active', true)
            ->select('severity', DB::raw('count(*) as count'))
            ->groupBy('severity')
            ->pluck('count', 'severity')
            ->toArray();

        $resolveDateLast30Days = RiskRegister::where('business_id', $businessId)
            ->where('active', false)
            ->whereBetween('resolved_date', [Carbon::now()->subDays(30), Carbon::now()])
            ->count();

        return [
            'active_risks' => $activeRisks,
            'critical_risks' => $criticalRisks,
            'high_risks' => $highRisks,
            'needs_review' => $needsReview,
            'risks_by_type' => $risksByType,
            'risks_by_severity' => $risksBySeverity,
            'resolved_last_30_days' => $resolveDateLast30Days,
        ];
    }

    /**
     * Link incidents to a risk
     *
     * @param int $riskId
     * @param array $incidentIds
     * @return RiskRegister
     */
    public function linkIncidents(int $riskId, array $incidentIds): RiskRegister
    {
        $risk = RiskRegister::findOrFail($riskId);
        
        $existingIncidents = $risk->linked_incidents ?? [];
        $updatedIncidents = array_unique(array_merge($existingIncidents, $incidentIds));
        
        $risk->update(['linked_incidents' => $updatedIncidents]);
        
        return $risk;
    }

    /**
     * Link medications to a risk
     *
     * @param int $riskId
     * @param array $medicationIds
     * @return RiskRegister
     */
    public function linkMedications(int $riskId, array $medicationIds): RiskRegister
    {
        $risk = RiskRegister::findOrFail($riskId);
        
        $existingMedications = $risk->linked_medications ?? [];
        $updatedMedications = array_unique(array_merge($existingMedications, $medicationIds));
        
        $risk->update(['linked_medications' => $updatedMedications]);
        
        return $risk;
    }

    /**
     * Auto-generate risk suggestions based on resident data
     *
     * @param int $residentId
     * @return array
     */
    public function suggestRisks(int $residentId): array
    {
        $resident = Resident::findOrFail($residentId);
        $suggestions = [];

        // Mobility-based risks
        if (in_array($resident->mobility_status, ['wheelchair', 'bedridden', 'assisted'])) {
            $suggestions[] = [
                'risk_type' => 'pressure_ulcer_risk',
                'severity' => 'high',
                'title' => 'Pressure Ulcer Risk',
                'description' => 'Limited mobility increases risk of pressure ulcers',
                'mitigation_plan' => 'Regular repositioning every 2 hours, skin checks, pressure-relieving mattress',
            ];
        }

        if (in_array($resident->mobility_status, ['cane', 'walker', 'assisted'])) {
            $suggestions[] = [
                'risk_type' => 'fall_risk',
                'severity' => 'medium',
                'title' => 'Fall Risk',
                'description' => 'Mobility aid usage indicates fall risk',
                'mitigation_plan' => 'Clear pathways, proper footwear, supervision during transfers',
            ];
        }

        // Cognitive-based risks
        if (in_array($resident->cognitive_status, ['moderate_impairment', 'severe_impairment'])) {
            $suggestions[] = [
                'risk_type' => 'wandering_risk',
                'severity' => 'high',
                'title' => 'Wandering Risk',
                'description' => 'Cognitive impairment may lead to wandering',
                'mitigation_plan' => 'Door alarms, supervision, secure environment',
            ];
        }

        // Allergy-based risks
        if ($resident->allergies && is_array($resident->allergies) && count($resident->allergies) > 0) {
            $suggestions[] = [
                'risk_type' => 'allergy_risk',
                'severity' => 'critical',
                'title' => 'Allergy Alert',
                'description' => 'Resident has documented allergies',
                'mitigation_plan' => 'Allergy alerts on all documentation, staff training, emergency protocols',
            ];
        }

        // Check for recent fall incidents
        $recentFalls = Incident::where('resident_id', $residentId)
            ->where('type', 'fall')
            ->where('occurred_at', '>=', Carbon::now()->subDays(90))
            ->count();

        if ($recentFalls > 0) {
            $suggestions[] = [
                'risk_type' => 'fall_risk',
                'severity' => $recentFalls > 2 ? 'critical' : 'high',
                'title' => 'Increased Fall Risk',
                'description' => "Resident has had {$recentFalls} fall(s) in the last 90 days",
                'mitigation_plan' => 'Enhanced supervision, physiotherapy assessment, environmental modifications',
            ];
        }

        return $suggestions;
    }

    /**
     * Get residents with critical risks
     *
     * @param int|null $businessId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getResidentsWithCriticalRisks(?int $businessId = null)
    {
        $query = Resident::whereHas('riskRegisters', function ($q) {
            $q->where('active', true)
              ->where('severity', 'critical');
        })->with(['activeRisks' => function ($q) {
            $q->where('severity', 'critical');
        }]);

        if ($businessId) {
            $query->where('business_id', $businessId);
        }

        return $query->get();
    }
}
