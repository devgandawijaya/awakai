<?php

namespace App\Modules\AI\Services;

use App\Modules\AI\Models\AiAgent;
use App\Modules\Brand\Models\Brand;
use App\Modules\Company\Services\CompanyService;
use Illuminate\Support\Collection;

class AIAgentService
{
    public function __construct(
        protected BrandVoiceContextBuilder $contextBuilder,
        protected AIRouterService $routerService
    ) {}

    public function listForCompany(string $companyId): Collection
    {
        return AiAgent::where('company_id', $companyId)
            ->with(['brand:id,name', 'provider:id,provider_name,label,default_model_code'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();
    }

    public function create(string $companyId, ?string $actorUserId, array $data): AiAgent
    {
        $agent = AiAgent::create([
            'company_id' => $companyId,
            'brand_id' => $data['brand_id'] ?? null,
            'company_ai_provider_id' => $data['company_ai_provider_id'] ?? null,
            'name' => $data['name'],
            'role_type' => $data['role_type'] ?? 'copywriter',
            'model_code' => $data['model_code'] ?? null,
            'system_instructions' => $data['system_instructions'],
            'prompt_template' => $data['prompt_template'] ?? null,
            'language' => $data['language'] ?? 'id',
            'brand_voice' => $data['brand_voice'] ?? null,
            'responsibilities' => $data['responsibilities'] ?? [],
            'output_format' => $data['output_format'] ?? 'structured_json',
            'temperature' => $data['temperature'] ?? 0.7,
            'is_active' => $data['is_active'] ?? true,
        ]);

        CompanyService::recordAudit(
            companyId: $companyId,
            actorUserId: $actorUserId,
            action: 'ai_agent.created',
            targetEntity: 'ai_agent',
            targetId: $agent->id,
            oldValues: null,
            newValues: ['name' => $agent->name, 'role_type' => $agent->role_type]
        );

        return $agent->load(['brand:id,name', 'provider:id,provider_name,label,default_model_code']);
    }

    public function update(string $companyId, string $id, ?string $actorUserId, array $data): AiAgent
    {
        $agent = AiAgent::where('company_id', $companyId)->findOrFail($id);
        $agent->update($data);

        CompanyService::recordAudit(
            companyId: $companyId,
            actorUserId: $actorUserId,
            action: 'ai_agent.updated',
            targetEntity: 'ai_agent',
            targetId: $agent->id,
            oldValues: null,
            newValues: ['name' => $agent->name, 'is_active' => $agent->is_active]
        );

        return $agent->fresh(['brand:id,name', 'provider:id,provider_name,label,default_model_code']);
    }

    public function delete(string $companyId, string $id, ?string $actorUserId): void
    {
        $agent = AiAgent::where('company_id', $companyId)->findOrFail($id);
        $agent->delete();

        CompanyService::recordAudit(
            companyId: $companyId,
            actorUserId: $actorUserId,
            action: 'ai_agent.deleted',
            targetEntity: 'ai_agent',
            targetId: $id
        );
    }

    public function buildAgentSystemPrompt(AiAgent $agent, ?Brand $brand = null): string
    {
        $parts = [
            "AGENT IDENTITY: {$agent->name} (Role: {$agent->role_type})",
            "INSTRUCTIONS:\n{$agent->system_instructions}",
            "LANGUAGE: {$agent->language}",
            "PREFERRED OUTPUT FORMAT: {$agent->output_format}",
        ];

        if (!empty($agent->brand_voice)) {
            $parts[] = "AGENT BRAND VOICE OVERRIDE: {$agent->brand_voice}";
        }

        if (!empty($agent->responsibilities)) {
            $parts[] = 'RESPONSIBILITIES: ' . implode('; ', $agent->responsibilities);
        }

        if ($brand) {
            $parts[] = $this->contextBuilder->build($brand, $agent->language, $agent->brand_voice);
        }

        return implode("\n\n", $parts);
    }

    public function executeAgent(string $companyId, string $userId, string $agentId, array $params): array
    {
        $agent = AiAgent::where('company_id', $companyId)->where('is_active', true)->findOrFail($agentId);
        $brandId = $params['brand_id'] ?? $agent->brand_id;
        $brand = $brandId
            ? Brand::where('company_id', $companyId)->with('guidelines')->find($brandId)
            : null;

        $systemPrompt = $this->buildAgentSystemPrompt($agent, $brand);
        $taskInput = $params['input'];

        $userPrompt = !empty($agent->prompt_template)
            ? str_replace(['{input}', '{topic}'], $taskInput, $agent->prompt_template)
            : $taskInput;

        $requireJson = $agent->output_format === 'structured_json';

        $routed = $this->routerService->execute(
            companyId: $companyId,
            userId: $userId,
            featureType: 'agent_execution',
            systemInstruction: $systemPrompt,
            userPrompt: $userPrompt,
            requestedModel: $params['model'] ?? $agent->model_code,
            agent: $agent,
            requireJson: $requireJson
        );

        return [
            'agent' => ['id' => $agent->id, 'name' => $agent->name, 'role_type' => $agent->role_type],
            'output_text' => $routed['result']->rawText,
            'structured_data' => $routed['result']->structuredData,
            'provider_name' => $routed['provider_name'],
            'model_used' => $routed['model_used'],
            'is_byok' => $routed['result']->isByok,
            'credits_used' => $routed['metering']['credits_used'],
            'remaining_credits' => $routed['metering']['remaining_credits'],
            'estimated_cost_usd' => $routed['estimated_cost_usd'],
        ];
    }
}
