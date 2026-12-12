<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // [CONFIG] Las pruebas no necesitan los assets compilados (public/build no se sube a Git ni existe en CI).
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
