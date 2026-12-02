<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ApplicationStatusChanged extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $applicationId,
        private readonly int $jobId,
        private readonly string $jobTitle,
        private readonly string $status,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => 'application_status_changed',
            'application_id' => $this->applicationId,
            'job_id' => $this->jobId,
            'job_title' => $this->jobTitle,
            'status' => $this->status,
            'message' => 'Your application status for '.$this->jobTitle.' is now '.$this->status.'.',
        ];
    }
}
