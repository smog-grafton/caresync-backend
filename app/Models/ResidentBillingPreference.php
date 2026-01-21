<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ResidentBillingPreference extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'resident_id',
        'billing_cycle',
        'auto_invoice',
        'invoice_day',
        'invoice_time',
        'invoice_email',
        'email_invoices',
        'email_payment_reminders',
        'currency_symbol',
        'decimal_separator',
        'thousands_separator',
        'preferred_payment_method',
        'payment_notes',
        'billing_address',
        'billing_contact_name',
        'billing_contact_phone',
        'billing_contact_email',
        'metadata',
    ];

    protected $casts = [
        'auto_invoice' => 'boolean',
        'email_invoices' => 'boolean',
        'email_payment_reminders' => 'boolean',
        'invoice_time' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * Relationships
     */
    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    /**
     * Get next invoice date based on billing cycle
     */
    public function getNextInvoiceDate(): ?\Carbon\Carbon
    {
        if (!$this->auto_invoice || !$this->invoice_day) {
            return null;
        }

        $now = now();
        
        return match($this->billing_cycle) {
            'weekly' => $now->next($this->invoice_day),
            'bi_weekly' => $now->addWeeks(2)->startOfWeek()->addDays($this->invoice_day - 1),
            'monthly' => $now->startOfMonth()->addDays($this->invoice_day - 1),
            'quarterly' => $now->startOfQuarter()->addDays($this->invoice_day - 1),
            default => null,
        };
    }
}
