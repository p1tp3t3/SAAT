<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // never the real check-in photos: a test's activities can have the reference numbers of real ones, and so their folders
        Storage::fake('local');
    }
}
