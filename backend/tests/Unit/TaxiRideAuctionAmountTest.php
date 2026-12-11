<?php

namespace Tests\Unit;

use App\Modules\NexaTaxi\Services\TaxiRideAuction;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class TaxiRideAuctionAmountTest extends TestCase
{
    public function test_opening_is_driver_share_and_tapers_under_forty(): void
    {
        $this->assertEqualsWithDelta(25.37, TaxiRideAuction::openingDriverAmount(43.74, 58), 0.001);
        $this->assertEqualsWithDelta(8.95, TaxiRideAuction::openingDriverAmount(10, 58), 0.001);
        $this->assertEqualsWithDelta(150.8, TaxiRideAuction::openingDriverAmount(260, 58), 0.001);
        $this->assertEqualsWithDelta(0.0, TaxiRideAuction::openingDriverAmount(0, 58), 0.001);
        $this->assertEqualsWithDelta(0.4, TaxiRideAuction::openingDriverAmount(0.4, 58), 0.001);
    }

    public function test_low_fare_is_not_zeroed_by_margin_and_steps_up(): void
    {
        $start = Carbon::parse('2026-12-10 12:00:00');

        $opening = TaxiRideAuction::amountAt(43.74, $start, $start, 58, 5, 3, 50, 30);
        $this->assertEqualsWithDelta(25.37, $opening, 0.001);

        $stepped = TaxiRideAuction::amountAt(43.74, $start, $start->copy()->addMinutes(3), 58, 5, 3, 50, 30);
        $this->assertEqualsWithDelta(30.37, $stepped, 0.001);

        $cheap = TaxiRideAuction::amountAt(10, $start, $start->copy()->addMinutes(3), 58, 5, 3, 50, 30);
        $this->assertEqualsWithDelta(10.0, $cheap, 0.001);
    }

    public function test_high_fare_steps_until_margin_ceiling(): void
    {
        $start = Carbon::parse('2026-12-10 12:00:00');

        $opening = TaxiRideAuction::amountAt(260, $start, $start, 58, 5, 3, 50, 30);
        $this->assertEqualsWithDelta(150.8, $opening, 0.001);

        $oneStep = TaxiRideAuction::amountAt(260, $start, $start->copy()->addMinutes(3), 58, 5, 3, 50, 30);
        $this->assertEqualsWithDelta(155.8, $oneStep, 0.001);

        $capped = TaxiRideAuction::amountAt(260, $start, $start->copy()->addMinutes(90), 58, 5, 3, 50, 120);
        $this->assertEqualsWithDelta(210.0, $capped, 0.001);
    }
}
