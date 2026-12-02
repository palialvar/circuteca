<?php

namespace App\Notifications;

use App\Models\BookRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Avisa al propietario de una nueva solicitud de préstamo o regalo. */
class BookRequestReceivedNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** Guarda el identificador; la información se consulta nuevamente al procesar la cola. */
    public function __construct(public int $requestId)
    {
        $this->locale('es');
    }

    /** Define las esperas entre reintentos de correo. */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** Selecciona el canal de correo. */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    /** Omite solicitudes ya resueltas, eliminadas o pertenecientes a cuentas desactivadas. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->is_active && BookRequest::whereKey($this->requestId)
            ->where('owner_id', $notifiable->id)->where('status', 'pending')
            ->whereHas('requester', fn ($query) => $query->where('is_active', true))
            ->exists();
    }

    /** Muestra el libro y el solicitante, con acceso a la gestión dentro de la aplicación. */
    public function toMail(User $notifiable): MailMessage
    {
        $request = BookRequest::with(['requester', 'libraryItem.book'])->findOrFail($this->requestId);
        $type = $request->type === 'loan' ? 'préstamo' : 'regalo';

        return (new MailMessage)
            ->view(['html' => 'emails.notification', 'text' => 'emails.notification-text'], [
                'emailLabel' => 'Una nueva lectura compartida',
            ])
            ->subject('Recibiste una solicitud de '.$type.' en Circuteca')
            ->greeting('¡Hola, '.$notifiable->name.'!')
            ->line($request->requester->name.' te solicitó «'.$request->libraryItem->book->title.'» como '.$type.'.')
            ->line('Entrá a Tu Círculo para revisar la solicitud y aceptarla o rechazarla.')
            ->line($request->type === 'gift'
                ? 'El ejemplar ya está reservado para esta solicitud. Podés aceptarla para coordinar la entrega o rechazarla para volver a ofrecerlo.'
                : 'Recibir este aviso no reserva el ejemplar: la reserva se realiza cuando aceptás la solicitud.')
            ->action('Ver solicitud', rtrim(config('frontend.url'), '/').'/circulo')
            ->salutation('El equipo de Circuteca');
    }
}
