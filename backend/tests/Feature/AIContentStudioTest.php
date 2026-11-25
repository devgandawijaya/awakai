<?php

namespace Tests\Feature;

use App\Modules\AI\Adapters\AIProviderFactory;
use App\Modules\AI\DTOs\AIPromptPayloadDTO;
use App\Modules\AI\Models\AiCredit;
use App\Modules\AI\Models\AiModel;
use App\Modules\AI\Models\AiProvider;
use App\Modules\Company\Models\Company;
use App\Modules\Auth\Models\User;
use App\Modules\Brand\Models\Brand;
use App\Modules\Brand\Models\BrandGuideline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AIContentStudioTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Company $company;
    protected Brand $brand;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->company = Company::where('slug', 'demo-brand-agency')->first() ?? Company::first();
        $this->user = User::where('email', 'owner@awakai.test')->first() ?? User::first();
        $this->token = $this->user->createToken('test_token')->plainTextToken;

        $this->brand = Brand::firstOrCreate(
            ['company_id' => $this->company->id, 'slug' => 'demo-brand'],
            [
                'name' => 'Demo Brand Tech',
                'brand_voice' => 'Inovatif, edukatif, berenergi, dan ramah',
                'is_active' => true,
            ]
        );

        BrandGuideline::updateOrCreate(
            ['brand_id' => $this->brand->id],
            [
                'target_audience' => 'Content creator dan digital marketers di Indonesia',
                'writing_rules' => 'Awali dengan hook kuat, gunakan kalimat ringkas, akhiri dengan CTA jelas',
                'prohibited_words' => ['murahan', 'abal-abal', 'scam'],
                'preferred_emojis' => ['🚀', '✨', '🔥'],
            ]
        );

        // Ensure credit balance
        AiCredit::updateOrCreate(
            ['company_id' => $this->company->id],
            ['credit_balance' => 5000, 'total_used_credits' => 0]
        );
    }

    public function test_ai_caption_generator_with_brand_voice_injection(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'captions' => [
                                            [
                                                'hook' => 'Ingin produktivitas konten kamu naik 10x lipat? 🚀',
                                                'body' => 'Gunakan asisten AI dari AwakAi untuk membuat jadwal postingan otomatis.',
                                                'call_to_action' => 'Tap link di bio untuk coba gratis sekarang!',
                                                'hashtags' => ['#ProductivityHack', '#ContentStrategy', '#AwakAi'],
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 120,
                    'candidatesTokenCount' => 80,
                ],
            ], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/ai/generate/caption', [
            'brand_id' => $this->brand->id,
            'topic' => 'Peluncuran fitur AI Content Studio terbaru',
            'platform' => 'instagram',
            'language' => 'id',
        ]);


        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'captions' => [
                    ['hook', 'body', 'call_to_action', 'hashtags'],
                ],
                'credits_used',
                'remaining_credits',
            ],
        ]);

        $this->assertDatabaseHas('ai_usage_logs', [
            'company_id' => $this->company->id,
            'user_id' => $this->user->id,
            'feature_key' => 'caption_generator',
        ]);

        $credit = AiCredit::where('company_id', $this->company->id)->first();
        $this->assertLessThan(5000, $credit->credit_balance);
        $this->assertGreaterThan(0, $credit->total_used_credits);
    }

    public function test_ai_hashtag_generator(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'categories' => [
                                            'niche' => ['#SocialMediaAI', '#ContentAutomation'],
                                            'popular' => ['#MarketingDigital', '#TechTrends'],
                                            'brand_community' => ['#AwakAiCommunity'],
                                        ],
                                        'all_hashtags' => ['#SocialMediaAI', '#ContentAutomation', '#MarketingDigital', '#TechTrends', '#AwakAiCommunity'],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => ['promptTokenCount' => 80, 'candidatesTokenCount' => 60],
            ], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/ai/generate/hashtags', [
            'brand_id' => $this->brand->id,
            'topic' => 'Kiat sukses social media marketing 2026',
            'platform' => 'instagram',
        ]);


        $response->assertStatus(200);
        $response->assertJsonPath('data.all_hashtags.0', '#SocialMediaAI');
    }

    public function test_ai_video_script_generator(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'title' => '3 Kesalahan Fatal Bikin Konten',
                                        'target_duration_seconds' => 30,
                                        'scenes' => [
                                            [
                                                'timestamp_range' => '00:00 - 00:03',
                                                'visual_action' => 'Kreator menatap kamera dengan ekspresi terkejut',
                                                'audio_narration' => 'Stop! Jangan upload video sebelum cek hal ini!',
                                                'text_on_screen' => 'KESALAHAN FATAL!',
                                            ],
                                        ],
                                        'call_to_action' => 'Follow akun ini untuk tips bikin konten viral lainnya!',
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => ['promptTokenCount' => 150, 'candidatesTokenCount' => 120],
            ], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/ai/generate/script', [
            'brand_id' => $this->brand->id,
            'core_message' => 'Kesalahan umum saat membuat video TikTok tanpa hook',
            'target_duration_seconds' => 30,
            'platform' => 'tiktok',
        ]);


        $response->assertStatus(200);
        $response->assertJsonPath('data.script.scenes.0.text_on_screen', 'KESALAHAN FATAL!');
    }

    public function test_openai_adapter_integration(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'test' => 'OpenAI Response OK',
                            ]),
                        ],
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 50,
                    'completion_tokens' => 30,
                ],
            ], 200),
        ]);

        $adapter = AIProviderFactory::make('gpt-4o-mini');
        $payload = new AIPromptPayloadDTO(
            systemInstruction: 'Test system',
            userPrompt: 'Test user',
            modelCode: 'gpt-4o-mini',
            requireJson: true
        );

        $result = $adapter->generateText($payload);
        $this->assertTrue($result->success);
        $this->assertEquals('gpt-4o-mini', $result->modelUsed);
        $this->assertEquals(['test' => 'OpenAI Response OK'], $result->structuredData);
    }

    public function test_insufficient_credit_throws_error(): void
    {
        // Set credit balance to 0
        AiCredit::where('company_id', $this->company->id)->update(['credit_balance' => 0]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => '{"captions": []}']]]],
                ],
                'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 100],
            ], 200),
        ]);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Company-ID' => $this->company->id,
        ])->postJson('/api/v1/ai/generate/caption', [
            'brand_id' => $this->brand->id,
            'topic' => 'Testing credit exhaustion',
        ]);

        $response->assertStatus(400);
        $this->assertStringContainsString('Saldo kredit AI tidak mencukupi', $response->json('message'));
    }
}
