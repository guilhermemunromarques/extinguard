<?php

namespace App\Notifications;

use App\Models\Inspection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InspectionChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Inspection $inspection,
        public string $event,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Atualização de inspeção')
            ->greeting('Olá, '.$notifiable->name.'!')
            ->line('Uma inspeção foi '.$this->event.'.')
            ->line('Extintor: '.$this->inspection->extinguisher?->serial_number)
            ->line('Data: '.$this->inspection->inspection_date?->format('d-m-Y'))
            ->action('Acessar inspeções', route('inspections.index'));
    }
}
