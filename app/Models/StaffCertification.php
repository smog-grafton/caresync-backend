<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class StaffCertification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'certification_name',
        'issuing_organization',
        'certification_number',
        'issue_date',
        'expiry_date',
        'is_expired',
        'document_path',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'is_expired' => 'boolean',
        ];
    }

    /**
     * Get the user that owns the certification.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if certification is expired.
     */
    public function checkExpiry(): void
    {
        if ($this->expiry_date && Carbon::now()->greaterThan($this->expiry_date)) {
            $this->is_expired = true;
            $this->save();
        }
    }
}
