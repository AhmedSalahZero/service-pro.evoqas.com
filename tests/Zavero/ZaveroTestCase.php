<?php

namespace Tests\Zavero;

// ══════════════════════════════════════════════════════════════════
//  ZaveroTestCase
//
//  Base class for every ZAVERO Service Pro business test.
//
//  - Every test runs inside a database transaction that is rolled back
//    at the end, so tests never see each other's data and the test
//    database stays clean.
//  - A hard safety guard stops the run if the connected database is
//    not clearly a TEST database. These tests create companies and
//    plans; they must never touch real data.
//  - Money helpers compare at the precision the app really stores
//    (2 decimals for amounts).
// ══════════════════════════════════════════════════════════════════

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Zavero\Support\PlanScenario;

abstract class ZaveroTestCase extends TestCase
{
    use DatabaseTransactions;

    protected PlanScenario $scn;

    protected function setUp(): void
    {
        parent::setUp();

        $name = (string) DB::connection()->getDatabaseName();
        if (! str_contains(strtolower($name), 'test')) {
            $this->fail(
                "SAFETY STOP: the tests are connected to database '{$name}', which is not a test database. "
                ."The database name must contain the word 'test'. Nothing was run."
            );
        }

        $this->scn = new PlanScenario();
    }

    /** Amounts are stored with 2 decimals - compare at 2 decimals. */
    protected function assertMoney(float|int $expected, float|int $actual, string $message = ''): void
    {
        $this->assertEqualsWithDelta((float) $expected, (float) $actual, 0.005, $message);
    }

    /** Compare a 12-month array to expected values, month by month. */
    protected function assertMonths(array $expected, array $actual, string $what = ''): void
    {
        $this->assertCount(12, $actual, "$what must have 12 months");
        for ($m = 0; $m < 12; $m++) {
            $this->assertEqualsWithDelta(
                (float) $expected[$m],
                (float) $actual[$m],
                0.005,
                trim("$what - month ".($m + 1))
            );
        }
    }

    protected function flat(float $value): array
    {
        return array_fill(0, 12, $value);
    }
}
