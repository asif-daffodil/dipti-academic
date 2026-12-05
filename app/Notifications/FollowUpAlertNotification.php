<?php

namespace App\Notifications;

use App\Models\FollowUpCase;
use Illuminate\Notifications\Notification;

class FollowUpAlertNotification extends Notification
{
    public function __construct(
        private readonly FollowUpCase $case,
        private readonly string $event,
        private readonly string $message,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->case->loadMissing(['student', 'offering.subject', 'offering.batch']);

        return [
            'case_id' => $this->case->id,
            'event' => $this->event,
            'student_id' => $this->case->student_id,
            'student_code' => $this->case->student->student_code,
            'student_name' => $this->case->student->name,
            'offering_label' => $this->case->offering !== null
                ? "{$this->case->offering->batch->label} — {$this->case->offering->subject->name}"
                : null,
            'absent_count' => $this->case->absent_count,
            'message' => $this->message,
            'url' => "/follow-ups/{$this->case->id}",
        ];
    }
}
