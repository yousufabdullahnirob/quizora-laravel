<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Formatting helpers shared by the Blade views (registered as the `H` alias).
 */
class H
{
    public const CLASS_COLORS = ['violet', 'blue', 'pink', 'teal', 'amber', 'emerald'];

    public static function date(?CarbonInterface $date): string
    {
        return $date ? $date->format('j M Y, g:i a') : '—';
    }

    public static function day(?CarbonInterface $date): string
    {
        return $date ? $date->format('D, j M Y') : '—';
    }

    public static function time(?CarbonInterface $date): string
    {
        return $date ? $date->format('g:i a') : '—';
    }

    public static function inputDate(?CarbonInterface $date): string
    {
        return $date ? $date->format('Y-m-d\TH:i') : '';
    }

    public static function iso(?CarbonInterface $date): string
    {
        return $date ? $date->toIso8601String() : '';
    }

    public static function ago(?CarbonInterface $date): string
    {
        if (! $date) {
            return '';
        }

        return $date->diffInSeconds(now(), true) < 45 ? 'just now' : $date->diffForHumans();
    }

    public static function duration(int|float|null $seconds): string
    {
        if ($seconds === null || $seconds < 0) {
            return '—';
        }
        $seconds = (int) round($seconds);
        [$h, $m, $s] = [intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60];
        if ($h) {
            return "{$h}h {$m}m";
        }

        return $m ? "{$m}m {$s}s" : "{$s}s";
    }

    public static function score(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return (string) round((float) $value, 2);
    }

    public static function pct(int|float|string|null $score, int|float|string|null $max): int
    {
        return (float) $max > 0 ? (int) round((float) $score / (float) $max * 100) : 0;
    }

    public static function tone(int|float $percent): string
    {
        return $percent >= 80 ? 'good' : ($percent >= 50 ? 'mid' : 'bad');
    }

    public static function initials(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2)));

        return $initials === '' ? '?' : mb_strtoupper($initials);
    }

    public static function avatarUrl(?User $user): ?string
    {
        return $user?->avatar ? asset('uploads/avatars/'.$user->avatar) : null;
    }
}
