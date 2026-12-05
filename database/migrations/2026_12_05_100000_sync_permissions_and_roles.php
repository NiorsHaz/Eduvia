<?php

use App\Services\PermissionSync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Ship permissions and the role matrix with the code so an existing
     * database does not 403 on a new screen until someone re-seeds.
     */
    public function up(): void
    {
        PermissionSync::sync();
    }

    /**
     * Permissions are shared reference data; rolling back must not strip
     * them from environments that already rely on them.
     */
    public function down(): void
    {
        //
    }
};
