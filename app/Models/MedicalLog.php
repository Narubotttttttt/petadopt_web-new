<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MedicalLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'pet_id',
        'date',
        'category',
        'vaccine_name',
        'administered_by',
        'is_external',
        'clinic_name',
        'proof_photo_path',
        'verification_status',
        'verified_by',
        'verified_at',
        'next_due_date',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'next_due_date' => 'date',
        'is_external' => 'boolean',
        'verified_at' => 'datetime',
    ];

    protected $appends = [
        'proof_photo_url',
        'administered_role_label',
    ];

    public function getProofPhotoUrlAttribute(): ?string
    {
        if (!$this->proof_photo_path) {
            return null;
        }

        if (str_starts_with($this->proof_photo_path, 'http://') || str_starts_with($this->proof_photo_path, 'https://')) {
            return $this->proof_photo_path;
        }

        return asset('storage/' . ltrim($this->proof_photo_path, '/'));
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function pet()
    {
        return $this->belongsTo(Pet::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getDisplayAdministeredByAttribute(): string
    {
        $raw = trim((string) $this->administered_by);
        $isPlaceholder = in_array(strtolower($raw), ['', 'caws attending veterinarian', 'caws veterinary clinic'], true);

        if (! $this->is_external && $isPlaceholder) {
            return $this->verifier?->name ?: ($this->creator?->name ?: 'Shelter Clinician');
        }

        return $raw !== '' ? $raw : ($this->creator?->name ?: 'Shelter Clinician');
    }

    public function getAdministeredRoleLabelAttribute(): string
    {
        $displayName = $this->display_administered_by;
        $clinician = $this->creator;
        if ((! $clinician || $clinician->name !== $displayName) && ! empty($displayName)) {
            $matched = User::where('name', $displayName)->first();
            if ($matched) {
                $clinician = $matched;
            }
        }

        if ($clinician?->role === 'admin' || stripos((string) $displayName, 'admin') !== false) {
            return 'Admin';
        }

        if ($clinician?->role === 'staff') {
            return 'Authorized Staff';
        }

        if ($this->is_external) {
            return 'Licensed Veterinarian';
        }

        return 'Authorized Staff';
    }
}