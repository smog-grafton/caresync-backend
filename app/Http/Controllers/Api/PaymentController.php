<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    /**
     * Display a listing of payments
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

            $query = Payment::with(['invoice.resident', 'creator'])
                ->whereHas('invoice', function ($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                });

            // Filters
            if ($request->has('invoice_id')) {
                $query->where('invoice_id', $request->invoice_id);
            }

            if ($request->has('method')) {
                $query->where('method', $request->method);
            }

            if ($request->has('date_from')) {
                $query->whereDate('payment_date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->whereDate('payment_date', '<=', $request->date_to);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'payment_date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $payments = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $payments,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch payments: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payments',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a newly created payment
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            // Only admins can create payments
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create payments',
                ], 403);
            }

            $validated = $request->validate([
                'invoice_id' => 'required|exists:invoices,id',
                'payment_date' => 'required|date',
                'amount' => 'required|numeric|min:0.01',
                'method' => 'required|in:cash,bank_transfer,check,card,mobile_money,other',
                'reference_number' => 'nullable|string',
                'notes' => 'nullable|string',
            ]);

            $invoice = Invoice::findOrFail($validated['invoice_id']);

            // Verify payment doesn't exceed remaining amount
            if ($validated['amount'] > $invoice->amount_due) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment amount exceeds invoice balance',
                ], 422);
            }

            $payment = Payment::create([
                'invoice_id' => $validated['invoice_id'],
                'created_by' => $user->id,
                'payment_date' => $validated['payment_date'],
                'amount' => $validated['amount'],
                'method' => $validated['method'],
                'reference_number' => $validated['reference_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            $payment->load(['invoice.resident', 'creator']);

            return response()->json([
                'success' => true,
                'message' => 'Payment recorded successfully',
                'data' => $payment,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create payment: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create payment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified payment
     */
    public function show(Payment $payment): JsonResponse
    {
        try {
            $payment->load(['invoice.resident', 'creator']);

            return response()->json([
                'success' => true,
                'data' => $payment,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch payment: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified payment
     */
    public function update(Request $request, Payment $payment): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Ensure roles are loaded
            if (!$user->relationLoaded('roles')) {
                $user->load('roles');
            }

            // Only admins can update payments
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to update payments',
                ], 403);
            }

            $validated = $request->validate([
                'payment_date' => 'sometimes|date',
                'amount' => 'sometimes|numeric|min:0.01',
                'method' => 'sometimes|in:cash,bank_transfer,check,card,mobile_money,other',
                'reference_number' => 'nullable|string',
                'notes' => 'nullable|string',
            ]);

            $payment->update($validated);
            $payment->load(['invoice.resident', 'creator']);

            return response()->json([
                'success' => true,
                'message' => 'Payment updated successfully',
                'data' => $payment,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update payment: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update payment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified payment
     */
    public function destroy(Payment $payment): JsonResponse
    {
        try {
            // Only admins can delete payments
            if (!auth()->user()->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete payments',
                ], 403);
            }

            $payment->delete();

            return response()->json([
                'success' => true,
                'message' => 'Payment deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete payment: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete payment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
