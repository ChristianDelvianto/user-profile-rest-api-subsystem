<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Artisan::command('inspire', function () {
//     $this->comment(Inspiring::quote());
// })->purpose('Display an inspiring quote');

/**
 * Notification
 */
Schedule::command('notification:sync-groups-count-value')->everyFifteenMinutes();
Schedule::command('notification:stale-delete')->everyThirtyMinutes();
Schedule::command('notification:daily-delete')->dailyAt('00:01');

/**
 * PostStat
 */
Schedule::command('post_stat:sync-likes-count-value')->hourly();

/**
 * UserStat
 */
Schedule::command('user_stat:sync-followers-count-value')->everyThirtyMinutes();
Schedule::command('user_stat:sync-following-count-value')->everyFiveMinutes();
Schedule::command('user_stat:sync-notifications-count-value')->hourly();
