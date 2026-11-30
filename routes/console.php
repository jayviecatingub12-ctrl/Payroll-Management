<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// STEP 8/17: prune revoked/expired ESS portal tokens daily so the
// personal_access_tokens table stays bounded. Expired tokens are already
// rejected by the Sanctum guard — this changes no behavior, only hygiene.
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();
