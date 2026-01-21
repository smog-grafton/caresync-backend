<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicationEvidence extends Model
{
    use HasFactory;

    protected $fillable = [
        'medication_administration_id',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'evidence_type',
        'notes',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    /**
     * Get the medication administration this evidence belongs to
     */
    public function medicationAdministration(): BelongsTo
    {
        return $this->belongsTo(MedicationAdministration::class);
    }

    /**
     * Get the user who uploaded this evidence
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
