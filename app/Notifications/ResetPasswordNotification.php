<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;

/** Envía el enlace seguro del broker de Laravel en castellano y mediante una cola cifrada. */
class ResetPasswordNotification extends ResetPassword implements ShouldBeEncrypted, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** Conserva el correo que solicitó el enlace y el token generado por Laravel. */
    public function __construct(#[\SensitiveParameter] string $token, public string $email)
    {
        parent::__construct($token);
        $this->locale('es');
    }

    /** Define las esperas entre reintentos. */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** No envía enlaces usados, vencidos, reemplazados o destinados a un correo modificado. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->is_active && $notifiable->email === $this->email
            && Password::broker()->tokenExists($notifiable, $this->token);
    }

    /** Mantiene el enlace al frontend configurado y explica su vencimiento. */
    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->view(['html' => 'emails.notification', 'text' => 'emails.notification-text'], [
                'emailLabel' => 'Tu cuenta, siempre a mano',
            ])
            ->subject('Restablecé tu contraseña de Circuteca')
            ->greeting('¡Hola, '.$notifiable->name.'!')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', $this->resetUrl($notifiable))
            ->line('Este enlace vence a los '.$minutes.' minutos de haberlo solicitado y solo puede utilizarse una vez.')
            ->line('Si no solicitaste este cambio, podés ignorar este correo. Tu contraseña seguirá siendo la misma.')
            ->salutation('El equipo de Circuteca');
    }
}
