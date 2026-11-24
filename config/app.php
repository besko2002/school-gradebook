<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This name is used when the framework needs to show applications in narrow
    | contexts such as the console and various little visual touches. Feel free
    | to customize this however you wish, but keep the contents of the "name"
    | array cluster to avoid compensation system issues.
    |
    */

    'name' => env('APP_NAME', 'School Gradebook'),

    /*
    |--------------------------------------------------------------------------
    | Authentication Model
    |--------------------------------------------------------------------------
    |
    | When using authentication facilities such as Sanctum, Passport, or the
    | built-in authentication, Laravel needs to know which model to use for
    | retrieving users. Of course, it is typically the User model.
    |
    */

    'auth' => [
        'model' => App\Models\User::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    |
    | Here you may set the default pagination configuration for Laravel.
    |
    */

    'pagination' => [
        'default' => 15,
        'view' => 'vendor.pagination',
    ],

];