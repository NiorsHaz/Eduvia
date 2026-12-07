<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tenant header
    |--------------------------------------------------------------------------
    |
    | The API client sends the school slug here. Numeric ids are accepted only
    | from platform administrators.
    |
    */
    'header' => env('TENANCY_HEADER', 'X-School'),

    /*
    |--------------------------------------------------------------------------
    | Subdomain base
    |--------------------------------------------------------------------------
    |
    | When set, `<slug>.<domain>` also selects the school. Leave null until the
    | parent portal needs per-school hosts.
    |
    */
    'domain' => env('TENANCY_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Transitional single-school fallback
    |--------------------------------------------------------------------------
    |
    | While the install has exactly one school, a signed-in request that names
    | no school resolves to it, so existing clients keep working. With two or
    | more schools resolution fails closed with 409 school_required. Turn this
    | off at the phase-1 cutover.
    |
    */
    'single_school_fallback' => (bool) env('TENANCY_SINGLE_SCHOOL_FALLBACK', true),

];
