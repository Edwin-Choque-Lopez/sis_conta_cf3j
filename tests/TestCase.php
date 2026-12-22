<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Monolog\Handler\NullHandler;

abstract class TestCase extends BaseTestCase
{
    // Las pruebas no necesitan los assets compilados (public/build no se sube a Git ni existe en CI).
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Las pruebas de login no escriben en el registro de seguridad real
        config(['logging.channels.seguridad' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
    }
}
