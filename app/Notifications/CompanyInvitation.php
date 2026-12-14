<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyInvitation extends Notification
{
    public function __construct(public string $companyName, public string $role) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $roles = ['admin' => 'Administrador', 'manager' => 'Encargado', 'operator' => 'Operador', 'viewer' => 'Consulta'];

        return (new MailMessage)
            ->subject('Invitación a una empresa en Gestiondesa')
            ->line('Te invitaron a unirte a '.$this->companyName.' con el rol '.($roles[$this->role] ?? $this->role).'.')
            ->line('Ingresá o registrate con este correo y verificalo para aceptar la invitación desde el panel.')
            ->line('La invitación vence a los 7 días.')
            ->action('Abrir Gestiondesa', url('/dashboard'));
    }
}
