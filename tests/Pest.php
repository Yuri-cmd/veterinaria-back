<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CommittedTestCase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Arch');

pest()->extend(CommittedTestCase::class)
    ->afterEach(fn () => $this->truncateAfterTest())
    ->in('Committed');

require_once __DIR__.'/Support/ClientFixtures.php';
require_once __DIR__.'/Support/SchedulingFixtures.php';
require_once __DIR__.'/Support/AdmissionFixtures.php';
require_once __DIR__.'/Support/ClinicalFixtures.php';
require_once __DIR__.'/Support/PharmacyFixtures.php';
