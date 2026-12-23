<?php

use App\Services\XtreamActivityLogger;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('xtream:prune-logs {--days=}', function (XtreamActivityLogger $logger) {
    $days = $this->option('days');
    $deleted = $logger->prune($days !== null ? (int) $days : null);
    $this->info("Pruned {$deleted} old Xtream activity log(s).");
})->purpose('Prune old Xtream activity logs')->daily();
