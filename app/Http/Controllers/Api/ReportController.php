<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CareReportService;
use App\Services\ComplianceReportService;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    protected $careReportService;
    protected $complianceReportService;
    protected $analyticsService;

    public function __construct(
        CareReportService $careReportService,
        ComplianceReportService $complianceReportService,
        AnalyticsService $analyticsService
    ) {
        $this->careReportService = $careReportService;
        $this->complianceReportService = $complianceReportService;
        $this->analyticsService = $analyticsService;
    }

    /**
     * Get care reports
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function careReports(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Build filters
            $filters = [
                'date_from' => $request->input('date_from'),
                'date_to' => $request->input('date_to'),
                'resident_id' => $request->input('resident_id'),
            ];

            // Apply business scoping for non-admin users
            if ($user->role !== 'facility_admin') {
                $filters['business_id'] = $user->business_id;
            }

            // Get care reports
            $data = $this->careReportService->getCareReports($filters);

            return response()->json([
                'success' => true,
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch care reports',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get compliance reports
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function complianceReports(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Build filters
            $filters = [
                'date_from' => $request->input('date_from'),
                'date_to' => $request->input('date_to'),
            ];

            // Apply business scoping for non-admin users
            if ($user->role !== 'facility_admin') {
                $filters['business_id'] = $user->business_id;
            }

            // Get compliance reports
            $data = $this->complianceReportService->getComplianceReports($filters);
            $riskCategories = $this->complianceReportService->getRiskCategories($filters);
            $auditReadiness = $this->complianceReportService->getAuditReadiness($filters);

            return response()->json([
                'success' => true,
                'data' => array_merge($data, [
                    'risk_categories' => $riskCategories,
                    'audit_readiness' => $auditReadiness
                ])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch compliance reports',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get analytics dashboard
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function analytics(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Build filters
            $filters = [
                'date_from' => $request->input('date_from'),
                'date_to' => $request->input('date_to'),
            ];

            // Apply business scoping for non-admin users
            if ($user->role !== 'facility_admin') {
                $filters['business_id'] = $user->business_id;
            }

            // Get analytics data
            $data = $this->analyticsService->getAnalyticsDashboard($filters);
            $trends = $this->analyticsService->getPerformanceTrends($filters);

            return response()->json([
                'success' => true,
                'data' => array_merge($data, [
                    'trends' => $trends
                ])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch analytics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get care documentation summary
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function documentationSummary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Build filters
            $filters = [
                'date_from' => $request->input('date_from'),
                'date_to' => $request->input('date_to'),
            ];

            // Apply business scoping for non-admin users
            if ($user->role !== 'facility_admin') {
                $filters['business_id'] = $user->business_id;
            }

            // Get documentation summary
            $data = $this->careReportService->getDocumentationSummary($filters);

            return response()->json([
                'success' => true,
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch documentation summary',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
