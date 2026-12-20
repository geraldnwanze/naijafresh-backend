<?php

namespace App\Console\Commands;

use App\Enums\ContributionPlanStatus;
use App\Models\ContributionInstallment;
use App\Models\ContributionPlan;
use App\Services\Notifications\ContributionNotifier;
use Illuminate\Console\Command;

class SendContributionRemindersCommand extends Command
{
    protected $signature = 'contributions:remind {--days=3 : How many days ahead counts as "due soon"}';

    protected $description = 'Remind customers of savings-plan installments that are due soon or overdue, once each, and warn staff when a pack is short';

    public function handle(ContributionNotifier $notifier): int
    {
        $soon = 0;
        $overdue = 0;

        $unpaid = fn () => ContributionInstallment::query()
            ->whereNull('paid_at')
            ->whereHas('plan', fn ($plan) => $plan->where('status', ContributionPlanStatus::Active->value))
            ->with('plan.user');

        // Only the installment that is next in line is chased; later ones are not due yet.
        $unpaid()
            ->whereNull('due_soon_notified_at')
            ->whereDate('due_on', '>=', today())
            ->whereDate('due_on', '<=', today()->addDays((int) $this->option('days')))
            ->each(function (ContributionInstallment $installment) use ($notifier, &$soon): void {
                $notifier->dueSoon($installment);
                $installment->forceFill(['due_soon_notified_at' => now()])->save();
                $soon++;
            });

        $unpaid()
            ->whereNull('overdue_notified_at')
            ->whereDate('due_on', '<', today())
            ->each(function (ContributionInstallment $installment) use ($notifier, &$overdue): void {
                $notifier->overdue($installment);
                $installment->forceFill(['overdue_notified_at' => now()])->save();
                $overdue++;
            });

        $short = $this->warnAboutShortPacks($notifier);

        $this->info("Reminded about {$soon} due soon and {$overdue} overdue installment(s); warned staff about {$short} short pack(s).");

        return self::SUCCESS;
    }

    /**
     * Stock is not held for a plan, so tell staff, once per plan, when a pack
     * is short while the customer is on their last two installments.
     */
    private function warnAboutShortPacks(ContributionNotifier $notifier): int
    {
        $warned = 0;

        ContributionPlan::query()
            ->where('status', ContributionPlanStatus::Active->value)
            ->whereNull('stock_alerted_at')
            ->with(['installments', 'product'])
            ->each(function (ContributionPlan $plan) use ($notifier, &$warned): void {
                $issue = $plan->fulfilmentIssue();

                if ($issue === null || $plan->installments->whereNull('paid_at')->count() > 2) {
                    return;
                }

                $notifier->stockShort($plan, $issue);
                $plan->forceFill(['stock_alerted_at' => now()])->save();
                $warned++;
            });

        return $warned;
    }
}
