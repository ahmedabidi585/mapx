<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class OrderMessageReceived extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Order $order,
        public readonly OrderMessage $orderMessage,
        public readonly User $sender,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('tokens.frontend_url', 'http://localhost:5173'), '/')."/orders/{$this->order->id}";

        return (new MailMessage)
            ->subject("New message on MAP X Order #{$this->order->id}")
            ->line("{$this->sender->name} sent a message regarding order #{$this->order->id}:")
            ->line($this->orderMessage->message)
            ->action('View Order Conversation', $url);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_message',
            'title' => "New message — Order #{$this->order->id}",
            'message' => "{$this->sender->name}: ".Str::limit($this->orderMessage->message, 120),
            'order_id' => $this->order->id,
            'sender_name' => $this->sender->name,
        ];
    }
}
