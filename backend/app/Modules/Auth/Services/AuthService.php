<?php

namespace App\Modules\Auth\Services;

use App\Mail\PasswordResetMail;
use App\Modules\Auth\Models\LoginHistory;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Models\UsageQuota;
use App\Modules\RBAC\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /**
     * Daftarkan pengguna baru sekaligus perusahaan perdananya.
     */
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            // 1. Buat User
            $user = User::create([
                'name' => $data['name'],
                'email' => strtolower(trim($data['email'])),
                'password_hash' => Hash::make($data['password']),
                'status' => 'active',
            ]);

            // 2. Buat Company Perdana
            $companyName = $data['company_name'];
            $baseSlug = Str::slug($companyName);
            $slug = $baseSlug;
            $counter = 1;
            while (Company::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-" . $counter++;
            }

            $company = Company::create([
                'name' => $companyName,
                'slug' => $slug,
                'timezone' => $data['timezone'] ?? 'Asia/Jakarta',
                'default_language' => $data['default_language'] ?? 'id',
                'status' => 'active',
            ]);

            // 3. Kaitkan User ke Company sebagai Member Aktif
            $user->companies()->attach($company->id, [
                'id' => (string) Str::uuid(),
                'status' => 'active',
                'joined_at' => now(),
            ]);

            // 4. Tetapkan Peran COMPANY_OWNER ke Pengguna di Perusahaan Ini
            $ownerRole = Role::where('name', 'company_owner')->first();
            if ($ownerRole) {
                DB::table('user_roles')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $user->id,
                    'role_id' => $ownerRole->id,
                    'company_id' => $company->id,
                ]);
            }

            // 5. Inisialisasi Kuota Default (Free Tier)
            UsageQuota::create([
                'company_id' => $company->id,
                'used_brands' => 0,
                'used_social_accounts' => 0,
                'used_team_members' => 1,
                'used_storage_bytes' => 0,
                'used_monthly_posts' => 0,
                'reset_at' => now()->addMonth(),
            ]);

            // 6. Inisialisasi Kredit AI Awal = 0 (aktif setelah perusahaan menghubungkan AI Provider)
            DB::table('ai_credits')->insert([
                'id' => (string) Str::uuid(),
                'company_id' => $company->id,
                'credit_balance' => 0,
                'total_used_credits' => 0,
                'updated_at' => now(),
            ]);

            // 7. Terbitkan Sanctum Bearer Token & catat sesi aktif
            $newToken = $user->createToken('auth_token');
            $token = $newToken->plainTextToken;
            $tokenHash = $newToken->accessToken->token;

            UserSession::create([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'token_hash' => $tokenHash,
                'ip_address' => $data['ip_address'] ?? null,
                'user_agent' => $data['user_agent'] ?? 'Web Browser',
                'last_activity_at' => now(),
                'expires_at' => now()->addDays(30),
            ]);

            LoginHistory::create([
                'user_id' => $user->id,
                'ip_address' => $data['ip_address'] ?? null,
                'user_agent' => $data['user_agent'] ?? 'Web Browser',
                'status' => 'success',
                'attempted_at' => now(),
            ]);

            return [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar_url' => $user->avatar_url,
                    'is_super_admin' => $user->isSuperAdmin(),
                ],
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                    'role' => 'company_owner',
                    'role_display' => 'Company Owner',
                ],
                'token' => $token,
            ];
        });
    }

    /**
     * Otentikasi login pengguna.
     */
    public function login(string $email, string $password, string $deviceName, ?string $ip = null, ?string $userAgent = null): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = User::where('email', $normalizedEmail)->first();

        if (!$user || !Hash::check($password, $user->password_hash)) {
            // Catat kegagalan login
            if ($user) {
                LoginHistory::create([
                    'user_id' => $user->id,
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                    'status' => 'failed',
                    'failure_reason' => 'Invalid password',
                    'attempted_at' => now(),
                ]);
            }

            throw ValidationException::withMessages([
                'email' => ['Kredensial email atau kata sandi tidak cocok dengan data kami.'],
            ]);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages([
                'email' => ['Akun Anda berstatus non-aktif atau sedang ditangguhkan.'],
            ]);
        }

        // Catat login berhasil
        LoginHistory::create([
            'user_id' => $user->id,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'status' => 'success',
            'attempted_at' => now(),
        ]);

        // Terbitkan Sanctum Token & simpan token hash yang sinkron dengan personal_access_tokens
        $newToken = $user->createToken($deviceName ?: 'web_browser');
        $token = $newToken->plainTextToken;

        // Catat Sesi Aktif
        UserSession::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'token_hash' => $newToken->accessToken->token,
            'ip_address' => $ip,
            'user_agent' => $userAgent ?: $deviceName,
            'last_activity_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);

        // Ambil daftar perusahaan tempat user terdaftar beserta perannya
        $companies = $this->getUserCompanies($user);

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar_url' => $user->avatar_url,
                'is_super_admin' => $user->isSuperAdmin(),
            ],
            'companies' => $companies,
            'token' => $token,
        ];
    }

    /**
     * Beralih ke workspace perusahaan tertentu.
     */
    public function switchWorkspace(User $user, string $companyId): array
    {
        $company = $user->companies()
            ->where('companies.id', $companyId)
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active')
            ->first();

        if (!$company && !$user->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'company_id' => ['Anda tidak memiliki akses ke perusahaan ini.'],
            ]);
        }

        if ($user->isSuperAdmin() && !$company) {
            $company = Company::findOrFail($companyId);
        }

        // Ambil peran user di perusahaan ini
        $role = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $user->id)
            ->where('user_roles.company_id', $company->id)
            ->select('roles.name', 'roles.display_name', 'roles.id as role_id')
            ->first();

        // Ambil permission
        $permissions = [];
        if ($user->isSuperAdmin()) {
            $permissions = ['*'];
        } elseif ($role) {
            $permissions = DB::table('role_permissions')
                ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
                ->where('role_permissions.role_id', $role->role_id)
                ->pluck('permissions.name')
                ->toArray();
        }

        return [
            'active_company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'logo_url' => $company->logo_url,
                'timezone' => $company->timezone,
                'role' => $role?->name ?? 'viewer',
                'role_display' => $role?->display_name ?? 'Viewer',
                'permissions' => $permissions,
            ],
        ];
    }

    /**
     * Minta kode atau tautan reset password.
     */
    public function forgotPassword(string $email): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = User::where('email', $normalizedEmail)->first();

        if (!$user) {
            // Tetap berikan respon generik untuk mencegah user enumeration
            return [
                'message' => 'Jika email Anda terdaftar, kami telah mengirimkan instruksi pemulihan kata sandi.',
                'reset_token' => null,
            ];
        }

        $resetToken = Str::random(32);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $normalizedEmail],
            [
                'token' => Hash::make($resetToken),
                'created_at' => now(),
            ]
        );

        $frontendUrl = rtrim(config('app.frontend_url', 'http://localhost:3000'), '/');
        $resetUrl = "{$frontendUrl}/?reset_token=" . urlencode($resetToken) . '&email=' . urlencode($normalizedEmail);
        try {
            Mail::to($normalizedEmail)->send(new PasswordResetMail($user->name, $resetToken, $resetUrl));
        } catch (\Throwable $e) {
            Log::warning("Password reset mail dispatch skipped/failed for {$normalizedEmail}: {$e->getMessage()}");
        }

        return [
            'message' => 'Instruksi pemulihan kata sandi telah dikirim ke email Anda.',
            'reset_token' => app()->environment('local', 'testing') ? $resetToken : null,
        ];
    }

    /**
     * Reset kata sandi dengan token valid.
     */
    public function resetPassword(string $email, string $token, string $newPassword): bool
    {
        $normalizedEmail = strtolower(trim($email));
        $record = DB::table('password_reset_tokens')->where('email', $normalizedEmail)->first();

        $isExpired = !$record || !$record->created_at || \Carbon\Carbon::parse($record->created_at)->addMinutes(60)->isPast();

        if ($isExpired || !Hash::check($token, $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['Token reset kata sandi tidak valid atau telah kedaluwarsa.'],
            ]);
        }

        $user = User::where('email', $normalizedEmail)->firstOrFail();
        $user->password_hash = Hash::make($newPassword);
        $user->save();

        // Hapus token setelah digunakan
        DB::table('password_reset_tokens')->where('email', $normalizedEmail)->delete();

        // Revoke seluruh token aktif untuk keamanan
        $user->tokens()->delete();
        UserSession::where('user_id', $user->id)->delete();

        return true;
    }

    /**
     * Dapatkan daftar sesi aktif pengguna.
     */
    public function getUserSessions(string $userId)
    {
        return UserSession::where('user_id', $userId)
            ->orderBy('last_activity_at', 'desc')
            ->get();
    }

    /**
     * Cabut satu sesi aktif spesifik sekaligus token Sanctum terkait.
     */
    public function revokeSession(string $userId, string $sessionId): bool
    {
        $session = UserSession::where('user_id', $userId)->where('id', $sessionId)->first();
        if ($session) {
            DB::table('personal_access_tokens')
                ->where('tokenable_id', $userId)
                ->where('token', $session->token_hash)
                ->delete();
            $session->delete();
            return true;
        }
        return false;
    }

    /**
     * Ambil daftar perusahaan aktif milik user beserta peran di masing-masing perusahaan.
     */
    public function getUserCompanies(User $user)
    {
        if ($user->isSuperAdmin()) {
            return Company::where('status', 'active')
                ->orderBy('created_at', 'asc')
                ->limit(25)
                ->get()
                ->map(function ($company) {
                    return [
                        'id' => $company->id,
                        'name' => $company->name,
                        'slug' => $company->slug,
                        'logo_url' => $company->logo_url,
                        'timezone' => $company->timezone,
                        'role' => 'super_admin',
                        'role_display' => 'Super Admin',
                        'permissions' => ['*'],
                    ];
                });
        }

        return $user->companies()
            ->where('companies.status', 'active')
            ->wherePivot('status', 'active')
            ->get()
            ->map(function ($company) use ($user) {
                $role = DB::table('user_roles')
                    ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                    ->where('user_roles.user_id', $user->id)
                    ->where('user_roles.company_id', $company->id)
                    ->select('roles.name', 'roles.display_name', 'roles.id as role_id')
                    ->first();

                $permissions = [];
                if ($role) {
                    $permissions = DB::table('role_permissions')
                        ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
                        ->where('role_permissions.role_id', $role->role_id)
                        ->pluck('permissions.name')
                        ->toArray();
                }

                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                    'logo_url' => $company->logo_url,
                    'timezone' => $company->timezone,
                    'role' => $role?->name ?? 'viewer',
                    'role_display' => $role?->display_name ?? 'Viewer',
                    'permissions' => $permissions,
                ];
            });
    }

    /**
     * Dapatkan riwayat login pengguna terakhir.
     */
    public function getLoginHistory(string $userId)
    {
        return LoginHistory::where('user_id', $userId)
            ->orderBy('attempted_at', 'desc')
            ->limit(20)
            ->get();
    }

    /**
     * Perbarui data profil pengguna (nama, avatar, kata sandi).
     */
    public function updateProfile(User $user, array $data): User
    {
        if (!empty($data['name'])) {
            $user->name = trim($data['name']);
        }

        if (array_key_exists('avatar_url', $data)) {
            $user->avatar_url = $data['avatar_url'];
        }

        if (!empty($data['new_password'])) {
            if (empty($data['current_password']) || !Hash::check($data['current_password'], $user->password_hash)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Kata sandi saat ini wajib diisi dan harus cocok.'],
                ]);
            }
            $user->password_hash = Hash::make($data['new_password']);
        }

        $user->save();
        return $user;
    }
}
