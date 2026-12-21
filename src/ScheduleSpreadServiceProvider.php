<?php

declare(strict_types=1);

namespace Vegas\ScheduleSpread;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

final class ScheduleSpreadServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $spread = new Spread($this->app['config']);

        Event::macro('dailyDistributed', function (
            string $from = '00:00',
            string $to = '05:00',
            ?string $key = null
        ) use ($spread): Event {
            return $this->dailyAt($spread->time($this, $from, $to, $key));
        });

        Event::macro('weeklyDistributed', function (
            int $day = 0,
            string $from = '00:00',
            string $to = '05:00',
            ?string $key = null
        ) use ($spread): Event {
            if ($day < 0 || $day > 6) {
                throw new InvalidArgumentException('Use a weekday from 0 (Sunday) to 6 (Saturday).');
            }

            return $this->weeklyOn($day, $spread->time($this, $from, $to, $key));
        });

        Event::macro('monthlyDistributed', function (
            int $day = 1,
            string $from = '00:00',
            string $to = '05:00',
            ?string $key = null
        ) use ($spread): Event {
            if ($day < 1 || $day > 31) {
                throw new InvalidArgumentException('Use a day of the month from 1 to 31.');
            }

            return $this->monthlyOn($day, $spread->time($this, $from, $to, $key));
        });

        Event::macro('minuteDistributed', function (?string $key = null) use ($spread): Event {
            return $spread->withinHour($this, $key);
        });

        Event::macro('hourlyDistributed', function (?string $key = null) use ($spread): Event {
            return $spread->interval($this, 60, $key);
        });

        Event::macro('everyMinutesDistributed', function (int $minutes, ?string $key = null) use ($spread): Event {
            return $spread->interval($this, $minutes, $key);
        });

        foreach (['Five' => 5, 'Ten' => 10, 'Fifteen' => 15, 'Thirty' => 30] as $word => $minutes) {
            Event::macro("every{$word}MinutesDistributed", function (?string $key = null) use ($spread, $minutes): Event {
                return $spread->interval($this, $minutes, $key);
            });
        }
    }
}
