<?php

namespace App\Notifications;

use App\Models\TokenPurchase;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TokensCredited extends Notification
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
            ->subject('MAP X Tokens credited — '.$this->purchase->total_tokens.' tokens')
            ->line('Your payment of '.$this->purchase->amount.' '.$this->purchase->currency.' has been confirmed.')
            ->line($this->purchase->total_tokens.' MAP X Tokens have been added to your wallet.')
            ->line('Thank you for using MAP X.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'tokens_credited',
            'title' => 'Tokens credited',
            'message' => "{$this->purchase->total_tokens} MAP X Tokens credited to your wallet.",
            'purchase_id' => $this->purchase->id,
            'invoice_number' => $this->purchase->invoice?->invoice_number,
        ];
    }
}
