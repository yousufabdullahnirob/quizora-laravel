<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * In-app notifications, optionally emailed. The browser polls for new ones.
 */
class Notifier
{
    /**
     * @param  int|iterable<int>  $userIds
     */
    public function send(int|iterable $userIds, string $title, string $type = 'info', string $body = '', ?string $link = null, bool $email = false): void
    {
        $ids = collect(is_int($userIds) ? [$userIds] : $userIds)->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty() || $title === '') {
            return;
        }

        $now = now();
        AppNotification::query()->insert($ids->map(fn (int $id): array => [
            'user_id' => $id,
            'type' => $type,
            'title' => mb_substr($title, 0, 200),
            'body' => mb_substr($body, 0, 500),
            'link' => $link,
            'is_read' => false,
            'created_at' => $now,
        ])->all());

        if ($email && ! in_array(config('mail.default'), ['log', 'null'], true)) {
            foreach (User::query()->whereIn('id', $ids)->where('is_blocked', false)->pluck('email') as $address) {
                $this->mail($address, $title, $body, $link);
            }
        }
    }

    public function mail(string $address, string $title, string $body, ?string $link = null): void
    {
        try {
            Mail::send('emails.notice', ['title' => $title, 'body' => $body, 'link' => $link ? url($link) : null], function ($message) use ($address, $title): void {
                $message->to($address)->subject($title);
            });
        } catch (Throwable $e) {
            Log::warning('Could not send email: '.$e->getMessage());
        }
    }
}
