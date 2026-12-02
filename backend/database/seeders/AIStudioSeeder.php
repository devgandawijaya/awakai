<?php

namespace Database\Seeders;

use App\Modules\AI\Models\AiModel;
use App\Modules\AI\Models\AiPrompt;
use App\Modules\AI\Models\AiProvider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;

class AIStudioSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Providers (tanpa hardcode API key dummy)
        $gemini = AiProvider::firstOrCreate(
            ['name' => 'gemini'],
            [
                'api_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
                'encrypted_api_key' => env('GEMINI_API_KEY') ? Crypt::encryptString(env('GEMINI_API_KEY')) : null,
                'is_active' => true,
            ]
        );

        $openai = AiProvider::firstOrCreate(
            ['name' => 'openai'],
            [
                'api_base_url' => 'https://api.openai.com/v1',
                'encrypted_api_key' => env('OPENAI_API_KEY') ? Crypt::encryptString(env('OPENAI_API_KEY')) : null,
                'is_active' => true,
            ]
        );

        $anthropic = AiProvider::firstOrCreate(
            ['name' => 'anthropic'],
            [
                'api_base_url' => 'https://api.anthropic.com/v1',
                'encrypted_api_key' => env('ANTHROPIC_API_KEY') ? Crypt::encryptString(env('ANTHROPIC_API_KEY')) : null,
                'is_active' => true,
            ]
        );

        // 2. Models
        $models = [
            [
                'provider_id' => $gemini->id,
                'model_code' => 'gemini-2.0-flash',
                'display_name' => 'Google Gemini 2.0 Flash (Direkomendasikan - Cepat & Cerdas)',
                'token_credit_ratio' => 1,
            ],
            [
                'provider_id' => $gemini->id,
                'model_code' => 'gemini-1.5-flash',
                'display_name' => 'Google Gemini 1.5 Flash',
                'token_credit_ratio' => 1,
            ],
            [
                'provider_id' => $gemini->id,
                'model_code' => 'gemini-1.5-pro',
                'display_name' => 'Google Gemini 1.5 Pro (Deep Context)',
                'token_credit_ratio' => 2,
            ],
            [
                'provider_id' => $openai->id,
                'model_code' => 'gpt-4o-mini',
                'display_name' => 'OpenAI GPT-4o Mini (Ringkas & Cepat)',
                'token_credit_ratio' => 1,
            ],
            [
                'provider_id' => $openai->id,
                'model_code' => 'gpt-4o',
                'display_name' => 'OpenAI GPT-4o (Kreativitas Maksimal)',
                'token_credit_ratio' => 3,
            ],
            [
                'provider_id' => $anthropic->id,
                'model_code' => 'claude-3-5-sonnet-latest',
                'display_name' => 'Anthropic Claude 3.5 Sonnet (Copywriting & Analisis Mendalam)',
                'token_credit_ratio' => 3,
            ],
            [
                'provider_id' => $anthropic->id,
                'model_code' => 'claude-3-5-haiku-latest',
                'display_name' => 'Anthropic Claude 3.5 Haiku (Cepat & Efisien)',
                'token_credit_ratio' => 1,
            ],
        ];

        foreach ($models as $m) {
            AiModel::firstOrCreate(
                ['model_code' => $m['model_code']],
                [
                    'provider_id' => $m['provider_id'],
                    'display_name' => $m['display_name'],
                    'token_credit_ratio' => $m['token_credit_ratio'],
                    'is_active' => true,
                ]
            );
        }

        // 3. Structured Prompts
        $prompts = [
            [
                'feature_key' => 'caption_generator',
                'title' => 'Generator Caption Media Sosial',
                'system_prompt_template' => 'SYSTEM INSTRUCTION: AWAKAI BRAND-CONTEXT ENGINE',
                'user_prompt_template' => 'Buatkan 2 variasi caption media sosial yang menarik untuk platform {platform}. Topik: {topic}',
            ],
            [
                'feature_key' => 'hashtag_generator',
                'title' => 'Strategi Tagar & Hashtag',
                'system_prompt_template' => 'SYSTEM INSTRUCTION: AWAKAI BRAND-CONTEXT ENGINE',
                'user_prompt_template' => 'Buatkan strategi hashtag terorganisir untuk topik: {topic} di platform {platform}.',
            ],
            [
                'feature_key' => 'idea_generator',
                'title' => 'Ide Konten & Campaign Pillar',
                'system_prompt_template' => 'SYSTEM INSTRUCTION: AWAKAI BRAND-CONTEXT ENGINE',
                'user_prompt_template' => 'Hasilkan {count} ide konten kreatif media sosial untuk tema: {theme}.',
            ],
            [
                'feature_key' => 'script_generator',
                'title' => 'Generator Naskah Video Pendek',
                'system_prompt_template' => 'SYSTEM INSTRUCTION: AWAKAI BRAND-CONTEXT ENGINE',
                'user_prompt_template' => 'Buatkan naskah video pendek berdurasi target {duration} detik untuk {platform}. Pesan: {core_message}',
            ],
            [
                'feature_key' => 'repurpose_generator',
                'title' => 'Daur Ulang Konten (Repurpose)',
                'system_prompt_template' => 'SYSTEM INSTRUCTION: AWAKAI BRAND-CONTEXT ENGINE',
                'user_prompt_template' => 'Ubah teks artikel berikut menjadi postingan media sosial untuk Instagram, LinkedIn, dan Telegram: {source_content}',
            ],
        ];

        foreach ($prompts as $p) {
            AiPrompt::updateOrCreate(
                ['feature_key' => $p['feature_key']],
                [
                    'title' => $p['title'],
                    'system_prompt_template' => $p['system_prompt_template'],
                    'user_prompt_template' => $p['user_prompt_template'],
                ]
            );
        }
    }
}
