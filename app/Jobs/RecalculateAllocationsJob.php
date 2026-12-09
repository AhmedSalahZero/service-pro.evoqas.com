<?php

namespace App\Jobs;

use App\Models\FinancialAnnualPlan;
use App\Services\PlanAllocationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RecalculateAllocationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 3;

    public function __construct(private readonly int $planId)
    {
    }

    public function handle(PlanAllocationService $service): void
    {
        $plan = FinancialAnnualPlan::find($this->planId);

        if (!$plan) {
            return;
        }

        $service->recalculatePlan($plan);
    }
}
