<?php

namespace Tests\Feature;

use App\Modules\AI\Adapters\AIProviderFactory;
use App\Modules\AI\Adapters\AnthropicClaudeAdapter;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\Models\AiAgent;
use App\Modules\AI\Models\CompanyAiProvider;
use App\Modules\Auth\Models\User;
use App\Modules\Company\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AIProviderAndAgentTest extends TestCase
{
    use RefreshDatabase;

    protected Company $companyA;
    protected Company $companyB;
    protected User $userA;
    protected string $tokenA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->companyA = Company::where('slug', 'demo-brand-agency')->first() ?? Company::first();
        $this->userA = User::where('email', 'owner@awakai.test')->first() ?? User::first();
        $this->tokenA = $this->userA->createToken('test_token')->plainTextToken;

        $this->companyB = Company::create([
            'name' => 'Tenant B Corp',
            'slug' => 'tenant-b-corp',
            'status' => 'active',
        ]);
    }

    public function test_anthropic_claude_adapter_generates_structured_json(): void
    {
        Http::fake([
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => json_encode(['headline' => 'Claude Insight'])],
                ],
                'usage' => ['input_tokens' => 45, 'output_tokens' => 25],
            ], 200),
        ]);

        $adapter = AIProviderFactory::make('claude-3-5-sonnet-latest');
        $this->assertInstanceOf(AnthropicClaudeAdapter::class, $adapter);

        $result = $adapter->generateText(new AIPromptPayloadDTO(
            systemInstruction: 'System prompt',
            userPrompt: 'Generate insight JSON',
            modelCode: 'claude-3-5-sonnet-latest',
            requireJson: true
        ));

        $this->assertTrue($result->success);
        $this->assertEquals('anthropic', $result->providerName);
        $this->assertEquals(['headline' => 'Claude Insight'], $result->structuredData);
    }

    public function test_byok_provider_crud_masks_secret_and_tests_connection(): void
    {
        Http::fake([
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'text', 'text' => 'OK']],
                'usage' => ['input_tokens' => 5, 'output_tokens' => 2],
            ], 200),
        ]);

        $createRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/ai/providers', [
            'provider_name' => 'anthropic',
            'label' => 'Anthropic BYOK Prod',
            'api_key' => 'sk-ant-secret-key-999999',
            'default_model_code' => 'claude-3-5-sonnet-latest',
            'is_default' => true,
        ]);

        $createRes->assertStatus(201);
        $providerId = $createRes->json('data.id');
        $this->assertStringNotContainsString('999999', json_encode($createRes->json()));
        $this->assertEquals('sk-ant...9999', $createRes->json('data.api_key_masked'));

        $testRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson("/api/v1/ai/providers/{$providerId}/test");

        $testRes->assertStatus(200);
        $testRes->assertJsonPath('data.connected', true);
    }

    public function test_explicit_fallback_triggers_only_when_configured(): void
    {
        $fallback = new CompanyAiProvider([
            'company_id' => $this->companyA->id,
            'provider_name' => 'gemini',
            'label' => 'Fallback Gemini',
            'default_model_code' => 'gemini-2.0-flash',
            'is_active' => true,
        ]);
        $fallback->setApiKey('AIzaFallbackSecret1234');
        $fallback->save();

        $primary = new CompanyAiProvider([
            'company_id' => $this->companyA->id,
            'provider_name' => 'openai',
            'label' => 'Primary OpenAI',
            'default_model_code' => 'gpt-4o-mini',
            'is_active' => true,
            'is_default' => true,
            'fallback_provider_id' => $fallback->id,
        ]);
        $primary->setApiKey('sk-PrimaryOpenAI1234');
        $primary->save();

        Http::fake([
            'https://api.openai.com/*' => Http::response(['error' => ['message' => 'Rate limited']], 429),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode(['reply' => 'Recovered via fallback'])]]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 20, 'candidatesTokenCount' => 15],
            ], 200),
        ]);

        $agentRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson('/api/v1/ai/agents', [
            'name' => 'Resilient Agent',
            'role_type' => 'copywriter',
            'company_ai_provider_id' => $primary->id,
            'system_instructions' => 'Write short enterprise posts.',
            'output_format' => 'structured_json',
        ]);

        $agentRes->assertStatus(201);
        $agentId = $agentRes->json('data.id');

        $execRes = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->postJson("/api/v1/ai/agents/{$agentId}/execute", [
            'input' => 'Announce new green enterprise UI',
        ]);

        $execRes->assertStatus(200);
        $execRes->assertJsonPath('data.provider_name', 'gemini');
        $execRes->assertJsonPath('data.structured_data.reply', 'Recovered via fallback');
    }

    public function test_tenant_isolation_for_ai_providers_and_agents(): void
    {
        $foreignAgent = AiAgent::withoutGlobalScopes()->create([
            'company_id' => $this->companyB->id,
            'name' => 'Secret Tenant B Agent',
            'role_type' => 'strategist',
            'system_instructions' => 'Top secret strategy prompt.',
        ]);

        $res = $this->withHeaders([
            'Authorization' => "Bearer {$this->tokenA}",
            'X-Company-ID' => $this->companyA->id,
        ])->getJson("/api/v1/ai/agents/{$foreignAgent->id}");

        $res->assertStatus(404);
    }
}
