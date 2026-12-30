<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderStatusChanged extends Notification
{
    use Queueable;

    public function __construct(public readonly Order $order, public readonly string $previousStatus) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MAP X Order #'.$this->order->id.' — '.$this->order->status->value)
            ->line("Your order #{$this->order->id} is now {$this->order->status->value}.")
            ->line($this->order->rejection_reason ? 'Reason: '.$this->order->rejection_reason : '');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_status_changed',
            'title' => 'Order #'.$this->order->id.' — '.$this->order->status->value,
            'message' => "Your order status changed from {$this->previousStatus} to {$this->order->status->value}.",
            'order_id' => $this->order->id,
            'status' => $this->order->status->value,
        ];
    }
}
