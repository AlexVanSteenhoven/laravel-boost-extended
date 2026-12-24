<?php

declare(strict_types=1);

use AlexVanSteenhoven\BoostExtended\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

const REVIEWER = "---\nname: reviewer\ndescription: Reviews code.\nmodel: high\n---\nReview it.\n";
