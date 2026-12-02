<?php

namespace App\Modules\Automation\Commands;

use App\Modules\Automation\Models\Automation;
use App\Modules\Automation\Services\AutomationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

class DispatchAutomationsCommand extends Command
{
    protected $signature = 'automations:dispatch';
    protected $description = 'Evaluates active autonomous AI automations and dispatches due pipeline executions';

    public function handle(AutomationService $automationService): int
    {
        $due = Automation::withoutGlobalScopes()
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', Carbon::now());
            })
            ->get();

        $dispatched = 0;
        foreach ($due as $automation) {
            try {
                App::instance('current_company_id', $automation->company_id);
                $windowKey = Carbon::now()->format('YmdHi');
                $automationService->triggerNow($automation->company_id, $automation->id, $windowKey);
                $dispatched++;
            } catch (\Throwable $e) {
                Log::warning('DispatchAutomationsCommand skipped automation', [
                    'automation_id' => $automation->id,
                    'reason' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Dispatched {$dispatched} autonomous automation(s).");
        return self::SUCCESS;
    }
}
