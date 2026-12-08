<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class LabelReprintUpdated extends Notification
{
    public function __construct(private string $url, private string $documentLabel, private bool $approved) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'url' => $this->url,
            'title' => $this->approved ? 'Etiqueta adicional autorizada' : 'Solicitud de etiqueta adicional',
            'message' => $this->documentLabel.($this->approved
                ? ' · Ya puedes imprimir una etiqueta adicional.'
                : ' · Pendiente de autorización sanitaria.'),
        ];
    }
}
