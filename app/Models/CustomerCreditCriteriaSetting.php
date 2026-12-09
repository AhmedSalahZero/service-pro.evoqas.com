<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditCriteriaSetting extends Model
{
    protected $fillable = [
        'company_id',
        'criterion_key',
        'criterion_label',
        'criterion_type',
        'options',
        'threshold_operator',
        'threshold_value',
        'unit',
        'weight',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'options'          => 'array',
        'threshold_value'  => 'float',
        'weight'           => 'float',
        'is_active'        => 'boolean',
        'sort_order'       => 'integer',
    ];

    // ── Criterion types ──────────────────────────────────────────────────────

    const TYPE_QUALITATIVE  = 'qualitative';
    const TYPE_QUANTITATIVE = 'quantitative';

    // ── The 20 default criteria with their default options & weights ────────
    // Original 8 (sort_order 1–8) + 12 new appraisal criteria (sort_order 9–20)
    // All active weights sum to exactly 100.00

    const DEFAULTS = [
        // ── Original 8 criteria ──────────────────────────────────────────────
        [
            'criterion_key'   => 'sector_player',
            'criterion_label' => 'Main Player in Sector',
            'criterion_type'  => 'qualitative',
            'weight'          => 7.00,
            'sort_order'      => 1,
            'options'         => [
                ['label' => 'Yes',       'score' => 100],
                ['label' => 'Partially', 'score' => 50],
                ['label' => 'No',        'score' => 0],
            ],
        ],
        [
            'criterion_key'   => 'strategic_value',
            'criterion_label' => 'Strategic Value to Company',
            'criterion_type'  => 'qualitative',
            'weight'          => 7.00,
            'sort_order'      => 2,
            'options'         => [
                ['label' => 'Yes', 'score' => 100],
                ['label' => 'No',  'score' => 0],
            ],
        ],
        [
            'criterion_key'   => 'years_in_market',
            'criterion_label' => 'Years Customer Has Been in the Market',
            'criterion_type'  => 'qualitative',
            'weight'          => 5.00,
            'sort_order'      => 3,
            'options'         => [
                ['label' => 'More than 20 years', 'score' => 100],
                ['label' => '10 – 20 years',      'score' => 75],
                ['label' => '5 – 10 years',       'score' => 50],
                ['label' => 'Less than 5 years',  'score' => 25],
            ],
        ],
        [
            'criterion_key'   => 'company_type',
            'criterion_label' => 'Company Type',
            'criterion_type'  => 'qualitative',
            'weight'          => 5.00,
            'sort_order'      => 4,
            'options'         => [
                ['label' => 'Multinational', 'score' => 100],
                ['label' => 'Regional',      'score' => 65],
                ['label' => 'Local',         'score' => 30],
            ],
        ],
        [
            'criterion_key'   => 'payment_behavior',
            'criterion_label' => 'Payment Behavior',
            'criterion_type'  => 'qualitative',
            'weight'          => 10.00,
            'sort_order'      => 5,
            'options'         => [
                ['label' => 'Fully Compliant',  'score' => 100],
                ['label' => 'Minor Delays',     'score' => 70],
                ['label' => 'Frequent Delays',  'score' => 30],
                ['label' => 'Non-Compliant',    'score' => 0],
            ],
        ],
        [
            'criterion_key'      => 'sales_contribution',
            'criterion_label'    => 'Sales Contribution to Company Total Sales',
            'criterion_type'     => 'quantitative',
            'weight'             => 5.00,
            'sort_order'         => 6,
            'threshold_operator' => 'gte',
            'threshold_value'    => 10.00,
            'unit'               => '%',
            'options'            => null,
        ],
        [
            'criterion_key'   => 'years_with_customer',
            'criterion_label' => 'Years Company Has Dealt with This Customer',
            'criterion_type'  => 'qualitative',
            'weight'          => 5.00,
            'sort_order'      => 7,
            'options'         => [
                ['label' => 'More than 5 years', 'score' => 100],
                ['label' => '3 – 5 years',       'score' => 75],
                ['label' => '1 – 3 years',       'score' => 50],
                ['label' => 'Less than 1 year',  'score' => 25],
            ],
        ],
        [
            'criterion_key'   => 'contract_formality',
            'criterion_label' => 'Contract Formality',
            'criterion_type'  => 'qualitative',
            'weight'          => 2.00,
            'sort_order'      => 8,
            'options'         => [
                ['label' => 'Always Contracted',  'score' => 100],
                ['label' => 'Mixed',              'score' => 50],
                ['label' => 'Rarely Contracted',  'score' => 0],
            ],
        ],

        // ── 12 new Customer Appraisal criteria ───────────────────────────────
        [
            'criterion_key'   => 'employees_number',
            'criterion_label' => "Customer's Employees Number",
            'criterion_type'  => 'qualitative',
            'weight'          => 3.00,
            'sort_order'      => 9,
            'options'         => [
                ['label' => '50 – 250',      'score' => 20],
                ['label' => '251 – 500',     'score' => 40],
                ['label' => '501 – 1,000',   'score' => 60],
                ['label' => '1,001 – 2,000', 'score' => 80],
                ['label' => '>2,000',        'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'relationship_history',
            'criterion_label' => 'Relationship History',
            'criterion_type'  => 'qualitative',
            'weight'          => 4.00,
            'sort_order'      => 10,
            'options'         => [
                ['label' => 'New',               'score' => 0],
                ['label' => '1 Year',            'score' => 25],
                ['label' => '2 Years',           'score' => 50],
                ['label' => '3 Years',           'score' => 75],
                ['label' => 'More Than 3 Years', 'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'trouble_maker',
            'criterion_label' => 'Trouble Maker',
            'criterion_type'  => 'qualitative',
            'weight'          => 3.00,
            'sort_order'      => 11,
            'options'         => [
                ['label' => 'YES', 'score' => 0],
                ['label' => 'NO',  'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'repeat_frequency',
            'criterion_label' => 'Repeat & Frequency Status',
            'criterion_type'  => 'qualitative',
            'weight'          => 4.00,
            'sort_order'      => 12,
            'options'         => [
                ['label' => 'Dead',          'score' => 0],
                ['label' => 'Stop',          'score' => 25],
                ['label' => 'Repeat / Stop', 'score' => 50],
                ['label' => 'Repeat',        'score' => 75],
                ['label' => 'Active',        'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'growth_potential',
            'criterion_label' => 'Customer Growth Potential',
            'criterion_type'  => 'qualitative',
            'weight'          => 4.00,
            'sort_order'      => 13,
            'options'         => [
                ['label' => 'Low',     'score' => 33],
                ['label' => 'Average', 'score' => 67],
                ['label' => 'High',    'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'deal_competitors',
            'criterion_label' => 'Deal With Competitors',
            'criterion_type'  => 'qualitative',
            'weight'          => 3.00,
            'sort_order'      => 14,
            'options'         => [
                ['label' => 'YES', 'score' => 0],
                ['label' => 'NO',  'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'relationship_dm',
            'criterion_label' => 'Relationship Nature with Decision Maker',
            'criterion_type'  => 'qualitative',
            'weight'          => 4.00,
            'sort_order'      => 15,
            'options'         => [
                ['label' => 'Odd',      'score' => 0],
                ['label' => 'Official', 'score' => 33],
                ['label' => 'Trusted',  'score' => 67],
                ['label' => 'Friend',   'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'dm_networking',
            'criterion_label' => 'Decision Maker Networking Referral',
            'criterion_type'  => 'qualitative',
            'weight'          => 4.00,
            'sort_order'      => 16,
            'options'         => [
                ['label' => 'Low',     'score' => 33],
                ['label' => 'Average', 'score' => 67],
                ['label' => 'High',    'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'rd_source',
            'criterion_label' => 'The Customer Is a Source for R&D Ideas',
            'criterion_type'  => 'qualitative',
            'weight'          => 2.00,
            'sort_order'      => 17,
            'options'         => [
                ['label' => 'NO',  'score' => 0],
                ['label' => 'YES', 'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'revenue_contribution',
            'criterion_label' => 'Revenues Contribution Rate (concentration risk)',
            'criterion_type'  => 'qualitative',
            'weight'          => 8.00,
            'sort_order'      => 18,
            'options'         => [
                ['label' => '30%+ → Critical concentration', 'score' => 0],
                ['label' => '16–30% → High dependence',      'score' => 33],
                ['label' => '6–15% → Moderate risk',         'score' => 67],
                ['label' => '0–5% → Low risk',               'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'selling_prices',
            'criterion_label' => "Customer's Applied Selling Prices",
            'criterion_type'  => 'qualitative',
            'weight'          => 8.00,
            'sort_order'      => 19,
            'options'         => [
                ['label' => 'Low',     'score' => 33],
                ['label' => 'Average', 'score' => 67],
                ['label' => 'High',    'score' => 100],
            ],
        ],
        [
            'criterion_key'   => 'gross_profit_margins',
            'criterion_label' => "Customer's Gross Profit Margins",
            'criterion_type'  => 'qualitative',
            'weight'          => 7.00,
            'sort_order'      => 20,
            'options'         => [
                ['label' => 'Low',     'score' => 33],
                ['label' => 'Average', 'score' => 67],
                ['label' => 'High',    'score' => 100],
            ],
        ],
    ];

    // ── Relationships ────────────────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    // ── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId)->orderBy('sort_order');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Make sure the company has every default criterion.
     *
     * Only criteria the company is MISSING are created. A criterion that
     * already exists is never touched, so weights, options and on/off
     * switches the company changed in Settings are kept (ZSP-026).
     */
    public static function seedDefaults(int $companyId): void
    {
        foreach (self::DEFAULTS as $def) {
            static::firstOrCreate(
                [
                    'company_id'    => $companyId,
                    'criterion_key' => $def['criterion_key'],
                ],
                array_merge($def, ['company_id' => $companyId])
            );
        }
    }

    /**
     * Calculate the weighted score for a given set of answers.
     * $answers = ['sector_player' => 'Yes', 'payment_behavior' => 'Minor Delays', ...]
     * Returns ['score' => float, 'max' => float, 'percentage' => float, 'breakdown' => array]
     */
    public static function calculateScore(int $companyId, array $answers): array
    {
        $criteria  = static::forCompany($companyId)->active()->get();
        $score     = 0.0;
        $maxScore  = 0.0;
        $breakdown = [];

        foreach ($criteria as $criterion) {
            $answer = $answers[$criterion->criterion_key] ?? null;
            $maxScore += $criterion->weight;

            if ($criterion->criterion_type === self::TYPE_QUALITATIVE) {
                $matched = collect($criterion->options ?? [])
                    ->firstWhere('label', $answer);
                $optionScore = $matched ? (float) $matched['score'] : 0.0;
                $earned      = ($optionScore / 100) * $criterion->weight;

            } else {
                // quantitative
                $numAnswer   = (float) ($answer ?? 0);
                $passes      = $criterion->threshold_operator === 'gte'
                    ? $numAnswer >= $criterion->threshold_value
                    : $numAnswer <= $criterion->threshold_value;
                $earned      = $passes ? $criterion->weight : 0.0;
                $optionScore = $passes ? 100 : 0;
            }

            $score += $earned;

            $breakdown[] = [
                'key'    => $criterion->criterion_key,
                'label'  => $criterion->criterion_label,
                'answer' => $answer,
                'score'  => $optionScore,
                'weight' => $criterion->weight,
                'earned' => round($earned, 2),
            ];
        }

        $percentage = $maxScore > 0 ? round(($score / $maxScore) * 100, 1) : 0;

        return [
            'score'      => round($score, 2),
            'max'        => round($maxScore, 2),
            'percentage' => $percentage,
            'rating'     => self::resolveRating($percentage),
            'breakdown'  => $breakdown,
        ];
    }

    /**
     * Map percentage score to a rating label.
     */
    private static function resolveRating(float $pct): string
    {
        return match(true) {
            $pct >= 80 => 'Excellent',
            $pct >= 65 => 'Good',
            $pct >= 50 => 'Acceptable',
            $pct >= 35 => 'Marginal',
            default    => 'High Risk',
        };
    }
}