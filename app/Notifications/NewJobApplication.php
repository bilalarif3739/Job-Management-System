<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewJobApplication extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $applicationId,
        private readonly int $jobId,
        private readonly string $jobTitle,
        private readonly string $candidateName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => 'new_job_application',
            'application_id' => $this->applicationId,
            'job_id' => $this->jobId,
            'job_title' => $this->jobTitle,
            'candidate_name' => $this->candidateName,
            'message' => $this->candidateName.' applied to '.$this->jobTitle.'.',
        ];
    }
}
