<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BillableEvent;
use App\Services\BillableEventService;
use App\Services\InvoiceGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class BillableEventController extends Controller
{
    protected BillableEventService $billableEventService;
    protected InvoiceGeneratorService $invoiceGeneratorService;

    public function __construct(
        BillableEventService $billableEventService,
        InvoiceGeneratorService $invoiceGeneratorService
    ) {
        $this->billableEventService = $billableEventService;
        $this->invoiceGeneratorService = $invoiceGeneratorService;
    }

    /**
     * Display a listing of billable events
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $businessId = $user->businesses()->first()?->id;

            if (!$businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not assigned to any business',
                ], 403);
            }

            $query = BillableEvent::with(['resident', 'carePlan', 'source', 'invoice'])
                ->where('business_id', $businessId);

            // Filters
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            if ($request->has('care_plan_id')) {
                $query->where('care_plan_id', $request->care_plan_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('source_type')) {
                $query->where('source_type', $request->source_type);
            }

            if ($request->has('date_from')) {
                $query->whereDate('occurred_at', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->whereDate('occurred_at', '<=', $request->date_to);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'occurred_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $events = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $events,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch billable events: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch billable events',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified billable event
     */
    public function show(BillableEvent $billableEvent): JsonResponse
    {
        try {
            $billableEvent->load(['resident', 'carePlan', 'source', 'invoice', 'approver']);

            return response()->json([
                'success' => true,
                'data' => $billableEvent,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch billable event: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch billable event',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Approve a billable event
     */
    public function approve(Request $request, BillableEvent $billableEvent): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Only admins and supervisors can approve
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to approve billable events',
                ], 403);
            }

            $success = $this->billableEventService->approve($billableEvent, $user->id);

            if ($success) {
                $billableEvent->load(['resident', 'carePlan', 'source']);
                return response()->json([
                    'success' => true,
                    'message' => 'Billable event approved successfully',
                    'data' => $billableEvent,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to approve billable event',
            ], 500);
        } catch (\Exception $e) {
            Log::error('Failed to approve billable event: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve billable event',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Reject a billable event
     */
    public function reject(Request $request, BillableEvent $billableEvent): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Only admins and supervisors can reject
            if (!$user->isFacilityAdmin() && !$user->hasRole('supervisor')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to reject billable events',
                ], 403);
            }

            $validated = $request->validate([
                'reason' => 'required|string|max:1000',
            ]);

            $success = $this->billableEventService->reject($billableEvent, $validated['reason']);

            if ($success) {
                return response()->json([
                    'success' => true,
                    'message' => 'Billable event rejected successfully',
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to reject billable event',
            ], 500);
        } catch (\Exception $e) {
            Log::error('Failed to reject billable event: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject billable event',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate invoice from approved billable events
     */
    public function generateInvoice(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Only admins can generate invoices
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to generate invoices',
                ], 403);
            }

            $validated = $request->validate([
                'resident_id' => 'required|exists:residents,id',
                'period_start' => 'required|date',
                'period_end' => 'required|date|after_or_equal:period_start',
            ]);

            $invoice = $this->invoiceGeneratorService->generateFromBillableEvents(
                $validated['resident_id'],
                \Carbon\Carbon::parse($validated['period_start']),
                \Carbon\Carbon::parse($validated['period_end']),
                $user->id
            );

            if ($invoice) {
                return response()->json([
                    'success' => true,
                    'message' => 'Invoice generated successfully',
                    'data' => $invoice,
                ], 201);
            }

            return response()->json([
                'success' => false,
                'message' => 'No approved billable events found for the specified period',
            ], 404);
        } catch (\Exception $e) {
            Log::error('Failed to generate invoice: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate invoice',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Generate invoices for all residents (bulk)
     */
    public function generateAllInvoices(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Only admins can generate bulk invoices
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to generate bulk invoices',
                ], 403);
            }

            $results = $this->invoiceGeneratorService->generateForAllResidents($user->id);

            return response()->json([
                'success' => true,
                'message' => 'Bulk invoice generation completed',
                'data' => $results,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to generate bulk invoices: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate bulk invoices',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified billable event
     */
    public function destroy(BillableEvent $billableEvent): JsonResponse
    {
        try {
            // Only admins can delete
            if (!auth()->user()->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete billable events',
                ], 403);
            }

            // Cannot delete if already invoiced
            if ($billableEvent->status === 'invoiced') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete billable event that has been invoiced',
                ], 422);
            }

            $billableEvent->delete();

            return response()->json([
                'success' => true,
                'message' => 'Billable event deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete billable event: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete billable event',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
