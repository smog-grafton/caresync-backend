<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Resident;
use App\Models\ResidentBillingPreference;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class ResidentBillingPreferenceController extends Controller
{
    /**
     * Get billing preferences for a resident
     */
    public function show(Resident $resident): JsonResponse
    {
        try {
            $preferences = $resident->billingPreference;

            if (!$preferences) {
                return response()->json([
                    'success' => true,
                    'data' => null,
                    'message' => 'No billing preferences configured',
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => $preferences,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch billing preferences: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch billing preferences',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store or update billing preferences for a resident
     */
    public function store(Request $request, Resident $resident): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Only admins can configure billing preferences
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to configure billing preferences',
                ], 403);
            }

            $validated = $request->validate([
                'billing_cycle' => 'required|in:weekly,bi_weekly,monthly,quarterly',
                'auto_invoice' => 'boolean',
                'invoice_day' => 'nullable|integer|min:1|max:31',
                'invoice_time' => 'nullable|date_format:H:i:s',
                'invoice_email' => 'nullable|email',
                'email_invoices' => 'boolean',
                'email_payment_reminders' => 'boolean',
                'currency_symbol' => 'nullable|string|max:10',
                'decimal_separator' => 'nullable|string|max:1',
                'thousands_separator' => 'nullable|string|max:1',
                'preferred_payment_method' => 'nullable|in:cash,bank_transfer,check,card,mobile_money,other',
                'payment_notes' => 'nullable|string',
                'billing_address' => 'nullable|string',
                'billing_contact_name' => 'nullable|string|max:255',
                'billing_contact_phone' => 'nullable|string|max:255',
                'billing_contact_email' => 'nullable|email',
                'metadata' => 'nullable|array',
            ]);

            $preferences = ResidentBillingPreference::updateOrCreate(
                ['resident_id' => $resident->id],
                $validated
            );

            return response()->json([
                'success' => true,
                'message' => 'Billing preferences saved successfully',
                'data' => $preferences,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save billing preferences: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save billing preferences',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove billing preferences
     */
    public function destroy(Resident $resident): JsonResponse
    {
        try {
            // Only admins can delete
            if (!auth()->user()->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to delete billing preferences',
                ], 403);
            }

            $resident->billingPreference?->delete();

            return response()->json([
                'success' => true,
                'message' => 'Billing preferences deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete billing preferences: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete billing preferences',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
