<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }

    /**
     * Pengujian registrasi pengguna baru dan inisialisasi company.
     */
    public function test_user_can_register_and_create_company(): void
    {
        $payload = [
            'name' => 'Ahmad Fauzi',
            'email' => 'fauzi@digitalagency.id',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'company_name' => 'Fauzi Digital Agency',
        ];

        $response = $this->postJson('/api/v1/auth/register', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Registrasi berhasil. Selamat datang di AwakAi!',
            ])
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email'],
                    'company' => ['id', 'name', 'slug'],
                    'token',
                ],
            ]);

        $this->assertDatabaseHas('users', ['email' => 'fauzi@digitalagency.id']);
        $this->assertDatabaseHas('companies', ['name' => 'Fauzi Digital Agency']);
    }

    /**
     * Pengujian login pengguna valid.
     */
    public function test_user_can_login_with_valid_credentials(): void
    {
        $company = Company::create([
            'id' => (string) Str::uuid(),
            'name' => 'PT Maju Digital',
            'slug' => 'pt-maju-digital',
            'status' => 'active',
        ]);

        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dimas Arya',
            'email' => 'dimas@majudigital.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'status' => 'active',
        ]);

        $user->companies()->attach($company->id, [
            'id' => (string) Str::uuid(),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'dimas@majudigital.com',
            'password' => 'SecretPass123!',
            'device_name' => 'Unit Test Runner',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Login berhasil.',
            ])
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email'],
                    'companies',
                    'token',
                ],
            ]);
    }

    /**
     * Pengujian login gagal dengan password salah.
     */
    public function test_user_cannot_login_with_invalid_password(): void
    {
        User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Dimas Arya',
            'email' => 'dimas@majudigital.com',
            'password_hash' => Hash::make('SecretPass123!'),
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'dimas@majudigital.com',
            'password' => 'WrongPassword',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'error_code' => 'ERR_VALIDATION_FAILED',
            ]);
    }
}
