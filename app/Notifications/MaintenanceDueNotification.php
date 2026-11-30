<?php

namespace App\Notifications;

use App\Models\Extinguisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MaintenanceDueNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, array{label: string, date: string}>  $dueDates
     */
    public function __construct(
        public Extinguisher $extinguisher,
        public array $dueDates,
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
        $message = (new MailMessage)
            ->subject('Manutenção de extintor próxima do vencimento')
            ->greeting('Olá, '.$notifiable->name.'!')
            ->line('O extintor '.$this->extinguisher->serial_number.' possui uma data de manutenção próxima do vencimento.');

        foreach ($this->dueDates as $dueDate) {
            $message->line($dueDate['label'].': '.$dueDate['date']);
        }

        return $message->action('Acessar extintores', route('extinguishers.management'));
    }
}
