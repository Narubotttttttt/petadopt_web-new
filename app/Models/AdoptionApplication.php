<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdoptionApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'pet_id',
        'applicant_name',
        'applicant_email',
        'applicant_phone',
        'id_type',
        'home_ownership',
        'landlord_name',
        'landlord_phone',
        'employment_status',
        'occupation_or_program',
        'employer_or_school',
        'message',
        'valid_id_path',
        'barangay_certificate_path',
        'signature_path',
        'signed_at',
        'staff_signature_path',
        'staff_id',
        'staff_name',
        'staff_signed_at',
        'status',
        'application_source',
        'compatibility_score',
        'scheduled_at',
        'event_location',
        'event_notes',
        'rejection_reason',
        'evaluator_id',
        'evaluator_name',
        'evaluation_recommendation',
        'evaluation_notes',
        'evaluated_at',
        'documents_verified_at',
        'documents_verified_by',
        'id_document_verified',
        'barangay_cert_verified',
        'kapon_status',
        'kapon_scheduled_date',
        'kapon_venue',
        'kapon_instructions',
        'kapon_completed_at',
        'kapon_attending_vet',
        'home_visit_date',
        'home_visit_condition',
        'home_visit_notes',
        'home_visited_by',
        'returned_at',
        'returned_by',
        'return_reason',
    ];

    protected $casts = [
        'scheduled_at'           => 'datetime',
        'signed_at'              => 'datetime',
        'staff_signed_at'        => 'datetime',
        'evaluated_at'           => 'datetime',
        'documents_verified_at'  => 'datetime',
        'kapon_scheduled_date'   => 'datetime',
        'kapon_completed_at'     => 'datetime',
        'home_visit_date'        => 'date',
        'returned_at'            => 'datetime',
        'id_document_verified'   => 'boolean',
        'barangay_cert_verified' => 'boolean',
        'compatibility_score'    => 'float',
    ];

    protected $appends = [
        'signature_url',
        'staff_signature_url',
        'valid_id_url',
        'barangay_certificate_url',
        'is_finalized',
        'contract_unlocked',
        'is_archived_due_to_adoption',
        'display_status',
        'competing_active_count',
        'is_waitlisted_backup',
        'queue_position',
        'is_lead_candidate',
        'adopter_address',
    ];

    public function getIsArchivedDueToAdoptionAttribute(): bool
    {
        if ($this->status !== 'rejected') {
            return false;
        }

        if (empty($this->rejection_reason)) {
            return (bool)($this->pet && $this->pet->status === 'adopted' && !$this->is_finalized);
        }

        $reason = strtolower($this->rejection_reason);

        return str_contains($reason, 'adopted by another') 
            || str_contains($reason, 'already adopted')
            || str_contains($reason, 'adopted to another')
            || str_contains($reason, 'found another home')
            || str_contains($reason, 'pet is no longer available');
    }

    public function getDisplayStatusAttribute(): string
    {
        if ($this->status === 'rejected') {
            return $this->is_archived_due_to_adoption ? 'Archived' : 'Rejected';
        }

        if ($this->status === 'returned') {
            return 'Returned';
        }

        if ($this->status === 'approved') {
            return $this->is_finalized ? 'Finalized' : 'Scheduled';
        }

        if ($this->is_waitlisted_backup) {
            return 'Waitlisted';
        }

        if ($this->status === 'under_review') {
            return 'Under Review';
        }

        return 'Pending';
    }

    public function getCompetingActiveCountAttribute(): int
    {
        if (!$this->pet) {
            return 1;
        }
        if ($this->pet->relationLoaded('adoptionApplications')) {
            return $this->pet->adoptionApplications
                ->whereIn('status', ['pending', 'under_review', 'approved'])
                ->count();
        }
        return AdoptionApplication::where('pet_id', $this->pet_id)
            ->whereIn('status', ['pending', 'under_review', 'approved'])
            ->count();
    }

    public function getScheduledCompetingApplicationAttribute(): ?AdoptionApplication
    {
        if (!$this->pet) {
            return null;
        }
        if ($this->pet->relationLoaded('adoptionApplications')) {
            return $this->pet->adoptionApplications
                ->where('id', '!=', $this->id)
                ->where('status', 'approved')
                ->whereNull('documents_verified_at')
                ->first();
        }
        return AdoptionApplication::where('pet_id', $this->pet_id)
            ->where('id', '!=', $this->id)
            ->where('status', 'approved')
            ->whereNull('documents_verified_at')
            ->first();
    }

    public function getIsWaitlistedBackupAttribute(): bool
    {
        return in_array($this->status, ['pending', 'under_review']) && $this->scheduled_competing_application !== null;
    }

    public function getQueuePositionAttribute(): int
    {
        if (!$this->pet) {
            return 1;
        }
        $activeApps = $this->pet->relationLoaded('adoptionApplications')
            ? $this->pet->adoptionApplications->whereIn('status', ['pending', 'under_review', 'approved'])
            : AdoptionApplication::where('pet_id', $this->pet_id)->whereIn('status', ['pending', 'under_review', 'approved'])->get();

        $sorted = $activeApps->sort(function ($a, $b) {
            $scoreA = $a->compatibility_score ?? 0;
            $scoreB = $b->compatibility_score ?? 0;
            if ($scoreA != $scoreB) {
                return $scoreB <=> $scoreA;
            }

            $timeA = $a->created_at ? $a->created_at->timestamp : 0;
            $timeB = $b->created_at ? $b->created_at->timestamp : 0;
            if ($timeA != $timeB) {
                return $timeA <=> $timeB;
            }

            return $a->id <=> $b->id;
        })->values();

        $index = $sorted->search(fn ($app) => $app->id === $this->id);
        return $index !== false ? $index + 1 : 1;
    }

    public function getIsLeadCandidateAttribute(): bool
    {
        return $this->queue_position === 1;
    }

    public function getIsFinalizedAttribute(): bool
    {
        return in_array($this->status, ['approved', 'adopted'], true)
            && !empty($this->staff_signature_path)
            && !empty($this->documents_verified_at);
    }

    public function getFormattedCompatibilityScoreAttribute(): ?string
    {
        return static::formatCompatibilityScore($this->compatibility_score);
    }

    public static function formatCompatibilityScore(mixed $score): ?string
    {
        if ($score === null || $score === '') {
            return null;
        }

        $val = (float) $score;
        if (floor($val) == $val) {
            return (string) (int) $val;
        }

        return rtrim(rtrim(number_format($val, 2), '0'), '.');
    }

    public function getContractUnlockedAttribute(): bool
    {
        return $this->is_finalized;
    }

    public function getProposedPetNameAttribute(): ?string
    {
        if (! $this->message || ! preg_match('/Proposed Pet Name:\s*([^\r\n]+)/i', $this->message, $matches)) {
            return null;
        }

        $name = trim($matches[1]);
        if ($name === '' || in_array(strtolower($name), ['adopted pet', 'rescued pet', 'n/a', 'none'], true)) {
            return null;
        }

        return $name;
    }

    public function getResolvedPetNameAttribute(): string
    {
        $officialName = trim((string) ($this->pet?->name ?? ''));
        if ($officialName !== '') {
            return $officialName;
        }

        return $this->proposed_pet_name ?? ('Pet no. ' . $this->pet_id);
    }

    public function getSignatureUrlAttribute(): ?string
    {
        if (!$this->signature_path) {
            return null;
        }
        if (str_starts_with($this->signature_path, 'http')) {
            return $this->signature_path;
        }
        $root = request() ? request()->getSchemeAndHttpHost() : config('app.url', 'http://localhost:8000');
        return $root . '/storage/' . ltrim($this->signature_path, '/');
    }

    public function getStaffSignatureUrlAttribute(): ?string
    {
        if (!$this->staff_signature_path) {
            return null;
        }
        if (str_starts_with($this->staff_signature_path, 'http')) {
            return $this->staff_signature_path;
        }
        $root = request() ? request()->getSchemeAndHttpHost() : config('app.url', 'http://localhost:8000');
        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($this->staff_signature_path)) {
            return $root . '/storage/' . ltrim($this->staff_signature_path, '/');
        }
        return null;
    }

    public function getValidIdUrlAttribute(): ?string
    {
        if (!$this->valid_id_path) {
            return null;
        }
        if (str_starts_with($this->valid_id_path, 'http')) {
            return $this->valid_id_path;
        }
        $root = request() ? request()->getSchemeAndHttpHost() : config('app.url', 'http://localhost:8000');
        return $root . '/storage/' . ltrim($this->valid_id_path, '/');
    }

    public function getBarangayCertificateUrlAttribute(): ?string
    {
        if (!$this->barangay_certificate_path) {
            return null;
        }
        if (str_starts_with($this->barangay_certificate_path, 'http')) {
            return $this->barangay_certificate_path;
        }
        $root = request() ? request()->getSchemeAndHttpHost() : config('app.url', 'http://localhost:8000');
        return $root . '/storage/' . ltrim($this->barangay_certificate_path, '/');
    }

    public function getAdopterAddressAttribute(): ?string
    {
        $profile = $this->user?->adoptersProfile;
        if (!$profile && !empty($this->applicant_email)) {
            $profile = AdoptersProfile::where('email', $this->applicant_email)->first();
        }

        if ($profile && !empty($profile->address)) {
            return $profile->address;
        }

        if (!empty($this->message) && preg_match('/Address:\s*(.+)/i', $this->message, $matches)) {
            return trim($matches[1]);
        }

        if ($profile) {
            $parts = array_filter([$profile->city, $profile->province]);
            if (!empty($parts)) {
                return implode(', ', $parts);
            }
        }

        return null;
    }

    public function pet()
    {
        return $this->belongsTo(Pet::class);
    }

    public function staff()
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function evaluator()
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'applicant_email', 'email');
    }

    public function documentVerifier()
    {
        return $this->belongsTo(User::class, 'documents_verified_by');
    }

    public function homeVisitor()
    {
        return $this->belongsTo(User::class, 'home_visited_by');
    }

    public function returnedByUser()
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /**
     * Calculate the count of active living pets currently in an adopter's care.
     * 
     * Rule: Deceased pets that have been officially reviewed and cleared by
     * shelter staff as accidental or natural passing without neglect are
     * subtracted from the active household limit, freeing up an adoption slot.
     */
    public static function getActiveAdoptedCount(string $email): int
    {
        $details = self::getAdoptionCapacityDetails($email);
        return $details['active_pets_count'];
    }

    /**
     * Get detailed summary of active vs deceased pets for an adopter.
     */
    public static function getAdoptionCapacityDetails(string $email): array
    {
        $normalizedEmail = strtolower(trim($email));

        $applications = self::whereRaw('LOWER(applicant_email) = ?', [$normalizedEmail])
            ->whereIn('status', ['approved', 'adopted'])
            ->with(['pet.healthUpdates' => function ($q) {
                $q->where('health_status', 'deceased')->latest();
            }])
            ->get();

        $activeCount = 0;
        $clearedDeceasedCount = 0;
        $pendingDeceasedCount = 0;
        $neglectDeceasedCount = 0;

        foreach ($applications as $app) {
            $pet = $app->pet;
            if (!$pet) {
                continue;
            }

            if ($pet->status !== 'deceased') {
                $activeCount++;
                continue;
            }

            $deceasedUpdate = $pet->healthUpdates
                ->where('health_status', 'deceased')
                ->first();

            $decision = $deceasedUpdate?->review_decision;

            if (in_array($decision, ['cleared_accidental', 'cleared_natural', 'approved'])) {
                $clearedDeceasedCount++;
            } elseif ($decision === 'neglect_confirmed') {
                $neglectDeceasedCount++;
                $activeCount++;
            } else {
                $pendingDeceasedCount++;
                $activeCount++;
            }
        }

        return [
            'total_adoptions'        => $applications->count(),
            'active_pets_count'      => $activeCount,
            'cleared_deceased_count' => $clearedDeceasedCount,
            'pending_deceased_count' => $pendingDeceasedCount,
            'neglect_deceased_count' => $neglectDeceasedCount,
            'max_pets_allowed'       => 3,
            'remaining_slots'        => max(0, 3 - $activeCount),
            'can_adopt_more'         => $activeCount < 3,
        ];
    }
}
