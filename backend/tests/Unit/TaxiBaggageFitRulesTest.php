<?php

namespace Tests\Unit;

use App\Modules\NexaTaxi\Services\TaxiBaggageFitRules;
use Tests\TestCase;

class TaxiBaggageFitRulesTest extends TestCase
{
    public function test_default_blocks_match_the_normal_taxi_trunk(): void
    {
        $rules = new TaxiBaggageFitRules();
        $blocks = $rules->defaultBlocks();

        $this->assertTrue($rules->fitsInCar(['large' => 2, 'hand' => 2], $blocks));
        $this->assertFalse($rules->fitsInCar(['large' => 3], $blocks));
        $this->assertTrue($rules->fitsInCar(['large' => 1, 'small' => 2], $blocks));
        $this->assertTrue($rules->fitsInCar(['small' => 4], $blocks));
        $this->assertFalse($rules->fitsInCar(['small' => 5], $blocks));
        $this->assertTrue($rules->fitsInCar(['wheelchair' => 1, 'large' => 1], $blocks));
        $this->assertTrue($rules->fitsInCar(['winter' => 1, 'hand' => 2], $blocks));
        $this->assertFalse($rules->fitsInCar(['winter' => 1, 'large' => 1], $blocks));
        $this->assertTrue($rules->fitsInCar(['pets' => 2], $blocks));
    }

    public function test_a_saved_block_is_the_only_combination_that_fits(): void
    {
        $rules = new TaxiBaggageFitRules();
        $blocks = $rules->normalize([
            ['id' => 'custom', 'items' => [['key' => 'golf', 'qty' => 1], ['key' => 'hand', 'qty' => 1]]],
        ]);

        $this->assertTrue($rules->fitsInCar(['golf' => 1, 'hand' => 1], $blocks));
        $this->assertFalse($rules->fitsInCar(['golf' => 1, 'hand' => 2], $blocks));
        $this->assertFalse($rules->fitsInCar(['large' => 1], $blocks));
    }
}
