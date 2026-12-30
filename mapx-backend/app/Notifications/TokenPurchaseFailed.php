<?php

namespace App\Notifications;

use App\Models\TokenPurchase;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TokenPurchaseFailed extends Notification
{
    use Queueable;

    public function __construct(public readonly TokenPurchase $purchase) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MAP X Token payment failed')
            ->line('Your payment for '.$this->purchase->package->name.' could not be confirmed.')
            ->line('Reason: '.($this->purchase->failure_reason ?? 'Payment declined by provider.'))
            ->line('No tokens were added to your wallet.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'token_purchase_failed',
            'title' => 'Payment failed',
            'message' => 'Your token package payment was not successful. No tokens were credited.',
            'purchase_id' => $this->purchase->id,
        ];
    }
}
