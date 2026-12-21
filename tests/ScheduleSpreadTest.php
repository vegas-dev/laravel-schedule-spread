<?php

declare(strict_types=1);

namespace Vegas\ScheduleSpread\Tests;

use Illuminate\Config\Repository;
use Illuminate\Console\Application;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\Mutex;
use Illuminate\Container\Container;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Vegas\ScheduleSpread\ScheduleSpreadServiceProvider;

final class ScheduleSpreadTest extends TestCase
{
    private Repository $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->config = new Repository(['app' => ['url' => 'https://alpha.example']]);
        $container = new Container;
        $container->instance('config', $this->config);
        (new ScheduleSpreadServiceProvider($container))->boot();
    }

    private function mutex(): object
    {
        return $this->createStub(interface_exists(EventMutex::class) ? EventMutex::class : Mutex::class);
    }

    private function event(string $command = 'reports:send'): Event
    {
        return (new Event($this->mutex(), Application::formatCommandString($command)))->cron('* * * * *');
    }

    public function test_daily_slot_stays_stable_across_boots_and_url_formats(): void
    {
        $first = $this->event()->dailyDistributed();
        self::assertSame('16 1 * * *', $first->getExpression());

        $this->config->set('app.url', 'http://ALPHA.EXAMPLE.:8080/path');
        self::assertSame('16 1 * * *', $this->event()->dailyDistributed()->getExpression());

        $this->config->set('app.url', 'https://beta.example');
        self::assertSame('29 0 * * *', $this->event()->dailyDistributed()->getExpression());
    }

    public function test_arguments_affect_the_slot_and_an_explicit_key_pins_it(): void
    {
        $command = 'reports:send --tenant=1';
        self::assertSame('5 3 * * *', $this->event($command)->dailyDistributed()->getExpression());
        self::assertSame('16 1 * * *', $this->event($command)
            ->dailyDistributed('00:00', '05:00', 'reports:send')->getExpression());
    }

    public function test_site_id_takes_precedence_over_the_domain(): void
    {
        $this->config->set('schedule-spread.site_id', 'stable');
        $this->config->set('app.url', null);
        self::assertSame('12 0 * * *', $this->event()->dailyDistributed()->getExpression());
    }

    public function test_windows_wrap_around_midnight_and_exclude_the_end(): void
    {
        self::assertSame('16 0 * * *', $this->event()->dailyDistributed('23:00', '03:00')->getExpression());
        self::assertSame('59 23 * * *', $this->event()->dailyDistributed('23:59', '24:00')->getExpression());
        self::assertSame('0 0 * * *', $this->event()->dailyDistributed('00:00', '00:01')->getExpression());
    }

    public function test_calendar_constraints_timezone_and_filters_survive(): void
    {
        $event = $this->event()->timezone('Asia/Tokyo')->when(static function (): bool {
            self::fail('Registering a macro must never evaluate a runtime condition.');
        });
        self::assertSame($event, $event->weeklyDistributed(2, '02:00', '07:00'));
        self::assertSame('16 3 * * 2', $event->getExpression());
        self::assertSame('Asia/Tokyo', $event->timezone);
        self::assertSame('16 1 17 * *', $this->event()->monthlyDistributed(17)->getExpression());
    }

    public function test_interval_helpers_use_the_same_phase_across_hour_boundaries(): void
    {
        self::assertSame('16 * * * *', $this->event()->hourlyDistributed()->getExpression());
        self::assertSame('1,6,11,16,21,26,31,36,41,46,51,56 * * * *', $this->event()->everyFiveMinutesDistributed()->getExpression());
        self::assertSame('6,16,26,36,46,56 * * * *', $this->event()->everyTenMinutesDistributed()->getExpression());
        self::assertSame('1,16,31,46 * * * *', $this->event()->everyFifteenMinutesDistributed()->getExpression());
        self::assertSame('16,46 * * * *', $this->event()->everyThirtyMinutesDistributed()->getExpression());
        self::assertSame('16,36,56 * * * *', $this->event()->everyMinutesDistributed(20)->getExpression());
    }

    public function test_distributing_a_minute_preserves_hours_and_calendar_constraints(): void
    {
        $event = $this->event()->cron('0 */4 * * *');
        $original = $event->getExpression();
        self::assertSame('16'.substr($original, 1), $event->minuteDistributed()->getExpression());
        self::assertSame('16 13 * * *', $this->event()->dailyAt('13:00')->minuteDistributed()->getExpression());
        self::assertSame('16 8,16 5 3 2', $this->event()->cron('42 8,16 5 3 2')->minuteDistributed()->getExpression());
    }

    public function test_native_daily_schedule_preserves_the_framework_calendar_fields(): void
    {
        $event = new Event($this->mutex(), Application::formatCommandString('reports:send'));
        $calendar = array_slice(explode(' ', $event->getExpression()), 2);
        $event->dailyDistributed('00:00', '07:00');
        $fields = explode(' ', $event->getExpression());
        self::assertSame($calendar, array_slice($fields, 2));
        self::assertLessThan(7, (int) $fields[1]);
        self::assertSame('16 8 * * * *', $event->cron('0 8 * * * *')->minuteDistributed()->getExpression());
    }

    public function test_distributing_a_minute_rejects_multiple_runs_per_hour(): void
    {
        $event = $this->event()->everyFiveMinutes();
        $original = $event->getExpression();
        $this->expectException(InvalidArgumentException::class);

        try {
            $event->minuteDistributed();
        } finally {
            self::assertSame($original, $event->getExpression());
        }
    }

    public function test_named_callbacks_use_their_description_without_running(): void
    {
        $event = new CallbackEvent($this->mutex(), static function (): void {
            self::fail('Do not invoke the callback when scheduling it.');
        });

        self::assertSame('36 1 * * *', $event->cron('* * * * *')->name('reminder')->dailyDistributed()->getExpression());
    }

    public function test_anonymous_callback_requires_a_key(): void
    {
        $event = new CallbackEvent($this->mutex(), static function (): void {});
        $this->expectException(InvalidArgumentException::class);
        $event->dailyDistributed();
    }

    public function test_missing_site_identity_fails_visibly(): void
    {
        $this->config->set('app.url', 'no-host');
        $this->expectException(InvalidArgumentException::class);
        $this->event()->dailyDistributed();
    }

    public function test_invalid_parameters_never_replace_the_existing_schedule(): void
    {
        foreach ([
            ['dailyDistributed', '00:00', '00:00'],
            ['dailyDistributed', '24:00', '03:00'],
            ['dailyDistributed', '08:00', '10:60'],
            ['dailyDistributed', '00:00', '02:00', ' '],
            ['weeklyDistributed', 7],
            ['monthlyDistributed', 0],
            ['everyMinutesDistributed', 0],
            ['everyMinutesDistributed', 7],
        ] as $arguments) {
            $method = array_shift($arguments);
            $event = $this->event()->dailyAt('10:20');
            try {
                $event->$method(...$arguments);
                self::fail('An invalid schedule was accepted for '.$method);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('20 10 * * *', $event->getExpression());
            }
        }
    }
}
