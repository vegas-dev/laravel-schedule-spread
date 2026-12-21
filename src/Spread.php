<?php

declare(strict_types=1);

namespace Vegas\ScheduleSpread;

use Illuminate\Console\Application;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/** @internal */
final class Spread
{
    private Repository $config;

    public function __construct(Repository $config)
    {
        $this->config = $config;
    }

    public function time(Event $event, string $from, string $to, ?string $key): string
    {
        $start = $this->minute($from);
        $end = $to === '24:00' ? 1440 : $this->minute($to);

        if ($start === $end) {
            throw new InvalidArgumentException('A schedule window must have distinct start and end times.');
        }

        $length = $end > $start ? $end - $start : 1440 - $start + $end;
        $minute = ($start + $this->offset($event, $length, $key)) % 1440;

        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    public function withinHour(Event $event, ?string $key): Event
    {
        $fields = preg_split('/\s+/', trim($event->getExpression()));

        $legacyYear = count($fields) === 6 && $fields[5] === '*';

        if ((! $legacyYear && count($fields) !== 5) || ! preg_match('/^(?:[0-5]?[0-9])$/', $fields[0])) {
            throw new InvalidArgumentException('Set one fixed minute before calling minuteDistributed.');
        }

        $fields[0] = (string) $this->offset($event, 60, $key);

        return $event->cron(implode(' ', $fields));
    }

    public function interval(Event $event, int $minutes, ?string $key): Event
    {
        if ($minutes < 2 || $minutes > 60 || 60 % $minutes !== 0) {
            throw new InvalidArgumentException('The interval must divide 60 evenly and be between 2 and 60 minutes.');
        }

        $first = $this->offset($event, $minutes, $key);

        if ($minutes === 60) {
            return $event->hourlyAt($first);
        }

        return $event->hourlyAt(implode(',', range($first, 59, $minutes)));
    }

    private function minute(string $time): int
    {
        if (! preg_match('/\A([01][0-9]|2[0-3]):([0-5][0-9])\z/', $time, $parts)) {
            throw new InvalidArgumentException('Use HH:MM in 24-hour time. Only the end may be 24:00.');
        }

        return (int) $parts[1] * 60 + (int) $parts[2];
    }

    private function offset(Event $event, int $slots, ?string $key): int
    {
        $site = $this->config->get('schedule-spread.site_id');
        if ($site === null) {
            $host = parse_url((string) $this->config->get('app.url'), PHP_URL_HOST);
            $site = is_string($host) ? strtolower(rtrim($host, '.')) : '';
        }

        if (! is_string($site) || trim($site) === '') {
            throw new InvalidArgumentException('Set APP_URL with a hostname or configure schedule-spread.site_id.');
        }

        if ($key === null) {
            $key = $this->identity($event);
        }

        if (trim($key) === '') {
            throw new InvalidArgumentException('Name the event before spreading it or pass a non-empty key.');
        }

        // Keep this mapping stable across releases, including 32-bit PHP.
        $hash = hash('sha256', trim($site)."\0".trim($key));

        return (int) hexdec(substr($hash, 0, 7)) % $slots;
    }

    private function identity(Event $event): string
    {
        if ($event->command === null) {
            return (string) $event->description;
        }

        $command = $event->command;
        $prefix = Application::formatCommandString('');

        if (strncmp($command, $prefix, strlen($prefix)) === 0) {
            return substr($command, strlen($prefix));
        }

        return $command;
    }
}
