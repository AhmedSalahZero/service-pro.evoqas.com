<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCreditCriteriaSetting;
use App\Models\CustomerCreditSession;
use App\Models\CustomerCreditCriterionScore;
use Illuminate\Http\Request;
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
            'customer_id'                     => 'nullable|exists:customers,id',
            'answers'                         => 'required|array',
            'answers.*.criterion_key'         => 'required|string|max:80',
            'answers.*.selected_option_label' => 'nullable|string|max:150',
            'answers.*.score'                 => 'required|numeric|min:0|max:100',
            'answers.*.earned'                => 'required|numeric|min:0',
        ]);

        // Compute overall score = sum of earned values
        $overallScore = collect($data['answers'])->sum('earned');
        $overallScore = round(min(100, $overallScore), 2);
        $overallRating = CustomerCreditSession::resolveRating($overallScore);

        $session = CustomerCreditSession::create([
            'company_id'     => $company->id,
            'user_id'        => auth()->id(),
            'customer_id'    => $data['customer_id'] ?? null,
            'session_name'   => $data['session_name'],
            'overall_score'  => $overallScore,
            'overall_rating' => $overallRating,
        ]);

        foreach ($data['answers'] as $answer) {
            CustomerCreditCriterionScore::create([
                'session_id'            => $session->id,
                'criterion_key'         => $answer['criterion_key'],
                'selected_option_label' => $answer['selected_option_label'] ?? null,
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