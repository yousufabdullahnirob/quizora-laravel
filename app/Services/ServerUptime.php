<?php

namespace App\Services;

use App\Models\Attempt;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tells a student's lost connection apart from our own downtime. Every web request, and a probe run by the
 * scheduler, leaves a "pulse". A gap in the pulse means the server was unavailable: nobody is cancelled for
 * it, and running exams get the lost time back.
 */
class ServerUptime
{
    public const PULSE = 'quizora.server_pulse';

    private const RECOVERED = 'quizora.server_recovered_at';

    private const MONITOR = 'quizora.monitor_seen';

    /**
     * Called whenever the web app is serving.
     */
    public function beat(): void
    {
        $now = now()->getTimestamp();
        $last = Cache::get(self::PULSE);
        if ($last === null) {
            Cache::forever(self::RECOVERED, $now);
            Cache::forever(self::PULSE, $now);

            return;
        }
        if ($now - $last <= $this->allowedGap()) {
            if ($now !== $last) {
                Cache::forever(self::PULSE, $now);
            }

            return;
        }
        // Only one request may hand back the lost time.
        Cache::lock('quizora.recovery', 10)->get(function () use ($now): void {
            $last = (int) Cache::get(self::PULSE);
            if ($now - $last <= $this->allowedGap()) {
                return;
            }
            $this->returnLostTime($this->at($last), $now - $last);
            Cache::forever(self::RECOVERED, $now);
            Cache::forever(self::PULSE, $now);
        });
    }

    public function isDown(): bool
    {
        $last = Cache::get(self::PULSE);

        return $last === null || now()->getTimestamp() - $last > $this->allowedGap();
    }

    /**
     * When the server last came back; silence before this moment is not held against anyone.
     */
    public function recoveredAt(): ?CarbonInterface
    {
        $time = Cache::get(self::RECOVERED);

        return $time === null ? null : $this->at($time);
    }

    /**
     * Run every few seconds by the scheduler, so downtime is noticed even when only one student is online.
     */
    public function probe(): bool
    {
        try {
            $up = Http::timeout(3)->get((string) config('quizora.health_url'))->successful();
        } catch (Throwable) {
            $up = false;
        }
        if ($up) {
            $this->beat();
            Cache::forever(self::MONITOR, now()->getTimestamp());
        }

        return $up;
    }

    public function monitorRunning(): bool
    {
        return now()->getTimestamp() - (int) Cache::get(self::MONITOR, 0) <= 30;
    }

    private function returnLostTime(CarbonInterface $downSince, int $seconds): void
    {
        Attempt::query()->where('status', 'in_progress')->where('deadline_at', '>', $downSince)->get()
            ->each(fn (Attempt $a) => $a->update(['deadline_at' => $a->deadline_at->copy()->addSeconds($seconds)]));
    }

    private function allowedGap(): int
    {
        return (int) config('quizora.outage_after_seconds');
    }

    private function at(int $timestamp): CarbonInterface
    {
        return Carbon::createFromTimestamp($timestamp, config('app.timezone'));
    }
}
