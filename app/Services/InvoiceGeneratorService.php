<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\BillableEvent;
use App\Models\Resident;
use App\Models\ResidentBillingPreference;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class InvoiceGeneratorService
{
    protected BillableEventService $billableEventService;

    public function __construct(BillableEventService $billableEventService)
    {
        $this->billableEventService = $billableEventService;
    }

    /**
     * Generate invoice from approved billable events
     */
    public function generateFromBillableEvents(
        int $residentId,
        Carbon $periodStart,
        Carbon $periodEnd,
        int $createdBy
    ): ?Invoice {
        try {
            DB::beginTransaction();

            $resident = Resident::findOrFail($residentId);
            $businessId = $resident->business_id;

            // Get approved billable events for the period
            $events = BillableEvent::where('resident_id', $residentId)
                ->where('status', 'approved')
                ->whereNull('invoice_id')
                ->whereBetween('occurred_at', [$periodStart, $periodEnd])
                ->orderBy('occurred_at', 'asc')
                ->get();

            if ($events->isEmpty()) {
                DB::rollBack();
                return null; // No events to invoice
            }

            // Calculate totals
            $subtotal = $events->sum('total_amount');
            $taxAmount = 0; // Can be calculated from settings
            $discountAmount = 0;
            $totalAmount = $subtotal + $taxAmount - $discountAmount;

            // Get billing preferences
            $preferences = $resident->billingPreference;
            $dueDate = $this->calculateDueDate($preferences);

            // Create invoice
            $invoice = Invoice::create([
                'business_id' => $businessId,
                'resident_id' => $residentId,
                'created_by' => $createdBy,
                'care_plan_id' => $events->first()->care_plan_id,
                'invoice_date' => now(),
                'due_date' => $dueDate,
                'status' => 'pending',
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'amount_paid' => 0,
                'amount_due' => $totalAmount,
                'line_items' => $this->buildLineItems($events),
                'source_type' => 'automated',
                'auto_generated' => true,
                'billable_event_ids' => $events->pluck('id')->toArray(),
                'billing_period_start' => $periodStart,
                'billing_period_end' => $periodEnd,
                'notes' => "Auto-generated invoice for period {$periodStart->format('M d, Y')} to {$periodEnd->format('M d, Y')}",
            ]);

            // Link events to invoice
            $events->each(function ($event) use ($invoice) {
                $event->update([
                    'invoice_id' => $invoice->id,
                    'status' => 'invoiced',
                ]);
            });

            DB::commit();
            return $invoice->load(['resident', 'carePlan', 'billableEvents']);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to generate invoice from billable events: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Generate invoices for all residents with pending billable events
     */
    public function generateForAllResidents(int $createdBy): array
    {
        $results = [
            'generated' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        // Get residents with approved billable events
        $residents = Resident::whereHas('billableEvents', function ($query) {
            $query->where('status', 'approved')->whereNull('invoice_id');
        })->get();

        foreach ($residents as $resident) {
            try {
                $preferences = $resident->billingPreference;
                
                if (!$preferences || !$preferences->auto_invoice) {
                    $results['skipped']++;
                    continue;
                }

                // Determine billing period based on preferences
                $period = $this->getBillingPeriod($preferences);
                
                $invoice = $this->generateFromBillableEvents(
                    $resident->id,
                    $period['start'],
                    $period['end'],
                    $createdBy
                );

                if ($invoice) {
                    $results['generated']++;
                } else {
                    $results['skipped']++;
                }
            } catch (\Exception $e) {
                $results['errors'][] = [
                    'resident_id' => $resident->id,
                    'error' => $e->getMessage(),
                ];
                Log::error("Failed to generate invoice for resident {$resident->id}: " . $e->getMessage());
            }
        }

        return $results;
    }

    /**
     * Build line items from billable events
     */
    protected function buildLineItems($events): array
    {
        return $events->map(function ($event) {
            return [
                'description' => $event->description,
                'quantity' => $event->quantity,
                'unit_price' => $event->unit_rate,
                'amount' => $event->total_amount,
                'event_number' => $event->event_number,
                'occurred_at' => $event->occurred_at->format('Y-m-d H:i:s'),
            ];
        })->toArray();
    }

    /**
     * Calculate due date based on preferences
     */
    protected function calculateDueDate(?ResidentBillingPreference $preferences): Carbon
    {
        if ($preferences && $preferences->billing_cycle) {
            $days = match($preferences->billing_cycle) {
                'weekly' => 7,
                'bi_weekly' => 14,
                'monthly' => 30,
                'quarterly' => 90,
                default => 30,
            };
            return now()->addDays($days);
        }

        return now()->addDays(30); // Default 30 days
    }

    /**
     * Get billing period based on preferences
     */
    protected function getBillingPeriod(?ResidentBillingPreference $preferences): array
    {
        if (!$preferences) {
            return [
                'start' => now()->startOfMonth(),
                'end' => now()->endOfMonth(),
            ];
        }

        return match($preferences->billing_cycle) {
            'weekly' => [
                'start' => now()->startOfWeek(),
                'end' => now()->endOfWeek(),
            ],
            'bi_weekly' => [
                'start' => now()->subWeeks(2)->startOfWeek(),
                'end' => now()->endOfWeek(),
            ],
            'monthly' => [
                'start' => now()->startOfMonth(),
                'end' => now()->endOfMonth(),
            ],
            'quarterly' => [
                'start' => now()->startOfQuarter(),
                'end' => now()->endOfQuarter(),
            ],
            default => [
                'start' => now()->startOfMonth(),
                'end' => now()->endOfMonth(),
            ],
        };
    }
}
