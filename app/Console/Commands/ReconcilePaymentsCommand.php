<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentReconciler;
use Illuminate\Console\Command;

class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Ask Paystack about unfinished card payments and confirm the ones that were paid';

    public function handle(PaymentReconciler $reconciler): int
    {
        $result = $reconciler->reconcile();

        $this->components->info(sprintf(
            'Checked %d card payment(s): %d now paid, %d could not be checked.',
            $result['checked'],
            $result['paid'],
            $result['failed_to_check'],
        ));

        return self::SUCCESS;
    }
}
