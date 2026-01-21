<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Resident;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    /**
     * Display a listing of invoices
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            $businessId = $user->businesses()->first()?->id;

            if (!$businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not assigned to any business',
                ], 403);
            }

            $query = Invoice::with(['resident', 'creator', 'visit', 'carePlan', 'payments'])
                ->where('business_id', $businessId);

            // Filters
            if ($request->has('resident_id')) {
                $query->where('resident_id', $request->resident_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('date_from')) {
                $query->whereDate('invoice_date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->whereDate('invoice_date', '<=', $request->date_to);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'invoice_date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $invoices = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $invoices,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch invoices: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch invoices',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created invoice
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            // Only admins can create invoices
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create invoices',
                ], 403);
            }

            $businessId = $user->businesses()->first()?->id;

            if (!$businessId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not assigned to any business',
                ], 403);
            }

            $validated = $request->validate([
                'resident_id' => 'required|exists:residents,id',
                'visit_id' => 'nullable|exists:visits,id',
                'care_plan_id' => 'nullable|exists:care_plans,id',
                'invoice_date' => 'required|date',
                'due_date' => 'nullable|date|after_or_equal:invoice_date',
                'line_items' => 'required|array',
                'line_items.*.description' => 'required|string',
                'line_items.*.quantity' => 'required|numeric|min:1',
                'line_items.*.unit_price' => 'required|numeric|min:0',
                'line_items.*.amount' => 'required|numeric|min:0',
                'tax_amount' => 'nullable|numeric|min:0',
                'discount_amount' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string',
                'terms' => 'nullable|string',
            ]);

            // Calculate totals
            $subtotal = collect($validated['line_items'])->sum('amount');
            $taxAmount = $validated['tax_amount'] ?? 0;
            $discountAmount = $validated['discount_amount'] ?? 0;
            $totalAmount = $subtotal + $taxAmount - $discountAmount;

            $invoice = Invoice::create([
                'business_id' => $businessId,
                'resident_id' => $validated['resident_id'],
                'created_by' => $user->id,
                'visit_id' => $validated['visit_id'] ?? null,
                'care_plan_id' => $validated['care_plan_id'] ?? null,
                'invoice_date' => $validated['invoice_date'],
                'due_date' => $validated['due_date'] ?? null,
                'status' => 'pending',
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'amount_paid' => 0,
                'amount_due' => $totalAmount,
                'line_items' => $validated['line_items'],
                'notes' => $validated['notes'] ?? null,
                'terms' => $validated['terms'] ?? null,
            ]);

            $invoice->load(['resident', 'creator', 'visit', 'carePlan']);

            return response()->json([
                'success' => true,
                'message' => 'Invoice created successfully',
                'data' => $invoice,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create invoice: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create invoice',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified invoice
     */
    public function show(Invoice $invoice): JsonResponse
    {
        try {
            $invoice->load(['resident', 'creator', 'visit', 'carePlan', 'payments.creator']);

            return response()->json([
                'success' => true,
                'data' => $invoice,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch invoice: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch invoice',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified invoice
     */
    public function update(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            // Only admins can update invoices
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to update invoices',
                ], 403);
            }

            $validated = $request->validate([
                'invoice_date' => 'sometimes|date',
                'due_date' => 'nullable|date',
                'status' => 'sometimes|in:draft,pending,paid,partial,overdue,cancelled',
                'line_items' => 'sometimes|array',
                'line_items.*.description' => 'required_with:line_items|string',
                'line_items.*.quantity' => 'required_with:line_items|numeric|min:1',
                'line_items.*.unit_price' => 'required_with:line_items|numeric|min:0',
                'line_items.*.amount' => 'required_with:line_items|numeric|min:0',
                'tax_amount' => 'nullable|numeric|min:0',
                'discount_amount' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string',
                'terms' => 'nullable|string',
            ]);

            // Recalculate totals if line items changed
            if (isset($validated['line_items'])) {
                $subtotal = collect($validated['line_items'])->sum('amount');
                $validated['subtotal'] = $subtotal;
                
                $taxAmount = $validated['tax_amount'] ?? $invoice->tax_amount;
                $discountAmount = $validated['discount_amount'] ?? $invoice->discount_amount;
                $totalAmount = $subtotal + $taxAmount - $discountAmount;
                
                $validated['total_amount'] = $totalAmount;
                $validated['amount_due'] = $totalAmount - $invoice->amount_paid;
            }

            $invoice->update($validated);
            $invoice->load(['resident', 'creator', 'visit', 'carePlan', 'payments']);

            return response()->json([
                'success' => true,
                'message' => 'Invoice updated successfully',
                'data' => $invoice,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update invoice: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update invoice',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified invoice
     */
    public function destroy(Invoice $invoice): JsonResponse
    {
        try {
            // Only admins can delete invoices
            if (!auth()->user()->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete invoices',
                ], 403);
            }

            $invoice->delete();

            return response()->json([
                'success' => true,
                'message' => 'Invoice deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete invoice: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete invoice',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Send invoice via email
     */
    public function send(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            // Only admins can send invoices
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to send invoices',
                ], 403);
            }

            $validated = $request->validate([
                'email' => 'required|email',
                'subject' => 'nullable|string',
                'message' => 'nullable|string',
            ]);

            // TODO: Implement email sending service
            // This will be implemented in the EmailService

            $invoice->sent_at = now();
            $invoice->sent_count += 1;
            $invoice->save();

            return response()->json([
                'success' => true,
                'message' => 'Invoice sent successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send invoice: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to send invoice',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get invoice statistics
     */
    public function statistics(Request $request): JsonResponse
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

            $stats = [
                'total_invoices' => Invoice::where('business_id', $businessId)->count(),
                'total_clients' => Invoice::where('business_id', $businessId)->distinct('resident_id')->count('resident_id'),
                'unique_residents' => Invoice::where('business_id', $businessId)->distinct('resident_id')->count('resident_id'),
                'pending_invoices' => Invoice::where('business_id', $businessId)->where('status', 'pending')->count(),
                'paid_invoices' => Invoice::where('business_id', $businessId)->where('status', 'paid')->count(),
                'overdue_invoices' => Invoice::where('business_id', $businessId)->overdue()->count(),
                'total_revenue' => Invoice::where('business_id', $businessId)->where('status', 'paid')->sum('total_amount') ?? 0,
                'outstanding_amount' => Invoice::where('business_id', $businessId)->whereIn('status', ['pending', 'partial', 'overdue'])->sum('amount_due') ?? 0,
            ];

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch invoice statistics: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
