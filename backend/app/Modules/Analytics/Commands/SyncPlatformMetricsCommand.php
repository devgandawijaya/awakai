<?php

namespace App\Modules\Analytics\Commands;

use App\Modules\Analytics\Services\MetricsSyncService;
use Illuminate\Console\Command;

class SyncPlatformMetricsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'analytics:sync-metrics {--company= : Target specific company UUID}';

    /**
     * The console command description.
     */
    protected $description = 'Sinkronisasi metrik performa postingan dari platform media sosial resmi (Meta, YouTube, TikTok, LinkedIn, Telegram)';

    /**
     * Execute the console command.
     */
    public function handle(MetricsSyncService $service): int
    {
        $this->info('Memulai sinkronisasi metrik platform resmi...');

        $companyId = $this->option('company');

        $result = $service->syncRecentPosts($companyId);

        $this->info("Sinkronisasi selesai: {$result['synced_count']} berhasil, {$result['failed_count']} gagal.");

        if (!empty($result['errors'])) {
            foreach ($result['errors'] as $err) {
                $this->warn("Post {$err['platform_post_id']}: {$err['error']}");
            }
        }

        return Command::SUCCESS;
    }
}
