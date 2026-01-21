<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CarePlan;
use App\Models\CarePlanBillingRule;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class CarePlanBillingRuleController extends Controller
{
    /**
     * Get billing rule for a care plan
     */
    public function show(CarePlan $carePlan): JsonResponse
    {
        try {
            $billingRule = $carePlan->billingRule;

            if (!$billingRule) {
                return response()->json([
                    'success' => true,
                    'data' => null,
                    'message' => 'No billing rule configured',
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => $billingRule,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch billing rule: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch billing rule',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store or update billing rule for a care plan
     */
    public function store(Request $request, CarePlan $carePlan): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Only admins can configure billing rules
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to configure billing rules',
                ], 403);
            }

            $validated = $request->validate([
                'billing_model' => 'required|in:monthly_flat,per_visit,per_task,hybrid,custom',
                'base_monthly_fee' => 'nullable|numeric|min:0',
                'base_weekly_fee' => 'nullable|numeric|min:0',
                'visit_rate' => 'nullable|numeric|min:0',
                'task_rate' => 'nullable|numeric|min:0',
                'incident_rate' => 'nullable|numeric|min:0',
                'medication_rate' => 'nullable|numeric|min:0',
                'billing_cycle' => 'required|in:weekly,bi_weekly,monthly,quarterly',
                'auto_generate' => 'boolean',
                'bill_visits' => 'boolean',
                'bill_tasks' => 'boolean',
                'bill_incidents' => 'boolean',
                'bill_medications' => 'boolean',
                'incident_billing_trigger' => 'required|in:none,high_severity,all',
                'custom_rules' => 'nullable|array',
                'is_active' => 'boolean',
            ]);

            $billingRule = CarePlanBillingRule::updateOrCreate(
                ['care_plan_id' => $carePlan->id],
                $validated
            );

            return response()->json([
                'success' => true,
                'message' => 'Billing rule saved successfully',
                'data' => $billingRule,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save billing rule: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save billing rule',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove billing rule
     */
    public function destroy(CarePlan $carePlan): JsonResponse
    {
        try {
            // Only admins can delete
            if (!auth()->user()->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete billing rules',
                ], 403);
            }

            $carePlan->billingRule?->delete();

            return response()->json([
                'success' => true,
                'message' => 'Billing rule deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete billing rule: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete billing rule',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
