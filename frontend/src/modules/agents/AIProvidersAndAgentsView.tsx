import React, { useEffect, useState } from 'react';
import {
  Bot,
  KeyRound,
  Plus,
  CheckCircle2,
  XCircle,
  RefreshCw,
  Trash2,
  Play,
  Star,
  Activity,
  ShieldCheck,
} from 'lucide-react';
import api from '../../services/api';
import { Button, Badge, Modal, ConfirmDialog, EmptyState, notify } from '../../components/ui';

interface CompanyAiProvider {
  id: string;
  provider_name: 'openai' | 'gemini' | 'anthropic';
  label: string;
  api_key_masked: string | null;
  default_model_code: string | null;
  is_active: boolean;
  is_default: boolean;
  fallback_provider_id: string | null;
  connection_status: 'untested' | 'connected' | 'failed';
  last_tested_at: string | null;
  last_error_message: string | null;
  settings?: {
    timeout_seconds?: number;
    credit_quota?: number | null;
  } | null;
}

interface AiAgent {
  id: string;
  name: string;
  role_type: string;
  brand_id: string | null;
  company_ai_provider_id: string | null;
  model_code: string | null;
  system_instructions: string;
  prompt_template: string | null;
  language: string;
  brand_voice: string | null;
  responsibilities: string[];
  output_format: string;
  temperature: number;
  is_active: boolean;
  brand?: { id: string; name: string } | null;
  provider?: { id: string; provider_name: string; label: string; default_model_code: string | null } | null;
}

interface UsageSummary {
  total_prompt_tokens: number;
  total_completion_tokens: number;
  total_credits: number;
  total_estimated_cost_usd: number;
}

const PROVIDER_MODELS: Record<string, string[]> = {
  openai: ['gpt-4o-mini', 'gpt-4o'],
  gemini: ['gemini-2.0-flash', 'gemini-1.5-flash', 'gemini-1.5-pro'],
  anthropic: ['claude-3-5-sonnet-latest', 'claude-3-5-haiku-latest'],
};

export const AIProvidersAndAgentsView: React.FC = () => {
  const [subTab, setSubTab] = useState<'providers' | 'agents' | 'usage'>('providers');
  const [providers, setProviders] = useState<CompanyAiProvider[]>([]);
  const [agents, setAgents] = useState<AiAgent[]>([]);
  const [brands, setBrands] = useState<Array<{ id: string; name: string }>>([]);
  const [usageLogs, setUsageLogs] = useState<any[]>([]);
  const [usageSummary, setUsageSummary] = useState<UsageSummary | null>(null);
  const [loading, setLoading] = useState(true);

  // Provider Modal state
  const [providerModalOpen, setProviderModalOpen] = useState(false);
  const [editingProvider, setEditingProvider] = useState<CompanyAiProvider | null>(null);
  const [pName, setPName] = useState<'openai' | 'gemini' | 'anthropic'>('openai');
  const [pLabel, setPLabel] = useState('');
  const [pApiKey, setPApiKey] = useState('');
  const [pModel, setPModel] = useState('gpt-4o-mini');
  const [pDefault, setPDefault] = useState(false);
  const [pFallbackId, setPFallbackId] = useState('');
  const [pCreditQuota, setPCreditQuota] = useState('');
  const [savingProvider, setSavingProvider] = useState(false);
  const [testingId, setTestingId] = useState<string | null>(null);

  // Agent Modal state
  const [agentModalOpen, setAgentModalOpen] = useState(false);
  const [editingAgent, setEditingAgent] = useState<AiAgent | null>(null);
  const [aName, setAName] = useState('');
  const [aRole, setARole] = useState('copywriter');
  const [aBrandId, setABrandId] = useState('');
  const [aProviderId, setAProviderId] = useState('');
  const [aModel, setAModel] = useState('');
  const [aInstructions, setAInstructions] = useState('');
  const [aTemplate, setATemplate] = useState('');
  const [aLanguage, setALanguage] = useState('id');
  const [aVoice, setAVoice] = useState('');
  const [aResponsibilities, setAResponsibilities] = useState('');
  const [aFormat, setAFormat] = useState('structured_json');
  const [savingAgent, setSavingAgent] = useState(false);

  // Execute Agent Modal
  const [runAgent, setRunAgent] = useState<AiAgent | null>(null);
  const [runInput, setRunInput] = useState('');
  const [runningAgent, setRunningAgent] = useState(false);
  const [runOutput, setRunOutput] = useState<any>(null);

  // Confirm delete
  const [confirmDelete, setConfirmDelete] = useState<{ type: 'provider' | 'agent'; id: string; name: string } | null>(null);

  const loadAll = async () => {
    setLoading(true);
    try {
      const [provRes, agRes, brRes, logRes] = await Promise.all([
        api.get('/ai/providers'),
        api.get('/ai/agents'),
        api.get('/brands'),
        api.get('/ai/usage-logs'),
      ]);
      if (provRes.data.success) setProviders(provRes.data.data || []);
      if (agRes.data.success) setAgents(agRes.data.data || []);
      if (brRes.data.success) setBrands(brRes.data.data || []);
      if (logRes.data.success) {
        setUsageLogs(logRes.data.data?.logs?.data || []);
        setUsageSummary(logRes.data.data?.summary || null);
      }
    } catch {
      notify.error('Gagal memuat data AI Providers & Agents.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadAll();
  }, []);

  const openCreateProvider = () => {
    setEditingProvider(null);
    setPName('openai');
    setPLabel('');
    setPApiKey('');
    setPModel('gpt-4o-mini');
    setPDefault(providers.length === 0);
    setPFallbackId('');
    setPCreditQuota('');
    setProviderModalOpen(true);
  };

  const openEditProvider = (p: CompanyAiProvider) => {
    setEditingProvider(p);
    setPName(p.provider_name);
    setPLabel(p.label);
    setPApiKey('');
    setPModel(p.default_model_code || PROVIDER_MODELS[p.provider_name][0]);
    setPDefault(p.is_default);
    setPFallbackId(p.fallback_provider_id || '');
    setPCreditQuota(
      typeof p.settings?.credit_quota === 'number' ? String(p.settings.credit_quota) : ''
    );
    setProviderModalOpen(true);
  };

  const handleSaveProvider = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingProvider(true);
    try {
      const parsedQuota = pCreditQuota.trim() !== '' ? Number(pCreditQuota) : null;
      const payload: Record<string, any> = {
        provider_name: pName,
        label: pLabel.trim(),
        default_model_code: pModel,
        is_default: pDefault,
        fallback_provider_id: pFallbackId || null,
        settings: {
          timeout_seconds: editingProvider?.settings?.timeout_seconds ?? 30,
          ...(parsedQuota !== null && !Number.isNaN(parsedQuota) ? { credit_quota: parsedQuota } : {}),
        },
      };
      if (pApiKey.trim()) payload.api_key = pApiKey.trim();

      if (editingProvider) {
        await api.put(`/ai/providers/${editingProvider.id}`, payload);
        notify.success('Provider AI berhasil diperbarui.');
      } else {
        await api.post('/ai/providers', payload);
        notify.success('Provider BYOK baru berhasil didaftarkan.');
      }
      setProviderModalOpen(false);
      window.dispatchEvent(new Event('ai:provider-updated'));
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menyimpan AI provider.');
    } finally {
      setSavingProvider(false);
    }
  };

  const handleTestProvider = async (id: string) => {
    setTestingId(id);
    try {
      const res = await api.post(`/ai/providers/${id}/test`);
      if (res.data.success) {
        notify.success(res.data.message || 'Koneksi berhasil.');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Uji koneksi gagal.');
    } finally {
      setTestingId(null);
      await loadAll();
    }
  };

  const handleSetDefault = async (id: string) => {
    try {
      await api.post(`/ai/providers/${id}/set-default`);
      notify.success('Default AI provider diperbarui.');
      window.dispatchEvent(new Event('ai:provider-updated'));
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal mengatur provider default.');
    }
  };

  const openCreateAgent = () => {
    setEditingAgent(null);
    setAName('');
    setARole('copywriter');
    setABrandId(brands[0]?.id || '');
    setAProviderId(providers.find((p) => p.is_default)?.id || providers[0]?.id || '');
    setAModel('');
    setAInstructions('Anda adalah AI Specialist yang membuat konten media sosial relevan, ringkas, dan berorientasi konversi.');
    setATemplate('');
    setALanguage('id');
    setAVoice('');
    setAResponsibilities('Menulis hook menarik, Menyusun CTA, Adaptasi multi-platform');
    setAFormat('structured_json');
    setAgentModalOpen(true);
  };

  const openEditAgent = (a: AiAgent) => {
    setEditingAgent(a);
    setAName(a.name);
    setARole(a.role_type);
    setABrandId(a.brand_id || '');
    setAProviderId(a.company_ai_provider_id || '');
    setAModel(a.model_code || '');
    setAInstructions(a.system_instructions);
    setATemplate(a.prompt_template || '');
    setALanguage(a.language);
    setAVoice(a.brand_voice || '');
    setAResponsibilities((a.responsibilities || []).join(', '));
    setAFormat(a.output_format);
    setAgentModalOpen(true);
  };

  const handleSaveAgent = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingAgent(true);
    try {
      const payload = {
        name: aName.trim(),
        role_type: aRole,
        brand_id: aBrandId || null,
        company_ai_provider_id: aProviderId || null,
        model_code: aModel || null,
        system_instructions: aInstructions,
        prompt_template: aTemplate || null,
        language: aLanguage,
        brand_voice: aVoice || null,
        responsibilities: aResponsibilities
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean),
        output_format: aFormat,
      };
      if (editingAgent) {
        await api.put(`/ai/agents/${editingAgent.id}`, payload);
        notify.success('AI Agent berhasil diperbarui.');
      } else {
        await api.post('/ai/agents', payload);
        notify.success('AI Agent baru berhasil dibuat.');
      }
      setAgentModalOpen(false);
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menyimpan AI Agent.');
    } finally {
      setSavingAgent(false);
    }
  };

  const handleExecuteAgent = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!runAgent) return;
    setRunningAgent(true);
    setRunOutput(null);
    try {
      const res = await api.post(`/ai/agents/${runAgent.id}/execute`, {
        input: runInput,
        brand_id: runAgent.brand_id || undefined,
      });
      setRunOutput(res.data.data);
      notify.success('AI Agent berhasil dieksekusi.');
      window.dispatchEvent(new Event('ai:provider-updated'));
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Eksekusi AI Agent gagal.');
    } finally {
      setRunningAgent(false);
    }
  };

  const handleConfirmDelete = async () => {
    if (!confirmDelete) return;
    try {
      if (confirmDelete.type === 'provider') {
        await api.delete(`/ai/providers/${confirmDelete.id}`);
        notify.success('Provider AI dihapus.');
        window.dispatchEvent(new Event('ai:provider-updated'));
      } else {
        await api.delete(`/ai/agents/${confirmDelete.id}`);
        notify.success('AI Agent dihapus.');
      }
      setConfirmDelete(null);
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menghapus item.');
    }
  };

  return (
    <div className="space-y-6">
      <div className="bg-white border border-slate-200 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-2xl font-extrabold text-slate-900">AI Providers (BYOK) & Specialized Agents</h1>
            <Badge tone="green">AES-256 Encrypted</Badge>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Kelola kunci API OpenAI, Google Gemini, dan Anthropic Claude milik perusahaan Anda, konfigurasikan fallback eksplisit, dan rancang AI Agent khusus per brand.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Button variant="outline" onClick={openCreateProvider} icon={<KeyRound className="w-4 h-4" />}>
            Tambah Provider
          </Button>
          <Button onClick={openCreateAgent} icon={<Plus className="w-4 h-4" />}>
            Buat AI Agent
          </Button>
        </div>
      </div>

      {/* Sub-Tabs */}
      <div className="flex items-center gap-2 border-b border-slate-200 pb-2">
        {[
          { key: 'providers', label: `BYOK Providers (${providers.length})`, icon: KeyRound },
          { key: 'agents', label: `AI Agents (${agents.length})`, icon: Bot },
          { key: 'usage', label: 'Token Usage & Estimasi Biaya', icon: Activity },
        ].map((tab) => {
          const Icon = tab.icon;
          const active = subTab === tab.key;
          return (
            <button
              key={tab.key}
              type="button"
              onClick={() => setSubTab(tab.key as any)}
              className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition-colors ${
                active ? 'bg-brand-600 text-white' : 'bg-white text-slate-600 hover:bg-brand-50 border border-slate-200'
              }`}
            >
              <Icon className="w-4 h-4" />
              <span>{tab.label}</span>
            </button>
          );
        })}
      </div>

      {loading ? (
        <div className="bg-white rounded-2xl border border-slate-200 p-12 text-center text-sm text-slate-500">
          Memuat konfigurasi AI...
        </div>
      ) : subTab === 'providers' ? (
        providers.length === 0 ? (
          <EmptyState
            icon={<KeyRound className="w-6 h-6" />}
            title="Belum ada Provider BYOK Terdaftar"
            description="Daftarkan API key OpenAI, Google Gemini, atau Anthropic Claude Anda sendiri agar tim dapat menjalankan AI tanpa memotong kredit platform."
            action={<Button onClick={openCreateProvider} icon={<Plus className="w-4 h-4" />}>Daftarkan API Key</Button>}
          />
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {providers.map((p) => (
              <div key={p.id} className="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-sm">
                <div>
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <span className="text-[11px] font-bold uppercase tracking-wider text-brand-700 bg-brand-50 px-2 py-0.5 rounded-md border border-brand-200">
                        {p.provider_name}
                      </span>
                      <h3 className="text-base font-bold text-slate-900 mt-2">{p.label}</h3>
                    </div>
                    {p.is_default && <Badge tone="green">Default</Badge>}
                  </div>

                  <div className="mt-3 space-y-1.5 text-xs text-slate-600">
                    <div className="flex items-center justify-between">
                      <span className="text-slate-400">Key:</span>
                      <span className="font-mono font-semibold text-slate-800">{p.api_key_masked || 'Terenkripsi'}</span>
                    </div>
                    <div className="flex items-center justify-between">
                      <span className="text-slate-400">Model Default:</span>
                      <span className="font-semibold text-slate-800">{p.default_model_code || '-'}</span>
                    </div>
                    <div className="flex items-center justify-between">
                      <span className="text-slate-400">Status Koneksi:</span>
                      {p.connection_status === 'connected' ? (
                        <span className="inline-flex items-center gap-1 text-brand-700 font-semibold">
                          <CheckCircle2 className="w-3.5 h-3.5" /> Connected
                        </span>
                      ) : p.connection_status === 'failed' ? (
                        <span className="inline-flex items-center gap-1 text-rose-600 font-semibold">
                          <XCircle className="w-3.5 h-3.5" /> Failed
                        </span>
                      ) : (
                        <span className="text-amber-600 font-semibold">Belum diuji</span>
                      )}
                    </div>
                  </div>
                  {p.last_error_message && (
                    <p className="mt-2 text-[11px] text-rose-600 bg-rose-50 border border-rose-200 rounded-lg p-2">
                      {p.last_error_message}
                    </p>
                  )}
                </div>

                <div className="mt-5 pt-4 border-t border-slate-100 flex flex-wrap items-center gap-2">
                  <Button
                    size="sm"
                    variant="secondary"
                    loading={testingId === p.id}
                    onClick={() => handleTestProvider(p.id)}
                    icon={<RefreshCw className="w-3.5 h-3.5" />}
                  >
                    Uji Koneksi
                  </Button>
                  {!p.is_default && (
                    <Button size="sm" variant="outline" onClick={() => handleSetDefault(p.id)} icon={<Star className="w-3.5 h-3.5" />}>
                      Jadikan Default
                    </Button>
                  )}
                  <Button size="sm" variant="ghost" onClick={() => openEditProvider(p)}>
                    Edit
                  </Button>
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setConfirmDelete({ type: 'provider', id: p.id, name: p.label })}
                    aria-label={`Hapus ${p.label}`}
                  >
                    <Trash2 className="w-3.5 h-3.5 text-rose-600" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        )
      ) : subTab === 'agents' ? (
        agents.length === 0 ? (
          <EmptyState
            icon={<Bot className="w-6 h-6" />}
            title="Belum ada AI Agent"
            description="Buat AI Agent spesialis (misal Copywriter Instagram, Analis Tren LinkedIn, Produser Script TikTok) dengan instruksi, bahasa, dan brand voice khusus."
            action={<Button onClick={openCreateAgent} icon={<Plus className="w-4 h-4" />}>Buat AI Agent Pertama</Button>}
          />
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {agents.map((a) => (
              <div key={a.id} className="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-sm">
                <div>
                  <div className="flex items-start justify-between">
                    <div>
                      <div className="flex items-center gap-2">
                        <h3 className="text-base font-bold text-slate-900">{a.name}</h3>
                        <Badge tone={a.is_active ? 'green' : 'neutral'}>{a.role_type}</Badge>
                      </div>
                      <p className="text-xs text-slate-500 mt-0.5">
                        Brand: {a.brand?.name || 'Semua Brand'} • Bahasa: {a.language.toUpperCase()} • Format: {a.output_format}
                      </p>
                    </div>
                  </div>
                  <p className="text-xs text-slate-600 mt-3 line-clamp-3 bg-slate-50 p-3 rounded-xl border border-slate-100">
                    {a.system_instructions}
                  </p>
                  {a.responsibilities?.length > 0 && (
                    <div className="flex flex-wrap gap-1.5 mt-3">
                      {a.responsibilities.map((r, i) => (
                        <span key={i} className="text-[11px] bg-brand-50 text-brand-700 px-2 py-0.5 rounded-md border border-brand-100">
                          {r}
                        </span>
                      ))}
                    </div>
                  )}
                </div>

                <div className="mt-4 pt-4 border-t border-slate-100 flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <Button
                      size="sm"
                      onClick={() => {
                        setRunAgent(a);
                        setRunInput('');
                        setRunOutput(null);
                      }}
                      icon={<Play className="w-3.5 h-3.5" />}
                    >
                      Jalankan Agent
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => openEditAgent(a)}>
                      Edit
                    </Button>
                  </div>
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setConfirmDelete({ type: 'agent', id: a.id, name: a.name })}
                    aria-label={`Hapus ${a.name}`}
                  >
                    <Trash2 className="w-4 h-4 text-rose-600" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        )
      ) : (
        <div className="space-y-4">
          {usageSummary && (
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
              <div className="bg-white border border-slate-200 rounded-2xl p-4">
                <div className="text-xs text-slate-500 font-semibold">Total Prompt Tokens</div>
                <div className="text-xl font-extrabold text-slate-900 mt-1">{usageSummary.total_prompt_tokens.toLocaleString('id-ID')}</div>
              </div>
              <div className="bg-white border border-slate-200 rounded-2xl p-4">
                <div className="text-xs text-slate-500 font-semibold">Total Completion Tokens</div>
                <div className="text-xl font-extrabold text-slate-900 mt-1">{usageSummary.total_completion_tokens.toLocaleString('id-ID')}</div>
              </div>
              <div className="bg-white border border-slate-200 rounded-2xl p-4">
                <div className="text-xs text-slate-500 font-semibold">Total Kredit Terpakai</div>
                <div className="text-xl font-extrabold text-brand-700 mt-1">{usageSummary.total_credits.toLocaleString('id-ID')}</div>
              </div>
              <div className="bg-white border border-slate-200 rounded-2xl p-4">
                <div className="text-xs text-slate-500 font-semibold">Estimasi Biaya API (USD)</div>
                <div className="text-xl font-extrabold text-slate-900 mt-1">${usageSummary.total_estimated_cost_usd.toFixed(4)}</div>
              </div>
            </div>
          )}

          <div className="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase">
                <tr>
                  <th className="px-4 py-3">Waktu</th>
                  <th className="px-4 py-3">Fitur / Agent</th>
                  <th className="px-4 py-3">Provider / Model</th>
                  <th className="px-4 py-3 text-right">Tokens (In/Out)</th>
                  <th className="px-4 py-3 text-right">Mode</th>
                  <th className="px-4 py-3 text-right">Est. Cost</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {usageLogs.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="px-4 py-8 text-center text-slate-400">
                      Belum ada riwayat eksekusi AI.
                    </td>
                  </tr>
                ) : (
                  usageLogs.map((log) => (
                    <tr key={log.id} className="hover:bg-slate-50">
                      <td className="px-4 py-3 text-slate-500">{new Date(log.created_at).toLocaleString('id-ID')}</td>
                      <td className="px-4 py-3 font-semibold text-slate-800">
                        {log.feature_key}
                        {log.agent && <span className="block text-[11px] text-brand-700">Agent: {log.agent.name}</span>}
                      </td>
                      <td className="px-4 py-3 text-slate-600">
                        {log.provider_name || '-'} / {log.model?.model_code || '-'}
                      </td>
                      <td className="px-4 py-3 text-right font-mono">
                        {log.prompt_tokens} / {log.completion_tokens}
                      </td>
                      <td className="px-4 py-3 text-right">
                        <Badge tone={log.is_byok ? 'green' : 'neutral'}>{log.is_byok ? 'BYOK' : `${log.credits_deducted} kr`}</Badge>
                      </td>
                      <td className="px-4 py-3 text-right font-mono">${Number(log.estimated_cost_usd || 0).toFixed(5)}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Provider Modal */}
      <Modal
        open={providerModalOpen}
        onClose={() => setProviderModalOpen(false)}
        title={editingProvider ? 'Edit BYOK AI Provider' : 'Daftarkan BYOK AI Provider'}
        description="API Key dienkripsi simetris AES-256 di server dan tidak pernah diekspos ke frontend."
      >
        <form onSubmit={handleSaveProvider} className="space-y-4">
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Provider</label>
            <select
              value={pName}
              disabled={!!editingProvider}
              onChange={(e) => {
                const val = e.target.value as 'openai' | 'gemini' | 'anthropic';
                setPName(val);
                setPModel(PROVIDER_MODELS[val][0]);
              }}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            >
              <option value="openai">OpenAI (GPT-4o / GPT-4o Mini)</option>
              <option value="gemini">Google Gemini (2.0 Flash / 1.5 Pro)</option>
              <option value="anthropic">Anthropic Claude (3.5 Sonnet / Haiku)</option>
            </select>
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Label Konfigurasi</label>
            <input
              type="text"
              required
              value={pLabel}
              onChange={(e) => setPLabel(e.target.value)}
              placeholder="Contoh: Production OpenAI Key"
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">
              API Key {editingProvider && '(Kosongkan jika tidak ingin mengganti)'}
            </label>
            <input
              type="password"
              required={!editingProvider}
              value={pApiKey}
              onChange={(e) => setPApiKey(e.target.value)}
              placeholder="sk-... / AIza... / sk-ant-..."
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono"
            />
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Model Default</label>
              <select
                value={pModel}
                onChange={(e) => setPModel(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              >
                {PROVIDER_MODELS[pName].map((m) => (
                  <option key={m} value={m}>{m}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Explicit Fallback Provider (Opsional)</label>
              <select
                value={pFallbackId}
                onChange={(e) => setPFallbackId(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              >
                <option value="">Tidak ada fallback (Strict)</option>
                {providers
                  .filter((x) => x.id !== editingProvider?.id)
                  .map((x) => (
                    <option key={x.id} value={x.id}>{x.label} ({x.provider_name})</option>
                  ))}
              </select>
            </div>
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">
              Kuota Kredit AI Perusahaan (Opsional)
            </label>
            <input
              type="number"
              min={0}
              value={pCreditQuota}
              onChange={(e) => setPCreditQuota(e.target.value)}
              placeholder="Kosongkan untuk pakai batas default paket, atau isi kuota dari AI Anda"
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
            <input type="checkbox" checked={pDefault} onChange={(e) => setPDefault(e.target.checked)} className="rounded text-brand-600" />
            <span>Jadikan sebagai provider default workspace</span>
          </label>
          <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <Button variant="outline" onClick={() => setProviderModalOpen(false)}>Batal</Button>
            <Button type="submit" loading={savingProvider} icon={<ShieldCheck className="w-4 h-4" />}>
              Simpan Provider
            </Button>
          </div>
        </form>
      </Modal>

      {/* Agent Modal */}
      <Modal
        open={agentModalOpen}
        onClose={() => setAgentModalOpen(false)}
        title={editingAgent ? 'Edit AI Agent' : 'Buat AI Agent Baru'}
        maxWidthClass="max-w-2xl"
      >
        <form onSubmit={handleSaveAgent} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Nama Agent</label>
              <input
                type="text"
                required
                value={aName}
                onChange={(e) => setAName(e.target.value)}
                placeholder="Contoh: Viral Reels Scriptwriter"
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Peran Spesialis</label>
              <select value={aRole} onChange={(e) => setARole(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="copywriter">Copywriter</option>
                <option value="strategist">Content Strategist</option>
                <option value="video_producer">Video Producer</option>
                <option value="researcher">Trend & Competitor Researcher</option>
                <option value="community_manager">Community Manager</option>
                <option value="custom">Custom</option>
              </select>
            </div>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Brand</label>
              <select value={aBrandId} onChange={(e) => setABrandId(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua Brand</option>
                {brands.map((b) => (
                  <option key={b.id} value={b.id}>{b.name}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Provider BYOK</label>
              <select value={aProviderId} onChange={(e) => setAProviderId(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="">Default Workspace / Platform</option>
                {providers.map((p) => (
                  <option key={p.id} value={p.id}>{p.label}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Bahasa & Format</label>
              <div className="flex gap-2">
                <select value={aLanguage} onChange={(e) => setALanguage(e.target.value)} className="w-1/2 rounded-xl border border-slate-300 px-2 py-2 text-sm">
                  <option value="id">ID</option>
                  <option value="en">EN</option>
                </select>
                <select value={aFormat} onChange={(e) => setAFormat(e.target.value)} className="w-1/2 rounded-xl border border-slate-300 px-2 py-2 text-sm">
                  <option value="structured_json">JSON</option>
                  <option value="markdown">Markdown</option>
                  <option value="plain_text">Text</option>
                </select>
              </div>
            </div>
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">System Instructions</label>
            <textarea
              required
              rows={3}
              value={aInstructions}
              onChange={(e) => setAInstructions(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Brand Voice Override (Opsional)</label>
            <input
              type="text"
              value={aVoice}
              onChange={(e) => setAVoice(e.target.value)}
              placeholder="Contoh: Tegas, berbasis data, tanpa jargon berlebihan"
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Tanggung Jawab (pisahkan dengan koma)</label>
            <input
              type="text"
              value={aResponsibilities}
              onChange={(e) => setAResponsibilities(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <Button variant="outline" onClick={() => setAgentModalOpen(false)}>Batal</Button>
            <Button type="submit" loading={savingAgent}>Simpan AI Agent</Button>
          </div>
        </form>
      </Modal>

      {/* Run Agent Modal */}
      <Modal
        open={!!runAgent}
        onClose={() => setRunAgent(null)}
        title={`Jalankan Agent: ${runAgent?.name || ''}`}
        maxWidthClass="max-w-2xl"
      >
        <form onSubmit={handleExecuteAgent} className="space-y-4">
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Brief / Topik Tugas</label>
            <textarea
              required
              rows={3}
              value={runInput}
              onChange={(e) => setRunInput(e.target.value)}
              placeholder="Masukkan topik atau brief konten untuk dikerjakan agent..."
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div className="flex justify-end">
            <Button type="submit" loading={runningAgent} icon={<Play className="w-4 h-4" />}>
              Eksekusi Sekarang
            </Button>
          </div>
          {runOutput && (
            <div className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-2">
              <div className="flex items-center justify-between text-xs text-slate-500">
                <span>Provider: <strong>{runOutput.provider_name}</strong> ({runOutput.model_used})</span>
                <span>Est. Cost: <strong>${Number(runOutput.estimated_cost_usd || 0).toFixed(5)}</strong></span>
              </div>
              <pre className="text-xs text-slate-800 whitespace-pre-wrap font-mono overflow-x-auto max-h-64">
                {runOutput.structured_data ? JSON.stringify(runOutput.structured_data, null, 2) : runOutput.output_text}
              </pre>
            </div>
          )}
        </form>
      </Modal>

      <ConfirmDialog
        open={!!confirmDelete}
        onClose={() => setConfirmDelete(null)}
        onConfirm={handleConfirmDelete}
        title={`Hapus ${confirmDelete?.type === 'provider' ? 'AI Provider' : 'AI Agent'}`}
        message={`Apakah Anda yakin ingin menghapus "${confirmDelete?.name}"? Tindakan ini tidak dapat dibatalkan.`}
        confirmLabel="Ya, Hapus"
        danger
      />
    </div>
  );
};
