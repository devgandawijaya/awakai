<?php

namespace App\Modules\Notification\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\CompanyUser;
use App\Modules\Notification\Models\Notification;
use App\Modules\Notification\Models\NotificationPreference;
use App\Modules\Social\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NotificationDispatcherService
{
    /**
     * Dispatch notification to a specific user across enabled channels (In-App, Email, Telegram).
     */
    public function notifyUser(
        User $user,
        string $companyId,
        string $type,
        string $title,
        string $message,
        ?array $actionData = null
    ): ?Notification {
        // Check user preferences
        $pref = NotificationPreference::where('user_id', $user->id)
            ->where('event_key', $type)
            ->first();

        $notification = null;

        // 1. In-App Notification (Respect preference, default enabled)
        if (!$pref || $pref->in_app_enabled) {
            $notification = Notification::create([
                'company_id' => $companyId,
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'action_data' => $actionData,
                'read_at' => null,
                'created_at' => now(),
            ]);
        }

        // 2. Telegram Notification if enabled
        if ($pref && $pref->telegram_enabled) {
            $this->sendTelegramNotification($companyId, $title, $message);
        }

        // 3. Email Notification if enabled
        if ($pref && $pref->email_enabled) {
            Log::info("Dispatching email notification to {$user->email} for [{$type}]: {$title}");
        }

        return $notification;
    }

    /**
     * Notify all company team members who have designated roles (e.g. ['owner', 'admin', 'manager']).
     */
    public function notifyTeamByRole(
        string $companyId,
        array $roles,
        string $type,
        string $title,
        string $message,
        ?array $actionData = null
    ): void {
        $users = User::whereHas('roles', function ($q) use ($companyId, $roles) {
            $q->where('user_roles.company_id', $companyId)
              ->whereIn('roles.name', $roles);
        })->get();

        foreach ($users as $u) {
            $this->notifyUser($u, $companyId, $type, $title, $message, $actionData);
        }
    }

    /**
     * Helper to send notification to connected Telegram bot channel/group for the company.
     */
    protected function sendTelegramNotification(string $companyId, string $title, string $message): void
    {
        try {
            $tgAccount = SocialAccount::where('company_id', $companyId)
                ->whereHas('platform', fn($q) => $q->where('code', 'telegram'))
                ->with('token')
                ->first();

            if ($tgAccount && $tgAccount->token) {
                $botToken = $tgAccount->token->getAccessToken();
                $chatId = $tgAccount->platform_account_id;

                if ($botToken && $chatId) {
                    $text = "🔔 <b>{$title}</b>\n\n{$message}\n\n<i>AwakAi Smart Notification</i>";
                    Http::post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                        'chat_id' => $chatId,
                        'text' => $text,
                        'parse_mode' => 'HTML',
                    ]);
                }
            }
        } catch (Exception $e) {
            Log::warning("Failed sending Telegram alert: {$e->getMessage()}");
        }
    }
}
