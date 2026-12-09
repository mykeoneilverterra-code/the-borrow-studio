<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // PHPUnit checks rendered HTML, not compiled frontend assets.
        // Keep real Vite assets enabled in the running website.
        $this->withoutVite();
    }
}
