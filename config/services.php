<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'auth' => [
        'local_login_enabled' => env('AUTH_LOCAL_LOGIN_ENABLED', true),
    ],

    'oidc' => [
        'client_id' => env('OIDC_CLIENT_ID'),
        'client_secret' => env('OIDC_CLIENT_SECRET'),
        'redirect' => env('OIDC_REDIRECT_URI', env('APP_URL').'/auth/sso/callback'),
        'authorize_url' => env('OIDC_AUTHORIZE_URL'),
        'token_url' => env('OIDC_TOKEN_URL'),
        'userinfo_url' => env('OIDC_USERINFO_URL'),
        'allowed_domain' => env('OIDC_EMAIL_DOMAIN', 'sru.ac.th'),
    ],

    'student_directory' => [
        // Drivers: fake | http | loadtest (LT###### pattern; staging only — blocked in production)
        // JSON backup is not a driver — ops upload + switch via staff UI (FallbackJsonStudentDirectory).
        'driver' => env('STUDENT_DIRECTORY_DRIVER', 'fake'),
        'base_url' => env('STUDENT_DIRECTORY_BASE_URL'),
        'token' => env('STUDENT_DIRECTORY_TOKEN'),
        'timeout' => env('STUDENT_DIRECTORY_TIMEOUT', 3),
        'json_relative_path' => 'student-directory/students.json',
        'fake_students' => [
            [
                'student_code' => '65010001',
                'eligible' => true,
                'name' => 'Demo Student',
                'faculty_code' => 'ENG',
                'major_code' => 'CPE',
                'study_year' => 2,
            ],
            [
                'student_code' => '65010002',
                'eligible' => true,
                'name' => 'Club Officer',
                'faculty_code' => 'ENG',
                'major_code' => 'CPE',
                'study_year' => 3,
            ],
        ],
    ],

];
