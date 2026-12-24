<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        $defaultConnection = (string) config('database.default');
        $database = (string) config("database.connections.{$defaultConnection}.database");

        if ($database !== ':memory:' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Seguridad de pruebas: se bloqueó la ejecución porque la base de datos activa ({$database}) no es de pruebas (:memory: o *_test)."
            );
        }

        return parent::setUpTraits();
    }
}
