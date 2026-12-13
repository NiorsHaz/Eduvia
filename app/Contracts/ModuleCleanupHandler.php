<?php

namespace App\Contracts;

use App\Models\School;

interface ModuleCleanupHandler
{
    /** Return the number of records archived. */
    public function cleanup(School $school): int;
}
