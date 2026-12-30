<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewOrderNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New MAP X order #'.$this->order->id.' — tokens reserved')
            ->line("Customer {$this->order->user->name} placed order #{$this->order->id}.")
            ->line('Service: '.($this->order->service?->name ?? $this->order->customQuotation?->service_name ?? 'Custom'))
            ->line('Reserved tokens: '.$this->order->reserved_tokens);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'new_order',
            'title' => 'New order #'.$this->order->id,
            'message' => "Order #{$this->order->id} placed; {$this->order->reserved_tokens} tokens reserved.",
            'order_id' => $this->order->id,
        ];
    }
}
