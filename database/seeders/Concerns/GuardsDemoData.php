<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

/**
 * Demonstration seeders insert named fake people, incidents and payments. They
 * are allowed on a developer machine and in tests, and nowhere else unless a
 * deployment deliberately opts in with DEMO_ALLOW_SEED=true. A production
 * `db:seed` must never create a fake student as a side effect.
 */
trait GuardsDemoData
{
    public static function demoDataAllowed(): bool
    {
        return app()->environment(['local', 'testing']) || (bool) config('demo.allow');
    }

    protected function guardDemoData(): void
    {
        if (self::demoDataAllowed()) {
            return;
        }

        throw new RuntimeException(
            'Refusing to insert demonstration data in a '.app()->environment().' environment. '
            .'Set DEMO_ALLOW_SEED=true only if this database is meant to hold fake records.'
        );
    }
}
