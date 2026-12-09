<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pages render @vite tags, which need public/build (or a running Vite
        // dev server). Tests check what the app does, not the compiled CSS/JS,
        // so they shouldn't depend on either — CI has neither.
        $this->withoutVite();
    }
}
