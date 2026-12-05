<?php

namespace App\Domain\Notifications;

use App\Domain\Notifications\Contracts\EmailAlertChannelInterface;
use App\Domain\Notifications\Contracts\SmsChannelInterface;
use App\Enums\UserRole;
use App\Models\FollowUpCase;
use App\Models\InstituteSetting;
use App\Models\User;
use App\Notifications\FollowUpAlertNotification;
use Illuminate\Support\Facades\Notification;

final class FollowUpNotificationDispatcher
{
    public function __construct(
        private readonly SmsChannelInterface $smsChannel,
        private readonly EmailAlertChannelInterface $emailChannel,
    ) {}

    public function notifyCaseOpened(FollowUpCase $case): void
    {
        $case->loadMissing(['student', 'offering.subject', 'offering.batch', 'assignee']);
        $settings = InstituteSetting::current()->resolvedFollowupSettings();

        $offeringLabel = $case->offering !== null
            ? "{$case->offering->batch->label} ({$case->offering->subject->name})"
            : 'Academic Program';

        $message = "Absent alert: {$case->student->name} ({$case->student->student_code}) reached {$case->absent_count} absences in {$offeringLabel}.";

        if ($settings['in_app_notifications_enabled']) {
            $recipients = User::query()
                ->where('is_active', true)
                ->whereIn('role', [UserRole::FollowUpTeam->value, UserRole::CourseCoordinator->value])
                ->get();

            if ($case->assignee instanceof User && ! $recipients->contains('id', $case->assignee->id)) {
                $recipients->push($case->assignee);
            }

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new FollowUpAlertNotification($case, 'opened', $message));
            }
        }

        if ($settings['sms_enabled'] && $case->student->phone !== null && $case->student->phone !== '') {
            $this->smsChannel->send($case->student->phone, $message, ['case_id' => $case->id]);
        }

        if ($settings['email_enabled'] && $case->student->email !== null && $case->student->email !== '') {
            $this->emailChannel->send($case->student->email, 'Attendance Follow-Up Notice', $message, ['case_id' => $case->id]);
        }
    }

    public function notifyCaseAutoClosed(FollowUpCase $case): void
    {
        $case->loadMissing(['student', 'offering.subject', 'offering.batch', 'assignee']);
        $settings = InstituteSetting::current()->resolvedFollowupSettings();

        if (! $settings['in_app_notifications_enabled']) {
            return;
        }

        $message = "Auto-closed follow-up #{$case->id}: {$case->student->name} ({$case->student->student_code}) returned to class.";
        $recipients = User::query()
            ->where('is_active', true)
            ->whereIn('role', [UserRole::FollowUpTeam->value])
            ->get();

        if ($case->assignee instanceof User && ! $recipients->contains('id', $case->assignee->id)) {
            $recipients->push($case->assignee);
        }

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new FollowUpAlertNotification($case, 'auto_closed', $message));
        }
    }
}
