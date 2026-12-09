<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerCreditSession extends Model
{
    protected $fillable = [
        'company_id',
        'user_id',
        'customer_id',
        'session_name',
        'overall_score',
        'overall_rating',
    ];

    protected $casts = [
        'overall_score' => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function criterionScores(): HasMany
    {
        return $this->hasMany(CustomerCreditCriterionScore::class, 'session_id');
    }

    // ── Rating helper ─────────────────────────────────────────────────────────
    public static function resolveRating(float $score): string
    {
        return match (true) {
            $score >= 80 => 'Excellent',
            $score >= 65 => 'Good',
            $score >= 50 => 'Acceptable',
            $score >= 35 => 'Marginal',
            default      => 'High Risk',
        };
    }
}