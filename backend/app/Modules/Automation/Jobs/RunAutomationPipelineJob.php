<?php

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Models\AutomationExecution;
use App\Modules\Automation\Services\AutomationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

class RunAutomationPipelineJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(
        public string $executionId,
        public string $companyId
    ) {
        $this->onQueue('ai-automation');
    }

    public function handle(AutomationService $automationService): void
    {
        App::instance('current_company_id', $this->companyId);

        $lock = Cache::lock("automation_exec:{$this->executionId}", 300);
        if (!$lock->get()) {
            return;
        }

        try {
            $execution = AutomationExecution::withoutGlobalScopes()
                ->where('company_id', $this->companyId)
                ->findOrFail($this->executionId);

            if (in_array($execution->status, ['cancelled', 'published', 'awaiting_approval', 'skipped_duplicate'], true)) {
                return;
            }

            $automationService->executePipeline($execution);
        } finally {
            $lock->release();
        }
    }
}
