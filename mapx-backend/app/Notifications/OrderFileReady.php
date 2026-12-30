<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderFileReady extends Notification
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
        $url = rtrim((string) config('tokens.frontend_url', 'http://localhost:5173'), '/')."/orders/{$this->order->id}";
        $mail = (new MailMessage)
            ->subject("MAP X Order #{$this->order->id} — Your Processed ECU File Is Ready")
            ->line("Great news! Your processed ECU file for order #{$this->order->id} is ready to download.")
            ->line('File: '.($this->order->result_filename ?? 'processed-ecu-file'))
            ->line('Status: COMPLETED');

        if ($this->order->vehicle_info) {
            $mail->line('Vehicle: '.$this->order->vehicle_info);
        }

        if ($this->order->ecu_type) {
            $mail->line('ECU: '.$this->order->ecu_type);
        }

        if ($this->order->completion_notes) {
            $mail->line('Completion notes: '.$this->order->completion_notes);
        }

        return $mail->action('Download Processed File', $url);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_file_ready',
            'title' => "Order #{$this->order->id} — File ready",
            'message' => 'Your processed ECU file ('.($this->order->result_filename ?? 'result').') is ready for download.',
            'order_id' => $this->order->id,
            'status' => $this->order->status->value,
            'result_filename' => $this->order->result_filename,
        ];
    }
}
