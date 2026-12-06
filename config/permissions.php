<?php

return [
    /*
    | Guard every permission and role is created on. PermissionSync reads this
    | in the migration, the seeder and `permissions:sync`, so a deployment can
    | move to another guard without editing code.
    */
    'guard' => env('PERMISSIONS_GUARD', 'web'),
];
