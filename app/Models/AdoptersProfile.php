<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdoptersProfile extends Model
{
    use HasFactory;

    protected $table = 'adopters_profile';

    protected $fillable = [
        'user_id',
        'adopter_code',
        'full_name',
        'avatar',
        'email',
        'phone',
        'address',
        'city',
        'province',
        'employment_status',
        'occupation_or_program',
        'employer_or_school',
        'status',
        'admin_notes',
        'digital_signature_path',
        'last_check_in_date',
    ];

    protected $appends = [
        'initials',
        'avatar_url',
        'digital_signature_url',
    ];

    protected $casts = [
        'last_check_in_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function adoptionApplications(): HasMany
    {
        return $this->hasMany(AdoptionApplication::class, 'applicant_email', 'email');
    }

    public function getInitialsAttribute(): string
    {
        $name = trim($this->full_name ?? '');
        if (empty($name)) {
            return 'U';
        }

        $parts = array_values(array_filter(array_map(function ($part) {
            $cleaned = preg_replace('/[^\p{L}\p{N}]/u', '', $part);
            return $cleaned ?? '';
        }, preg_split('/\s+/', $name) ?: [])));

        if (count($parts) >= 2) {
            $first = mb_substr($parts[0], 0, 1);
            $last = mb_substr(end($parts), 0, 1);
            return strtoupper($first . $last);
        }

        if (count($parts) === 1) {
            return strtoupper(mb_substr($parts[0], 0, 1));
        }

        return 'U';
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if (empty($this->avatar)) {
            return null;
        }

        if (filter_var($this->avatar, FILTER_VALIDATE_URL)) {
            return $this->avatar;
        }

        $root = request() ? request()->getSchemeAndHttpHost() : config('app.url', 'http://localhost:8000');
        return $root . '/storage/' . ltrim($this->avatar, '/');
    }

    public function getDigitalSignatureUrlAttribute(): ?string
    {
        if (empty($this->digital_signature_path)) {
            return null;
        }

        if (str_starts_with($this->digital_signature_path, 'http')) {
            return $this->digital_signature_path;
        }

        $root = request() ? request()->getSchemeAndHttpHost() : config('app.url', 'http://localhost:8000');
        return $root . '/storage/' . ltrim($this->digital_signature_path, '/');
    }
}