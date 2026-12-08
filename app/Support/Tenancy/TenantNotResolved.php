<?php

namespace App\Support\Tenancy;

use RuntimeException;

/**
 * Thrown when a tenant-scoped query or operation runs without a resolved school.
 *
 * The tenancy layer fails closed: there is no silent fallback to "the first
 * school" once more than one school exists.
 */
class TenantNotResolved extends RuntimeException {}
