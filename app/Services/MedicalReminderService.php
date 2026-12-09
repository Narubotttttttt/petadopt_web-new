<?php

namespace App\Services;

use App\Models\AdoptionApplication;
use App\Models\MedicalLog;
use Carbon\Carbon;

class MedicalReminderService
{
    /**
     * Exact day offsets before next_due_date that trigger milestone reminders.
     */
    public const TARGET_DAYS = [
        30 => 'in 1 month',
        7  => 'in 7 days',
        3  => 'in 3 days',
        0  => 'today',
    ];

    /**
     * Return matching milestone day offset (30, 7, 3, 0) for a log's next_due_date, or null.
     */
    public static function resolveMilestoneDays(MedicalLog $log, ?Carbon $today = null): ?int
    {
        if (! $log->next_due_date) {
            return null;
        }

        if ($log->is_external && $log->verification_status !== 'verified') {
            return null;
        }

        $baseDay = ($today ? $today->copy() : Carbon::today())->startOfDay();
        $dueDay = $log->next_due_date->copy()->startOfDay();
        $daysAhead = (int) $baseDay->diffInDays($dueDay, false);

        return array_key_exists($daysAhead, self::TARGET_DAYS) ? $daysAhead : null;
    }

    /**
     * Build notification title and body for a specific milestone day offset.
     *
     * @return array{title: string, body: string}
     */
    public static function buildMilestonePayload(MedicalLog $log, int $daysAhead): array
    {
        $pet = $log->pet;
        $petName = ($pet && ! empty($pet->name)) ? $pet->name : ('Pet no. ' . $log->pet_id);
        $category = ucfirst(str_replace('_', ' ', $log->category ?? 'healthcare'));
        $itemLabel = ! empty($log->vaccine_name) ? $log->vaccine_name : $category;
        $dueDateFormatted = $log->next_due_date->format('M d, Y');

        $isDeworming = ($log->category === 'deworming');
        $actionNoun = $isDeworming ? 'deworming dose' : 'booster';
        $advisoryType = $isDeworming ? 'Deworming Advisory' : 'Vaccination Advisory';

        if ($daysAhead === 0) {
            return [
                'title' => $isDeworming
                    ? "Deworming Due Today: {$petName}"
                    : "Vaccine Booster Due Today: {$petName}",
                'body' => "{$petName}'s {$itemLabel} {$actionNoun} is scheduled for today ({$dueDateFormatted}). Please consult your private veterinarian or visit CAWS.",
            ];
        }

        if ($daysAhead === 3) {
            return [
                'title' => $isDeworming
                    ? "Deworming Due in 3 Days: {$petName}"
                    : "Vaccine Booster Due in 3 Days: {$petName}",
                'body' => "Reminder: {$petName}'s {$itemLabel} {$actionNoun} is due on {$dueDateFormatted} (in 3 days). Remember to present your CAWS Pet Card during checkup.",
            ];
        }

        if ($daysAhead === 7) {
            return [
                'title' => $isDeworming
                    ? "Upcoming Deworming: {$petName}"
                    : "Upcoming Vaccine Booster: {$petName}",
                'body' => "Advisory: {$petName}'s {$itemLabel} {$actionNoun} is scheduled for {$dueDateFormatted} (in 1 week). Check your Pet Health Card for details.",
            ];
        }

        return [
            'title' => "{$advisoryType}: {$petName}",
            'body' => "Advisory: {$petName}'s {$itemLabel} {$actionNoun} will be due in 1 month ({$dueDateFormatted}). Plan ahead with your veterinarian.",
        ];
    }

    /**
     * Dispatch push notifications for a log's milestone day offset and return count sent.
     */
    public static function dispatchMilestoneReminder(MedicalLog $log, int $daysAhead, ?callable $onRecipient = null): int
    {
        if (! array_key_exists($daysAhead, self::TARGET_DAYS) || ! $log->next_due_date) {
            return 0;
        }

        if ($log->is_external && $log->verification_status !== 'verified') {
            return 0;
        }

        $log->loadMissing('pet');
        $payload = self::buildMilestonePayload($log, $daysAhead);
        $petName = ($log->pet && ! empty($log->pet->name)) ? $log->pet->name : ('Pet no. ' . $log->pet_id);
        $category = ucfirst(str_replace('_', ' ', $log->category ?? 'healthcare'));
        $dueDateFormatted = $log->next_due_date->format('M d, Y');
        $timeLabel = self::TARGET_DAYS[$daysAhead];

        $adopterEmails = AdoptionApplication::where('pet_id', $log->pet_id)
            ->whereIn('status', ['approved', 'under_review', 'pending'])
            ->pluck('applicant_email')
            ->filter()
            ->unique();

        $sentCount = 0;
        foreach ($adopterEmails as $email) {
            if ($onRecipient) {
                $onRecipient($email, $category, $petName, $dueDateFormatted, $timeLabel);
            }

            FirebaseNotificationService::sendToUser(
                $email,
                $payload['title'],
                $payload['body'],
                [
                    'type'         => 'vaccine_reminder',
                    'pet_id'       => (string) $log->pet_id,
                    'category'     => (string) $log->category,
                    'vaccine_name' => (string) ($log->vaccine_name ?? ''),
                    'due_date'     => $log->next_due_date->format('Y-m-d'),
                    'days_left'    => (string) $daysAhead,
                ]
            );

            $sentCount++;
        }

        return $sentCount;
    }

    /**
     * Immediately dispatch a milestone reminder if the log's next_due_date lands on 30, 7, 3, or 0 days from today.
     *
     * @return array{days: int, sent: int}|null
     */
    public static function dispatchMilestoneIfMatching(MedicalLog $log, ?Carbon $today = null): ?array
    {
        $daysAhead = self::resolveMilestoneDays($log, $today);
        if ($daysAhead === null) {
            return null;
        }

        $sent = self::dispatchMilestoneReminder($log, $daysAhead);

        return ['days' => $daysAhead, 'sent' => $sent];
    }
}
