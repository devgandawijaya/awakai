import React, { useEffect, useState } from 'react';
import {
  Zap,
  Plus,
  Play,
  Pause,
  Square,
  ShieldAlert,
  Clock,
  History,
  CheckCircle2,
  AlertTriangle,
} from 'lucide-react';
import api from '../../services/api';
import { Button, Badge, Modal, ConfirmDialog, EmptyState, notify } from '../../components/ui';

interface AutomationItem {
  id: string;
  name: string;
  brand_id: string;
  ai_agent_id: string | null;
  status: 'active' | 'paused' | 'stopped' | 'emergency_stopped';
  approval_mode: 'manual_approval' | 'fully_autonomous';
  topics: string[];
  categories: string[];
  target_account_ids: string[];
  frequency_type: string;
  daily_limit: number;
  timezone: string;
  monthly_credit_budget: number | null;
  credits_spent_this_month: number;
  last_run_at: string | null;
  next_run_at: string | null;
  executions_count?: number;
  brand?: { id: string; name: string };
  agent?: { id: string; name: string; role_type: string } | null;
}

interface ExecutionItem {
  id: string;
  automation_id: string;
  status: string;
  current_step: number;
  step_logs: Array<{ step: number; name: string; at: string; message: string }>;
  recommendations: string[];
  error_message: string | null;
  created_at: string;
  automation?: { id: string; name: string; approval_mode: string };
  content_post?: { id: string; title: string; status: string } | null;
}

export const AutomationView: React.FC = () => {
  const [automations, setAutomations] = useState<AutomationItem[]>([]);
  const [executions, setExecutions] = useState<ExecutionItem[]>([]);
  const [brands, setBrands] = useState<Array<{ id: string; name: string }>>([]);
  const [agents, setAgents] = useState<Array<{ id: string; name: string }>>([]);
  const [accounts, setAccounts] = useState<Array<{ id: string; account_name: string; platform_code: string }>>([]);
  const [loading, setLoading] = useState(true);
  const [tab, setTab] = useState<'workflows' | 'history'>('workflows');

  // Create Modal
  const [modalOpen, setModalOpen] = useState(false);
  const [name, setName] = useState('');
  const [brandId, setBrandId] = useState('');
  const [agentId, setAgentId] = useState('');
  const [approvalMode, setApprovalMode] = useState<'manual_approval' | 'fully_autonomous'>('manual_approval');
  const [topicsInput, setTopicsInput] = useState('');
  const [selectedAccounts, setSelectedAccounts] = useState<string[]>([]);
  const [frequency, setFrequency] = useState<'hourly' | 'daily' | 'weekly'>('daily');
  const [dailyLimit, setDailyLimit] = useState(2);
  const [timezone, setTimezone] = useState('Asia/Jakarta');
  const [budget, setBudget] = useState('');
  const [saving, setSaving] = useState(false);

  // Emergency stop confirm
  const [emergencyOpen, setEmergencyOpen] = useState(false);
  const [emergencyLoading, setEmergencyLoading] = useState(false);

  const loadAll = async () => {
    setLoading(true);
    try {
      const [autoRes, execRes, brRes, agRes, accRes] = await Promise.all([
        api.get('/automations'),
        api.get('/automations/executions'),
        api.get('/brands'),
        api.get('/ai/agents'),
        api.get('/social/accounts'),
      ]);
      if (autoRes.data.success) setAutomations(autoRes.data.data || []);
      if (execRes.data.success) setExecutions(execRes.data.data || []);
      if (brRes.data.success) {
        setBrands(brRes.data.data || []);
        if (!brandId && brRes.data.data?.[0]?.id) setBrandId(brRes.data.data[0].id);
      }
      if (agRes.data.success) setAgents(agRes.data.data || []);
      if (accRes.data.success) setAccounts(accRes.data.data || []);
    } catch {
      notify.error('Gagal memuat data otomatisasi AI.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadAll();
  }, []);

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (selectedAccounts.length === 0) {
      notify.warning('Pilih minimal satu akun sosial media tujuan.');
      return;
    }
    setSaving(true);
    try {
      await api.post('/automations', {
        name: name.trim(),
        brand_id: brandId,
        ai_agent_id: agentId || null,
        approval_mode: approvalMode,
        topics: topicsInput.split(',').map((t) => t.trim()).filter(Boolean),
        target_account_ids: selectedAccounts,
        frequency_type: frequency,
        daily_limit: dailyLimit,
        timezone,
        monthly_credit_budget: budget ? Number(budget) : null,
      });
      notify.success('Workflow otomatisasi AI berhasil dibuat.');
      setModalOpen(false);
      setName('');
      setTopicsInput('');
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal membuat otomatisasi.');
    } finally {
      setSaving(false);
    }
  };

  const handleAction = async (id: string, action: 'pause' | 'resume' | 'stop' | 'trigger') => {
    try {
      const res = await api.post(`/automations/${id}/${action}`);
      notify.success(res.data.message || 'Aksi berhasil.');
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || `Gagal menjalankan aksi ${action}.`);
    }
  };

  const handleEmergencyStop = async () => {
    setEmergencyLoading(true);
    try {
      const res = await api.post('/automations/emergency-stop', { reason: 'Emergency stop via dashboard' });
      notify.warning(res.data.message || 'Semua otomatisasi dihentikan.');
      setEmergencyOpen(false);
      await loadAll();
    } catch {
      notify.error('Gagal mengeksekusi emergency stop.');
    } finally {
      setEmergencyLoading(false);
    }
  };

  const toggleAccount = (id: string) => {
    setSelectedAccounts((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  return (
    <div className="space-y-6">
      <div className="bg-white border border-slate-200 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-2xl font-extrabold text-slate-900">Autonomous AI Automation</h1>
            <Badge tone="green">Idempotent Guardrails</Badge>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Konfigurasikan alur kerja AI otonom dari riset topik, pembuatan konten, deteksi duplikasi, hingga antrean approval manual atau publikasi otomatis.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="danger" onClick={() => setEmergencyOpen(true)} icon={<ShieldAlert className="w-4 h-4" />}>
            Emergency Stop All
          </Button>
          <Button onClick={() => setModalOpen(true)} icon={<Plus className="w-4 h-4" />}>
            Buat Otomatisasi
          </Button>
        </div>
      </div>

      <div className="flex gap-2 border-b border-slate-200 pb-2">
        <button
          type="button"
          onClick={() => setTab('workflows')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold ${
            tab === 'workflows' ? 'bg-brand-600 text-white' : 'bg-white text-slate-600 border border-slate-200'
          }`}
        >
          <Zap className="w-4 h-4" />
          <span>Workflow Aktif ({automations.length})</span>
        </button>
        <button
          type="button"
          onClick={() => setTab('history')}
          className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold ${
            tab === 'history' ? 'bg-brand-600 text-white' : 'bg-white text-slate-600 border border-slate-200'
          }`}
        >
          <History className="w-4 h-4" />
          <span>Riwayat Eksekusi ({executions.length})</span>
        </button>
      </div>

      {loading ? (
        <div className="bg-white border border-slate-200 rounded-2xl p-10 text-center text-sm text-slate-500">Memuat otomatisasi...</div>
      ) : tab === 'workflows' ? (
        automations.length === 0 ? (
          <EmptyState
            icon={<Zap className="w-6 h-6" />}
            title="Belum Ada Workflow Otomatisasi"
            description="Buat aturan otomatisasi AI dengan mode Manual Approval (aman dengan review tim) atau Fully Autonomous."
            action={<Button onClick={() => setModalOpen(true)} icon={<Plus className="w-4 h-4" />}>Buat Workflow Pertama</Button>}
          />
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {automations.map((auto) => (
              <div key={auto.id} className="bg-white border border-slate-200 rounded-2xl p-5 flex flex-col justify-between shadow-sm space-y-4">
                <div>
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <h3 className="text-base font-bold text-slate-900">{auto.name}</h3>
                      <p className="text-xs text-slate-500 mt-0.5">
                        Brand: {auto.brand?.name} • Agent: {auto.agent?.name || 'Default AI'}
                      </p>
                    </div>
                    <Badge tone={auto.status === 'active' ? 'green' : auto.status === 'paused' ? 'amber' : 'rose'}>
                      {auto.status}
                    </Badge>
                  </div>

                  <div className="mt-3 flex flex-wrap gap-1.5">
                    <Badge tone={auto.approval_mode === 'manual_approval' ? 'blue' : 'green'}>
                      {auto.approval_mode === 'manual_approval' ? 'Manual Approval Queue' : 'Fully Autonomous'}
                    </Badge>
                    <Badge tone="neutral">{auto.frequency_type} (maks {auto.daily_limit}/hari)</Badge>
                    <Badge tone="neutral">{auto.timezone}</Badge>
                  </div>

                  <div className="mt-3 flex flex-wrap gap-1">
                    {(auto.topics || []).map((t, i) => (
                      <span key={i} className="text-[11px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded-md">{t}</span>
                    ))}
                  </div>
                </div>

                <div className="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-1.5 text-[11px] text-slate-500">
                    <Clock className="w-3.5 h-3.5" />
                    <span>Eksekusi: {auto.executions_count || 0}x</span>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    {auto.status === 'active' ? (
                      <>
                        <Button size="sm" onClick={() => handleAction(auto.id, 'trigger')} icon={<Play className="w-3.5 h-3.5" />}>
                          Jalankan
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => handleAction(auto.id, 'pause')} icon={<Pause className="w-3.5 h-3.5" />}>
                          Jeda
                        </Button>
                      </>
                    ) : (
                      <Button size="sm" variant="secondary" onClick={() => handleAction(auto.id, 'resume')} icon={<Play className="w-3.5 h-3.5" />}>
                        Aktifkan
                      </Button>
                    )}
                    {auto.status !== 'stopped' && (
                      <Button size="sm" variant="ghost" onClick={() => handleAction(auto.id, 'stop')} icon={<Square className="w-3.5 h-3.5 text-rose-600" />}>
                        Stop
                      </Button>
                    )}
                  </div>
                </div>
              </div>
            ))}
          </div>
        )
      ) : (
        <div className="space-y-3">
          {executions.length === 0 ? (
            <EmptyState icon={<History className="w-6 h-6" />} title="Belum Ada Riwayat Eksekusi" description="Jalankan workflow otomatisasi untuk melihat log 12 langkah dan rekomendasi optimasi AI." />
          ) : (
            executions.map((ex) => (
              <div key={ex.id} className="bg-white border border-slate-200 rounded-2xl p-4 space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <span className="text-sm font-bold text-slate-900">{ex.automation?.name || 'Automation'}</span>
                    <span className="text-xs text-slate-400 ml-2">{new Date(ex.created_at).toLocaleString('id-ID')}</span>
                  </div>
                  <Badge tone={ex.status === 'published' || ex.status === 'awaiting_approval' ? 'green' : ex.status === 'failed' ? 'rose' : 'amber'}>
                    {ex.status} (Langkah {ex.current_step}/12)
                  </Badge>
                </div>
                {ex.content_post && (
                  <div className="text-xs text-brand-700 flex items-center gap-1.5 font-semibold">
                    <CheckCircle2 className="w-3.5 h-3.5" />
                    <span>Konten: {ex.content_post.title} (Status: {ex.content_post.status})</span>
                  </div>
                )}
                {ex.error_message && (
                  <div className="text-xs text-rose-700 bg-rose-50 p-2 rounded-lg flex items-center gap-1.5">
                    <AlertTriangle className="w-3.5 h-3.5 shrink-0" />
                    <span>{ex.error_message}</span>
                  </div>
                )}
                {ex.recommendations?.length > 0 && (
                  <div className="text-xs bg-brand-50 border border-brand-100 rounded-xl p-2.5 text-brand-900">
                    <strong>Rekomendasi AI:</strong> {ex.recommendations.join(' • ')}
                  </div>
                )}
              </div>
            ))
          )}
        </div>
      )}

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title="Buat Workflow Otomatisasi AI" maxWidthClass="max-w-2xl">
        <form onSubmit={handleCreate} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Nama Otomatisasi</label>
              <input type="text" required value={name} onChange={(e) => setName(e.target.value)} placeholder="Contoh: Konten Edukasi Harian" className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Mode Persetujuan</label>
              <select value={approvalMode} onChange={(e) => setApprovalMode(e.target.value as any)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="manual_approval">Manual Approval (Masuk Antrean Review)</option>
                <option value="fully_autonomous">Fully Autonomous (Jadwal & Terbit Otomatis)</option>
              </select>
            </div>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Brand</label>
              <select required value={brandId} onChange={(e) => setBrandId(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                {brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </select>
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">AI Agent (Opsional)</label>
              <select value={agentId} onChange={(e) => setAgentId(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="">Default Engine</option>
                {agents.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
              </select>
            </div>
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Topik Konten (pisahkan dengan koma)</label>
            <input type="text" required value={topicsInput} onChange={(e) => setTopicsInput(e.target.value)} placeholder="Tips Produktivitas AI, Automasi Marketing, Studi Kasus SaaS" className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Akun Sosial Media Tujuan</label>
            {accounts.length === 0 ? (
              <p className="text-xs text-amber-700 bg-amber-50 p-2 rounded-lg">Hubungkan akun sosial media terlebih dahulu di menu Akun Terhubung.</p>
            ) : (
              <div className="flex flex-wrap gap-2">
                {accounts.map((acc) => (
                  <button
                    key={acc.id}
                    type="button"
                    onClick={() => toggleAccount(acc.id)}
                    className={`px-3 py-1.5 rounded-xl text-xs font-semibold border ${
                      selectedAccounts.includes(acc.id)
                        ? 'bg-brand-600 text-white border-brand-600'
                        : 'bg-white text-slate-700 border-slate-300'
                    }`}
                  >
                    {acc.account_name} ({acc.platform_code})
                  </button>
                ))}
              </div>
            )}
          </div>
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Frekuensi</label>
              <select value={frequency} onChange={(e) => setFrequency(e.target.value as any)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="hourly">Per Jam</option>
                <option value="daily">Harian</option>
                <option value="weekly">Mingguan</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Batas Harian</label>
              <input type="number" min={1} max={24} value={dailyLimit} onChange={(e) => setDailyLimit(Number(e.target.value))} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Timezone</label>
              <input type="text" value={timezone} onChange={(e) => setTimezone(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Budget Kredit/Bln</label>
              <input type="number" min={10} placeholder="Opsional" value={budget} onChange={(e) => setBudget(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
          </div>
          <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <Button variant="outline" onClick={() => setModalOpen(false)}>Batal</Button>
            <Button type="submit" loading={saving}>Simpan Otomatisasi</Button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={emergencyOpen}
        onClose={() => setEmergencyOpen(false)}
        onConfirm={handleEmergencyStop}
        loading={emergencyLoading}
        title="Konfirmasi Emergency Stop"
        message="Tindakan ini akan langsung menghentikan seluruh otomatisasi aktif dan membatalkan eksekusi yang sedang mengantre di workspace ini."
        confirmLabel="Hentikan Semua Sekarang"
        danger
      />
    </div>
  );
};
