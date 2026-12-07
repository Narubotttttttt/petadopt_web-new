<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdopterCompatibilityProfile extends Model
{
    use HasFactory;

    protected $table = 'adopter_compatibility_profiles';

    protected $fillable = [
        'user_id',
        'preferred_species',
        'living_environment',
        'apartment_floor',
        'has_yard',
        'yard_type',
        'activity_level',
        'pet_experience',
        'has_children',
        'has_other_pets',
        'hours_alone',
        'special_care_capacity',
        'revision_count',
        'next_retake_available_at',
        'locked_recommended_pet_ids',
    ];

    protected $casts = [
        'has_yard' => 'boolean',
        'has_children' => 'boolean',
        'has_other_pets' => 'boolean',
        'special_care_capacity' => 'boolean',
        'revision_count' => 'integer',
        'next_retake_available_at' => 'datetime',
        'locked_recommended_pet_ids' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

