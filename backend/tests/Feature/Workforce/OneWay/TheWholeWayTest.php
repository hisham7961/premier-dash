<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

final class TheWholeWayTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWay();
    }

    #[Test]
    public function first(): void
    {
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance', 'audit', 'direction']]);
        foreach (['gives', 'looks', 'decides'] as $one) {
            $this->does('writes', 'POST', 'people', ['user_id' => $this->who($one)->id, 'title_en' => 'Colleague', 'title_ar' => 'زميل']);
        }
        $one = $this->comesToWork('financial_analyst');
        $two = $this->comesToWork('expense_controller');
        $three = $this->comesToWork('financial_reviewer', 'governs');
        $this->comesToWork('chief_of_staff', 'governs');
        $this->theyAgree('three');
        $made = $this->does('gives', 'POST', 'projects', ['request' => 'Monthly review of finance', 'known' => ['without' => ['cash', 'owed']]]);
        $made = $this->does('decides', 'POST', "projects/{$made['id']}/accept", ['number' => 1, 'seen' => $made['seen']]);
        $this->theyAgree('accepted');
        for ($i = 0; $i < 4; $i++) {
            $this->theClockComesBy();
            foreach (\DB::table('workforce_orders')->get() as $o) echo "\n", $i, ' ', json_encode(array_intersect_key((array) $o, ['id'=>1,'stage'=>1,'stage_reason'=>1,'deployment_id'=>1,'kind'=>1,'project_id'=>1,'risk'=>1]));
            foreach (\DB::table('workforce_reviews')->get() as $o) echo "\n", $i, ' ', json_encode(array_diff_key((array)$o, ['digest'=>1,'office_id'=>1]));
            $this->theyAgree('later '.$i);
        }
    }
}
