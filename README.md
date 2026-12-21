# Laravel Schedule Spread

Give each site and scheduled task a stable time slot. A fleet of Laravel apps can share one server while spreading daily work across a time window.

```bash
composer require vegas/laravel-schedule-spread
```

Laravel discovers the provider automatically. Use PHP 7.4 or newer with a compatible Laravel release (5.5.44 through 5.8, 6.x, 7.30, 8.42+, or 9–13). Keep your existing scheduler and cron entry. Only events using the macros below change.

## Usage

In `routes/console.php` on recent Laravel releases.

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('reports:generate')
    ->dailyDistributed('00:00', '05:00')
    ->timezone('Europe/Moscow')
    ->withoutOverlapping(30);

Schedule::command('orders:sync')->everyFiveMinutesDistributed();
Schedule::command('feeds:export')->everyFourHours()->minuteDistributed();
Schedule::command('cache:warm')->hourlyDistributed();
Schedule::command('digest:send')->weeklyDistributed(1, '08:00', '10:00');
Schedule::command('billing:report')->monthlyDistributed(1);
```

In a console kernel, use the same methods on the event returned by `$schedule->command(...)`. For closures, call `name()` before the macro or supply a key.

```php
$schedule->call($callback)->name('refresh-catalog')->dailyDistributed();
$schedule->command('export:data --format=csv')
    ->dailyDistributed('22:00', '02:00', 'nightly-export');
```

On older versions without `everyFourHours()` use `->cron('0 */4 * * *')->minuteDistributed()`. Laravel 5.5's trailing wildcard is preserved. Some early Laravel 5 applications cannot read Composer 2's installed package metadata. Verify package discovery before applying macros to those projects.

## Choosing a window

| Method | Result |
| --- | --- |
| `dailyDistributed($from, $to, $key)` | One time each day |
| `weeklyDistributed($day, $from, $to, $key)` | One time on weekday 0 (Sunday, default) through 6 |
| `monthlyDistributed($day, $from, $to, $key)` | One time on day 1 (default) through 31 when that day exists |
| `minuteDistributed($key)` | Replace a single fixed minute after setting a frequency, preserving all other cron fields. Multi-minute expressions are rejected. |
| `hourlyDistributed($key)` | The same minute every hour |
| `everyMinutesDistributed($minutes, $key)` | A fixed phase for a period of 2 to 60 minutes that divides 60 evenly |
| `everyFiveMinutesDistributed()`, `everyTenMinutesDistributed()`, `everyFifteenMinutesDistributed()`, `everyThirtyMinutesDistributed()` | Shortcuts accepting an optional key |

All arguments except the generic interval are optional. The default window is `00:00` inclusive to `05:00` exclusive. Use `HH:MM` and optionally `24:00` as the end. Equal boundaries are invalid. A window may cross midnight. Weekly and monthly constraints always refer to the calendar day on which the selected time occurs.

Laravel handles the event timezone, conditions, locks, and execution. Time changes for daylight saving can skip or repeat a local time. Choose a window outside the clock change when this matters.

## Stable identities

The site defaults to the lowercase host of `config('app.url')`. Set a distinct `APP_URL` per project. To share an identity across replicas, keep a slot when changing domains, or distinguish sites with the same hostname, set an explicit string in `config/schedule-spread.php`.

```php
<?php

return ['site_id' => 'store-17'];
```

The task defaults to the Artisan command with its arguments, excluding the PHP and Artisan executable prefix. For shell commands the full command is used. For callbacks the event name is used. A nonempty explicit key takes precedence. Give repeated instances of the same command different keys if they should spread independently. Keep dynamic arguments out of the identity by supplying a fixed key.

The first seven hexadecimal digits of SHA-256 over the site, a NUL byte, and the task key select a minute modulo the window length or interval. The date, registration order, and other events do not affect the slot. There is no shared state. Different inputs can still pick the same minute.

## Rollout

Check the resolved expressions with `php artisan schedule:list` where available. If an external scheduler caches expressions, refresh its plan after changing package configuration. Changing an identity or time window can change today's slot. Deploy outside both the old and new windows to avoid an extra or skipped run. Keep time-critical jobs on their original schedule.

This package spreads start times. It does not impose a concurrency limit or retry missed jobs.

## Development

Run `composer install` and `composer test` from the repository root.

[MIT license](LICENSE).
