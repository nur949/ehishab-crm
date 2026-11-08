<?php

namespace App\Notifications;

use App\Models\Deal;
use Illuminate\Notifications\Notification;

/**
 * Something about an install for one person, kept in their account
 * (bell in the top bar, /notifications). Kinds: held (no sale yet), offered, assigned,
 * accepted, declined, withdrawn, removed, reviewed, pay_supplier, sale, status, payment, push_on.
 */
class InstallNotice extends Notification
{
    public function __construct(
        private readonly string $kind,
        private readonly ?Deal $deal,
        private readonly string $title,
        private readonly ?string $body = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'deal_id' => $this->deal?->id,
            'reference' => $this->deal?->reference,
            'title' => $this->title,
            'body' => $this->body,
        ];
    }
}
