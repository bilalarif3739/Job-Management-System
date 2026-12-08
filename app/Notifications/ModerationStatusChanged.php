<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class ModerationStatusChanged extends Notification
{
    public function __construct(
        private readonly string $event,
        private readonly string $subjectType,
        private readonly int $subjectId,
        private readonly string $subjectName,
        private readonly string $status,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
            'subject_name' => $this->subjectName,
            'status' => $this->status,
            'message' => $this->subjectType.' "'.$this->subjectName.'" status changed to '.$this->status.'.',
        ];
    }
}
