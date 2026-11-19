<?php

namespace App\Modules\Social\Commands;

use App\Modules\Social\Adapters\SocialPublisherFactory;
use App\Modules\Social\Models\SocialAccount;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RefreshSocialTokensCommand extends Command
{
    protected $signature = 'social:refresh-tokens {--hours=72 : Hours threshold before expiration}';

    protected $description = 'Refresh social media access tokens nearing expiration (default within 72 hours)';

    public function handle(): int
    {
        $hours = (int)$this->option('hours');
        $threshold = Carbon::now()->addHours($hours);

        $this->info("Scanning social accounts with tokens expiring before {$threshold->toDateTimeString()}...");

        $accounts = SocialAccount::withoutGlobalScopes()
            ->where('connection_status', 'connected')
            ->whereHas('token', function ($q) use ($threshold) {
                $q->whereNotNull('token_expires_at')
                    ->where('token_expires_at', '<=', $threshold);
            })
            ->with(['platform', 'token'])
            ->get();

        $this->info("Found {$accounts->count()} account(s) needing token refresh.");

        $refreshedCount = 0;
        $failedCount = 0;

        foreach ($accounts as $account) {
            $platformCode = $account->platform?->code;
            if (!$platformCode) {
                continue;
            }

            $this->line("Refreshing token for account [{$account->account_name}] ({$platformCode})...");

            try {
                $adapter = SocialPublisherFactory::make($platformCode);
                $success = $adapter->refreshToken($account);

                if ($success) {
                    $refreshedCount++;
                    $this->info("  -> Successfully refreshed token for [{$account->account_name}].");
                } else {
                    $failedCount++;
                    $this->warn("  -> Failed to refresh token for [{$account->account_name}]. Marked as expired.");
                }
            } catch (\Exception $e) {
                $failedCount++;
                Log::error("Failed refreshing token for account {$account->id}: {$e->getMessage()}");
                $this->error("  -> Error: {$e->getMessage()}");
            }
        }

        $this->info("Token refresh summary: {$refreshedCount} refreshed, {$failedCount} failed.");

        return Command::SUCCESS;
    }
}
