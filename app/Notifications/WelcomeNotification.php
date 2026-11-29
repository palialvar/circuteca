<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Envía la bienvenida sin bloquear la creación de la cuenta. */
class WelcomeNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** Conserva el destinatario original para no enviar el aviso a otro correo si cambia. */
    public function __construct(public string $email)
    {
        $this->locale('es');
    }

    /** Define las esperas, en segundos, antes de reintentar un envío fallido. */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** Selecciona el canal de correo. */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    /** Evita enviar correos a cuentas desactivadas o a una dirección modificada. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->is_active && $notifiable->email === $this->email;
    }

    /** Construye el correo de bienvenida en castellano. */
    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->view(['html' => 'emails.notification', 'text' => 'emails.notification-text'], [
                'emailLabel' => 'Tu comunidad lectora',
            ])
            ->subject('¡Te damos la bienvenida a Circuteca!')
            ->greeting('¡Hola, '.$notifiable->name.'!')
            ->line('Tu cuenta de Circuteca ya está lista.')
            ->line('Agregá tus libros, armá tu wishlist y compartí lecturas con las personas de tu círculo.')
            ->action('Ir a Tu Biblioteca', rtrim(config('frontend.url'), '/').'/biblioteca')
            ->salutation('El equipo de Circuteca');
    }
}
