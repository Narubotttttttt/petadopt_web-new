<?php

namespace App\Console\Commands;

use App\Models\MedicalLog;
use App\Services\MedicalReminderService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendMedicalRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reminders:send';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send automated push notifications for upcoming vaccination and deworming due dates (30 days, 7 days, 3 days, and today)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Checking medical logs for scheduled reminders...');

        $today = Carbon::today();
        $sentCount = 0;

        foreach (MedicalReminderService::TARGET_DAYS as $daysAhead => $timeLabel) {
            $targetDate = $today->copy()->addDays($daysAhead)->format('Y-m-d');

            $logs = MedicalLog::with('pet')
                ->where(function ($q) {
                    $q->where('is_external', false)
                      ->orWhere('verification_status', 'verified');
                })
                ->whereDate('next_due_date', $targetDate)
                ->get();

            foreach ($logs as $log) {
                $sentCount += MedicalReminderService::dispatchMilestoneReminder(
                    $log,
                    $daysAhead,
                    function (string $email, string $category, string $petName, string $dueDateFormatted, string $label) {
                        $this->line("Dispatching {$category} notification to {$email} for {$petName} (Due: {$dueDateFormatted}, {$label})");
                    }
                );
            }
        }

        $this->info("Completed. Dispatched {$sentCount} healthcare push reminder(s).");

        return Command::SUCCESS;
    }
}
