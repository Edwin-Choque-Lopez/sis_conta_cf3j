<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Monolog\Handler\NullHandler;

abstract class TestCase extends BaseTestCase
{
    // Las pruebas no necesitan los assets compilados (public/build no se sube a Git ni existe en CI).
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Ninguna prueba sale a internet: las que usan la API de cotizaciones simulan sus respuestas
        Http::preventStrayRequests();

        // Las pruebas de login no escriben en el registro de seguridad real
        config(['logging.channels.seguridad' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
    }
}
