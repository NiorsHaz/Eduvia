<?php

return [
    /*
    | Demonstration seeders insert fake students, staff, incidents and payments.
    | They run automatically in local and testing; anywhere else this explicit
    | opt-in is required, so a deployment's `db:seed` stays reference-only.
    */
    'allow' => env('DEMO_ALLOW_SEED', false),
];
