<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InformationRequested extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Order $order,
        public readonly string $message,
        public readonly User $requestedBy,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Additional information requested — MAP X Order #'.$this->order->id)
            ->line($this->requestedBy->name.' requested additional information:')
            ->line($this->message);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'information_requested',
            'title' => 'Information requested — Order #'.$this->order->id,
            'message' => $this->message,
            'order_id' => $this->order->id,
            'requested_by' => $this->requestedBy->name,
        ];
    }
}
