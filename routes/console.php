<?php

use App\Console\Commands\BackupTenantDatabasesCommand;
use Illuminate\Support\Facades\Schedule;

// Runs every hour; BackupService::isDue() checks each tenant's configured schedule.
Schedule::command(BackupTenantDatabasesCommand::class)
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// Nightly EMR/EHR pull into staging (02:17 server time, off the hour to avoid the backup run).
Schedule::command(\App\Console\Commands\SyncExternalRecordsCommand::class)
    ->dailyAt('02:17')
    ->withoutOverlapping(180)
    ->runInBackground();

// Retention: AI scribe transcripts/audio and old staged import payloads.
Schedule::command(\App\Console\Commands\PurgeIntegrationDataCommand::class)
    ->dailyAt('03:41')
    ->withoutOverlapping();

// Standing lab orders: create the scheduled orders coming due (05:23, before centres open).
Schedule::command(\App\Console\Commands\LabStandingOrdersCommand::class)
    ->dailyAt('05:23')
    ->withoutOverlapping();
