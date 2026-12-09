<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCreditCriteriaSetting;
use App\Models\CustomerCreditSession;
use App\Models\CustomerCreditCriterionScore;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CustomerCreditRatingController extends Controller
{
    // ═══════════════════════════════════════════════════════════════════
    // INDEX — render the calculator page
    // ═══════════════════════════════════════════════════════════════════

    public function index(Company $company)
    {
        $this->authorizeCompany($company);

        // Seed defaults if none exist yet
        CustomerCreditCriteriaSetting::seedDefaults($company->id);

        // Active criteria only — ordered by sort_order
        $criteria = CustomerCreditCriteriaSetting::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'criterion_key', 'criterion_label', 'criterion_type', 'weight', 'options', 'threshold_operator', 'threshold_value', 'unit']);

        // Customers for the dropdown
        $customers = Customer::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('customer_name')
            ->get(['id', 'customer_name', 'business_sector']);

        // Past sessions — newest first
        $sessions = CustomerCreditSession::where('company_id', $company->id)
            ->with(['criterionScores', 'customer'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn($s) => $this->formatSession($s));

        return Inertia::render('CustomerCreditRating/Index', [
            'company'    => $company,
            'criteria'   => $criteria,
            'customers'  => $customers,
            'sessions'   => $sessions,
            'newSession' => session('newSession'),
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // SAVE — calculate + persist session
    // ═══════════════════════════════════════════════════════════════════

    public function save(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'session_name'                    => 'required|string|max:255',
            // ZSP-025: only this company's own customers can be chosen
            'customer_id'                     => ['nullable', Rule::exists('customers', 'id')->where('company_id', $company->id)],
            'answers'                         => 'required|array',
            'answers.*.criterion_key'         => 'required|string|max:80',
            'answers.*.selected_option_label' => 'nullable|string|max:150',
            // The browser still sends its own points, but the server never relies on them (ZSP-024).
            'answers.*.score'                 => 'nullable|numeric|min:0|max:100',
            'answers.*.earned'                => 'nullable|numeric|min:0',
        ]);

        // ZSP-024: score every answer from the COMPANY'S OWN criteria, ignoring the points
        // claimed by the browser. Overall score = sum of earned points, capped at 100.
        $scored        = $this->scoreAnswers($company, $data['answers']);
        $overallScore  = round(min(100, collect($scored)->sum('earned')), 2);
        $overallRating = CustomerCreditSession::resolveRating($overallScore);

        $session = CustomerCreditSession::create([
            'company_id'     => $company->id,
            'user_id'        => auth()->id(),
            'customer_id'    => $data['customer_id'] ?? null,
            'session_name'   => $data['session_name'],
            'overall_score'  => $overallScore,
            'overall_rating' => $overallRating,
        ]);

        foreach ($scored as $answer) {
            CustomerCreditCriterionScore::create([
                'session_id'            => $session->id,
                'criterion_key'         => $answer['criterion_key'],
                'selected_option_label' => $answer['selected_option_label'],
                'score'                 => $answer['score'],
                'earned'                => $answer['earned'],
            ]);
        }

        $session->load(['criterionScores', 'customer']);

        return redirect()
            ->route('company.customer-credit.index', $company->id)
            ->with('newSession', $this->formatSession($session));
    }

    // ═══════════════════════════════════════════════════════════════════
    // LOAD SESSION
    // ═══════════════════════════════════════════════════════════════════

    public function loadSession(Company $company, int $sessionId)
    {
        $this->authorizeCompany($company);

        $session = CustomerCreditSession::where('id', $sessionId)
            ->where('company_id', $company->id)
            ->with(['criterionScores', 'customer'])
            ->firstOrFail();

        return response()->json($this->formatSession($session));
    }

    // ═══════════════════════════════════════════════════════════════════
    // DELETE SESSION
    // ═══════════════════════════════════════════════════════════════════

    public function destroy(Company $company, int $sessionId)
    {
        $this->authorizeCompany($company);

        CustomerCreditSession::where('id', $sessionId)
            ->where('company_id', $company->id)
            ->firstOrFail()
            ->delete();

        return response()->json(['success' => true]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXPORT — stub, to be built later
    // ═══════════════════════════════════════════════════════════════════

    public function export(Company $company, int $sessionId)
    {
        $this->authorizeCompany($company);
        return response()->json(['message' => 'Export coming soon'], 501);
    }

    // ═══════════════════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Score the answers from the company's active criteria (ZSP-024).
     *
     *  - the criterion must be one of the company's active criteria, once only
     *  - qualitative: the label must be one of that criterion's options
     *      (no label = unanswered = 0 points); points = option score x weight
     *  - quantitative: the number at the start of the label is compared with
     *      the threshold; passing = 100, failing = 0
     *
     * @throws ValidationException when an answer does not match the criteria
     */
    private function scoreAnswers(Company $company, array $answers): array
    {
        $criteria = CustomerCreditCriteriaSetting::where('company_id', $company->id)
            ->where('is_active', true)
            ->get()
            ->keyBy('criterion_key');

        $scored = [];
        $seen   = [];

        foreach ($answers as $i => $answer) {
            $key   = $answer['criterion_key'];
            $label = $answer['selected_option_label'] ?? null;
            $field = "answers.$i";

            $criterion = $criteria->get($key);
            if (! $criterion) {
                throw ValidationException::withMessages([$field . '.criterion_key' => "Unknown or inactive criterion: $key"]);
            }
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([$field . '.criterion_key' => "Criterion answered twice: $key"]);
            }
            $seen[$key] = true;

            $score = 0.0;

            if ($label === null || trim((string) $label) === '') {
                $label = null; // unanswered
            } elseif ($criterion->criterion_type === CustomerCreditCriteriaSetting::TYPE_QUANTITATIVE) {
                if (! preg_match('/^\s*(-?\d+(?:[.,]\d+)?)/', (string) $label, $m)) {
                    throw ValidationException::withMessages([$field . '.selected_option_label' => "A number is needed for: $key"]);
                }
                $num    = (float) str_replace(',', '.', $m[1]);
                $passes = $criterion->threshold_operator === 'gte'
                    ? $num >= (float) $criterion->threshold_value
                    : $num <= (float) $criterion->threshold_value;
                $score  = $passes ? 100.0 : 0.0;
            } else {
                $option = collect($criterion->options ?? [])->firstWhere('label', $label);
                if (! $option) {
                    throw ValidationException::withMessages([$field . '.selected_option_label' => "Not an option of $key: $label"]);
                }
                $score = (float) $option['score'];
            }

            $scored[] = [
                'criterion_key'         => $key,
                'selected_option_label' => $label,
                'score'                 => $score,
                'earned'                => round(($score / 100) * (float) $criterion->weight, 4),
            ];
        }

        return $scored;
    }

    private function formatSession(CustomerCreditSession $session): array
    {
        return [
            'id'             => $session->id,
            'session_name'   => $session->session_name,
            'customer_id'    => $session->customer_id,
            'customer_name'  => $session->customer?->customer_name ?? '—',
            'overall_score'  => $session->overall_score,
            'overall_rating' => $session->overall_rating,
            'created_at'     => $session->created_at->format('d M Y, H:i'),
            'answers'        => $session->criterionScores->map(fn($s) => [
                'criterion_key'         => $s->criterion_key,
                'selected_option_label' => $s->selected_option_label,
                'score'                 => $s->score,
                'earned'                => $s->earned,
            ])->toArray(),
        ];
    }

    private function authorizeCompany(Company $company): void
    {
        $user = auth()->user();
        if (! $user->is_super_admin && $user->company_id !== $company->id) {
            abort(403);
        }
    }
}