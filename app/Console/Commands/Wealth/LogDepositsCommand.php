<?php

namespace App\Console\Commands\Wealth;

use App\Services\Wealth\DepositService;
use Illuminate\Console\Command;

class LogDepositsCommand extends Command
{
    protected $signature = 'wealth:log-deposits';

    protected $description = 'Log the regular monthly deposit of each account whose pay-in day has passed';

    public function handle(DepositService $deposits): int
    {
        $this->info("Logged {$deposits->syncAll()} deposit(s).");

        return self::SUCCESS;
    }
}
