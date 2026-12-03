import React, { useState, useEffect } from 'react';
import {
  Users,
  DollarSign,
  Activity,
  ShieldAlert,
  CheckCircle2,
  RefreshCw,
  Search,
  Server,
  HardDrive,
  Cpu,
  Flag,
  MessageSquare,
  Send,
  Building2,
  Layers,
  Sparkles,
  Key,
  FileSearch,
  ListChecks,
  Settings,
  RotateCcw
} from 'lucide-react';
import api from '../../services/api';

interface AdminKpiData {
  total_tenants: number;
  total_users: number;
  total_published_posts: number;
  mrr: number;
  arr: number;
  total_ai_credits_used: number;
  pending_tickets: number;
  growth_rate: number;
}

interface TenantItem {
  id: string;
  name: string;
  slug: string;
  status: string;
  created_at: string;
  users_count: number;
  quota?: {
    used_brands: number;
    used_social_accounts: number;
    used_team_members: number;
    used_monthly_posts: number;
    used_storage_bytes: number;
  };
}

interface SystemHealthData {
  database: { status: string; latency_ms: number; engine: string };
  redis: { status: string; latency_ms: number; service: string };
  storage: { status: string; driver: string };
  workers: { status: string; active_queues_count: number; queues: string[] };
  timestamp: string;
}

interface FeatureFlagItem {
  id: string;
  name: string;
  description: string;
  is_globally_enabled: boolean;
  enabled_company_ids: string[];
}

interface AdminTicketItem {
  id: string;
  ticket_number: string;
  subject: string;
  category: string;
  priority: string;
  status: string;
  created_at: string;
  company: { name: string; slug: string };
  user: { name: string; email: string };
  replies: Array<{
    id: string;
    is_staff_reply: boolean;
    message: string;
    created_at: string;
    user: { name: string };
  }>;
}

interface CmsSectionItem {
  id: string;
  section_key: string;
  title: string;
  content_payload: any;
  is_active: boolean;
}

interface AIProviderItem {
  id: string;
  name: string;
  display_name: string;
  api_base_url: string;
  is_active: boolean;
  has_api_key: boolean;
  api_key_masked: string | null;
  models: Array<{
    id: string;
    model_code: string;
    display_name: string;
    token_credit_ratio: number;
    is_active: boolean;
  }>;
}

export const SuperAdminDashboardView: React.FC = () => {
  const [activeTab, setActiveTab] = useState<'kpi' | 'tenants' | 'health' | 'flags' | 'credentials' | 'cms' | 'tickets' | 'audit_logs' | 'queues' | 'settings'>('kpi');
  
  const [kpis, setKpis] = useState<AdminKpiData | null>(null);
  const [tenants, setTenants] = useState<TenantItem[]>([]);
  const [health, setHealth] = useState<SystemHealthData | null>(null);
  const [flags, setFlags] = useState<FeatureFlagItem[]>([]);
  const [tickets, setTickets] = useState<AdminTicketItem[]>([]);
  const [cmsSections, setCmsSections] = useState<CmsSectionItem[]>([]);
  const [auditLogs, setAuditLogs] = useState<any[]>([]);
  const [queueJobs, setQueueJobs] = useState<any[]>([]);
  const [systemSettings, setSystemSettings] = useState<Array<{ key: string; value: any; description?: string }>>([]);
  const [settingKeyInput, setSettingKeyInput] = useState('');
  const [settingValInput, setSettingValInput] = useState('');
  const [settingDescInput, setSettingDescInput] = useState('');

  // AI Master Engine state
  const [aiProviders, setAiProviders] = useState<AIProviderItem[]>([]);
  const [selectedAiProvider, setSelectedAiProvider] = useState<string>('gemini');
  const [aiApiKey, setAiApiKey] = useState<string>('');
  const [aiBaseUrl, setAiBaseUrl] = useState<string>('');

  const [loading, setLoading] = useState<boolean>(true);
  const [actionLoading, setActionLoading] = useState<boolean>(false);
  const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  // Tenant search & override modal
  const [tenantSearch, setTenantSearch] = useState<string>('');
  const [selectedTenantForQuota, setSelectedTenantForQuota] = useState<TenantItem | null>(null);
  const [overrideBrands, setOverrideBrands] = useState<number>(0);
  const [overrideAccounts, setOverrideAccounts] = useState<number>(0);

  // Ticket reply modal
  const [selectedTicket, setSelectedTicket] = useState<AdminTicketItem | null>(null);
  const [replyMessage, setReplyMessage] = useState<string>('');

  // CMS editing modal
  const [editingCms, setEditingCms] = useState<CmsSectionItem | null>(null);
  const [cmsTitle, setCmsTitle] = useState<string>('');
  const [cmsPayloadJson, setCmsPayloadJson] = useState<string>('{}');
  const [cmsIsActive, setCmsIsActive] = useState<boolean>(true);

  // OAuth master credential state
  const [oauthPlatform, setOauthPlatform] = useState<string>('instagram');
  const [clientId, setClientId] = useState<string>('');
  const [clientSecret, setClientSecret] = useState<string>('');

  useEffect(() => {
    fetchInitialData();
  }, []);

  const fetchInitialData = async () => {
    setLoading(true);
    try {
      const [resKpis, resTenants, resHealth, resFlags, resTickets, resCms, resAi, resAudit, resQueues, resSettings] = await Promise.all([
        api.get('/admin/kpis'),
        api.get('/admin/companies'),
        api.get('/admin/system/health'),
        api.get('/admin/feature-flags'),
        api.get('/admin/tickets'),
        api.get('/admin/cms/sections'),
        api.get('/admin/ai-providers'),
        api.get('/admin/audit-logs').catch(() => null),
        api.get('/admin/queue-jobs').catch(() => null),
        api.get('/admin/system-settings').catch(() => null),
      ]);

      if (resKpis.data.success) setKpis(resKpis.data.data);
      if (resTenants.data.success) setTenants(resTenants.data.data?.data || resTenants.data.data || []);
      if (resHealth.data.success) setHealth(resHealth.data.data);
      if (resFlags.data.success) setFlags(resFlags.data.data);
      if (resTickets.data.success) setTickets(resTickets.data.data?.data || resTickets.data.data || []);
      if (resCms.data.success) setCmsSections(resCms.data.data);
      if (resAi.data.success) setAiProviders(resAi.data.data);
      if (resAudit?.data?.success) setAuditLogs(resAudit.data.data?.data || resAudit.data.data || []);
      if (resQueues?.data?.success) setQueueJobs(resQueues.data.data?.data || resQueues.data.data || []);
      if (resSettings?.data?.success) setSystemSettings(resSettings.data.data || []);
    } catch (err) {
      console.error('Failed to load Super Admin data', err);
    } finally {
      setLoading(false);
    }
  };

  const handleRetryQueueJob = async (jobId: string) => {
    setActionLoading(true);
    try {
      const res = await api.post(`/admin/queue-jobs/${jobId}/retry`);
      if (res.data.success) {
        setQueueJobs((prev) => prev.map((j) => (j.id === jobId ? { ...j, status: 'queued', error_message: null } : j)));
        setFeedback({ type: 'success', message: 'Job antrean berhasil dijadwalkan ulang.' });
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menjadwalkan ulang job.' });
    } finally {
      setActionLoading(false);
    }
  };

  const handleSaveSystemSetting = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!settingKeyInput.trim()) return;
    setActionLoading(true);
    try {
      let parsedVal: any = settingValInput;
      try {
        parsedVal = JSON.parse(settingValInput);
      } catch {
        // Use string value if not JSON
      }
      const res = await api.put('/admin/system-settings', {
        key: settingKeyInput.trim(),
        value: parsedVal,
        description: settingDescInput.trim() || undefined,
      });
      if (res.data.success) {
        setFeedback({ type: 'success', message: `Pengaturan [${settingKeyInput}] tersimpan.` });
        setSettingKeyInput('');
        setSettingValInput('');
        setSettingDescInput('');
        const refreshed = await api.get('/admin/system-settings');
        if (refreshed.data.success) setSystemSettings(refreshed.data.data || []);
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menyimpan system setting.' });
    } finally {
      setActionLoading(false);
    }
  };

  const handleSaveAiKey = async (e: React.FormEvent) => {
    e.preventDefault();
    setActionLoading(true);
    setFeedback(null);
    try {
      const res = await api.put(`/admin/ai-providers/${selectedAiProvider}`, {
        api_key: aiApiKey || undefined,
        api_base_url: aiBaseUrl || undefined,
        is_active: true,
      });
      if (res.data.success) {
        setFeedback({ type: 'success', message: `Master API Key [${selectedAiProvider.toUpperCase()}] berhasil disimpan dan dienkripsi AES-256.` });
        setAiApiKey('');
        const refreshed = await api.get('/admin/ai-providers');
        if (refreshed.data.success) {
          setAiProviders(refreshed.data.data);
        }
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menyimpan API Key AI.' });
    } finally {
      setActionLoading(false);
    }
  };

  const handleToggleTenantStatus = async (tenantId: string, currentStatus: string) => {
    setActionLoading(true);
    const newStatus = currentStatus === 'active' ? 'suspended' : 'active';
    try {
      const res = await api.put(`/admin/companies/${tenantId}/status`, { status: newStatus });
      if (res.data.success) {
        setTenants(tenants.map(t => t.id === tenantId ? { ...t, status: newStatus } : t));
        setFeedback({ type: 'success', message: `Status tenant berhasil diubah menjadi ${newStatus}.` });
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal mengubah status tenant.' });
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const handleSaveQuotaOverride = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedTenantForQuota) return;

    setActionLoading(true);
    try {
      const res = await api.put(`/admin/companies/${selectedTenantForQuota.id}/quota`, {
        used_brands: overrideBrands,
        used_social_accounts: overrideAccounts,
      });

      if (res.data.success) {
        setFeedback({ type: 'success', message: `Kuota penggunaan tenant [${selectedTenantForQuota.name}] berhasil di-override.` });
        setSelectedTenantForQuota(null);
        fetchInitialData();
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal memperbarui kuota tenant.' });
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const handleToggleFlag = async (name: string, currentState: boolean) => {
    setActionLoading(true);
    try {
      const res = await api.put(`/admin/feature-flags/${name}`, {
        is_globally_enabled: !currentState,
      });

      if (res.data.success) {
        setFlags(flags.map(f => f.name === name ? { ...f, is_globally_enabled: !currentState } : f));
        setFeedback({ type: 'success', message: `Feature flag [${name}] berhasil diubah.` });
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal mengubah feature flag.' });
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const handleSendTicketReply = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedTicket || !replyMessage.trim()) return;

    setActionLoading(true);
    try {
      const res = await api.post(`/admin/tickets/${selectedTicket.id}/reply`, {
        message: replyMessage,
      });

      if (res.data.success) {
        setFeedback({ type: 'success', message: 'Balasan staf berhasil dikirimkan.' });
        setReplyMessage('');
        fetchInitialData();
        setSelectedTicket(null);
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal mengirim balasan tiket.' });
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const handleUpdateTicketStatus = async (ticketId: string, status: string) => {
    setActionLoading(true);
    try {
      const res = await api.put(`/admin/tickets/${ticketId}/status`, { status });
      if (res.data.success) {
        setTickets(tickets.map(t => t.id === ticketId ? { ...t, status } : t));
        setFeedback({ type: 'success', message: `Status tiket diubah ke ${status}.` });
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal memperbarui status tiket.' });
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const handleSaveMasterCredentials = async (e: React.FormEvent) => {
    e.preventDefault();
    setActionLoading(true);
    try {
      const res = await api.put(`/admin/oauth-credentials/${oauthPlatform}`, {
        client_id: clientId,
        client_secret: clientSecret,
        app_name: `AwakAi Official ${oauthPlatform.toUpperCase()}`,
      });

      if (res.data.success) {
        setFeedback({ type: 'success', message: `Kredensial master ${oauthPlatform} berhasil disimpan dan dienkripsi AES-256.` });
        setClientId('');
        setClientSecret('');
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menyimpan kredensial.' });
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const openEditCms = (section: CmsSectionItem) => {
    setEditingCms(section);
    setCmsTitle(section.title || '');
    setCmsPayloadJson(JSON.stringify(section.content_payload ?? {}, null, 2));
    setCmsIsActive(Boolean(section.is_active));
  };

  const handleSaveCmsSection = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingCms) return;

    let parsedPayload: Record<string, any>;
    try {
      parsedPayload = JSON.parse(cmsPayloadJson || '{}');
    } catch {
      setFeedback({ type: 'error', message: 'Format JSON Content Payload tidak valid.' });
      return;
    }

    setActionLoading(true);
    try {
      const res = await api.put(`/admin/cms/sections/${editingCms.section_key}`, {
        title: cmsTitle,
        content_payload: parsedPayload,
        is_active: cmsIsActive,
      });
      if (res.data.success) {
        setCmsSections((prev) =>
          prev.map((s) =>
            s.section_key === editingCms.section_key
              ? { ...s, title: cmsTitle, content_payload: parsedPayload, is_active: cmsIsActive }
              : s
          )
        );
        setFeedback({ type: 'success', message: `CMS Section [${editingCms.section_key}] berhasil diperbarui.` });
        setEditingCms(null);
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menyimpan CMS section.' });
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const formatRupiah = (val: number): string => {
    return 'Rp ' + Number(val).toLocaleString('id-ID');
  };

  const filteredTenants = tenants.filter(t => 
    t.name.toLowerCase().includes(tenantSearch.toLowerCase()) || 
    t.slug.toLowerCase().includes(tenantSearch.toLowerCase())
  );

  return (
    <div className="space-y-6 max-w-7xl mx-auto pb-16">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-gradient-to-r from-brand-950 via-brand-900 to-emerald-900 p-6 rounded-3xl text-white shadow-xl border border-slate-800">
        <div>
          <div className="flex items-center gap-2.5">
            <div className="w-8 h-8 rounded-xl bg-brand-500/20 text-brand-400 flex items-center justify-center border border-brand-500/30">
              <ShieldAlert className="w-4 h-4" />
            </div>
            <h1 className="text-2xl font-black tracking-tight">Super Admin Control Plane</h1>
            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-rose-500/20 text-rose-300 border border-rose-500/30">
              Master Root
            </span>
          </div>
          <p className="text-xs text-slate-400 mt-1">
            Pusat kendali seluruh tenant, pemantauan sistem multi-tenant, manajemen kredensial master, dan helpdesk.
          </p>
        </div>

        <button
          onClick={fetchInitialData}
          disabled={loading}
          className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-slate-200 text-xs font-bold transition-all border border-white/10"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-brand-400' : ''}`} />
          <span>Refresh Matrix</span>
        </button>
      </div>

      {/* Feedback Toast */}
      {feedback && (
        <div
          className={`px-4 py-3 rounded-2xl text-xs font-semibold flex items-center justify-between animate-fade-in shadow-sm border ${
            feedback.type === 'error'
              ? 'bg-rose-50 border-rose-200 text-rose-800'
              : 'bg-emerald-50 border-emerald-200 text-emerald-800'
          }`}
        >
          <div className="flex items-center gap-2">
            <CheckCircle2 className={`w-4 h-4 ${feedback.type === 'error' ? 'text-rose-600' : 'text-emerald-600'}`} />
            <span>{feedback.message}</span>
          </div>
          <button
            onClick={() => setFeedback(null)}
            className={`font-bold ${feedback.type === 'error' ? 'text-rose-700 hover:text-rose-900' : 'text-emerald-700 hover:text-emerald-900'}`}
          >
            ×
          </button>
        </div>
      )}

      {/* Navigation Sub-Tabs */}
      <div className="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-none text-xs font-bold">
        {[
          { key: 'kpi', label: 'Global Overview', icon: Activity },
          { key: 'tenants', label: 'Manajemen Tenant', icon: Building2 },
          { key: 'health', label: 'System Health', icon: Server },
          { key: 'flags', label: 'Feature Flags', icon: Flag },
          { key: 'credentials', label: 'Kredensial Master', icon: ShieldAlert },
          { key: 'tickets', label: `Helpdesk (${kpis?.pending_tickets ?? tickets.filter(t => t.status === 'open' || t.status === 'in_progress').length})`, icon: MessageSquare },
          { key: 'cms', label: 'CMS Landing Page', icon: Layers },
          { key: 'queues', label: 'Queue & Jobs', icon: ListChecks },
          { key: 'audit_logs', label: 'Audit Logs', icon: FileSearch },
          { key: 'settings', label: 'System Settings', icon: Settings },
        ].map(tab => (
          <button
            key={tab.key}
            onClick={() => setActiveTab(tab.key as any)}
            className={`px-4 py-2.5 rounded-xl transition-all shrink-0 flex items-center gap-2 ${
              activeTab === tab.key
                ? 'bg-navy-900 text-white shadow-md'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }`}
          >
            <tab.icon className="w-3.5 h-3.5" />
            <span>{tab.label}</span>
          </button>
        ))}
      </div>

      {/* TAB 1: Global KPIs */}
      {activeTab === 'kpi' && kpis && (
        <div className="space-y-6">
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
              <span className="text-xs font-semibold text-slate-400 block">Total Tenant Perusahaan</span>
              <div className="text-2xl font-black text-navy-900 mt-2 flex items-center justify-between">
                <span>{kpis.total_tenants.toLocaleString('id-ID')}</span>
                <Building2 className="w-6 h-6 text-brand-500 bg-brand-50 p-1 rounded-lg" />
              </div>
              <span className="text-[11px] text-emerald-600 font-bold mt-1 block">+{kpis.growth_rate}% bulan ini</span>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
              <span className="text-xs font-semibold text-slate-400 block">Monthly Recurring Revenue (MRR)</span>
              <div className="text-2xl font-black text-navy-900 mt-2 flex items-center justify-between">
                <span>{formatRupiah(kpis.mrr)}</span>
                <DollarSign className="w-6 h-6 text-emerald-600 bg-emerald-50 p-1 rounded-lg" />
              </div>
              <span className="text-[11px] text-slate-400 font-medium mt-1 block">ARR: {formatRupiah(kpis.arr)}</span>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
              <span className="text-xs font-semibold text-slate-400 block">Total Konten Terpublikasi</span>
              <div className="text-2xl font-black text-navy-900 mt-2 flex items-center justify-between">
                <span>{kpis.total_published_posts.toLocaleString('id-ID')}</span>
                <Activity className="w-6 h-6 text-sky-500 bg-sky-50 p-1 rounded-lg" />
              </div>
              <span className="text-[11px] text-slate-400 font-medium mt-1 block">Lintas 6 platform resmi</span>
            </div>

            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
              <span className="text-xs font-semibold text-slate-400 block">Total Pengguna Terdaftar</span>
              <div className="text-2xl font-black text-navy-900 mt-2 flex items-center justify-between">
                <span>{kpis.total_users.toLocaleString('id-ID')}</span>
                <Users className="w-6 h-6 text-teal-500 bg-teal-50 p-1 rounded-lg" />
              </div>
              <span className="text-[11px] text-slate-400 font-medium mt-1 block">
                AI Credits: {kpis.total_ai_credits_used.toLocaleString('id-ID')} • Tiket Terbuka: {kpis.pending_tickets}
              </span>
            </div>
          </div>
        </div>
      )}

      {/* TAB 2: Tenant Management */}
      {activeTab === 'tenants' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h3 className="text-base font-bold text-navy-900">Daftar Tenant Sistem</h3>
            <div className="relative w-full sm:w-64">
              <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                placeholder="Cari nama / slug..."
                value={tenantSearch}
                onChange={e => setTenantSearch(e.target.value)}
                className="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-xs text-left">
              <thead>
                <tr className="border-b border-slate-200 text-slate-400 font-semibold">
                  <th className="pb-3">Perusahaan</th>
                  <th className="pb-3">Pengguna</th>
                  <th className="pb-3">Status</th>
                  <th className="pb-3">Pemakaian Brand</th>
                  <th className="pb-3">Pemakaian Akun</th>
                  <th className="pb-3 text-right">Aksi Super Admin</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredTenants.map(t => (
                  <tr key={t.id} className="hover:bg-slate-50/50">
                    <td className="py-3.5">
                      <div className="font-bold text-navy-900">{t.name}</div>
                      <div className="text-[11px] text-slate-400 font-mono">{t.slug}</div>
                    </td>
                    <td className="py-3.5 text-slate-600">{t.users_count} anggota</td>
                    <td className="py-3.5">
                      <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                        t.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'
                      }`}>
                        {t.status}
                      </span>
                    </td>
                    <td className="py-3.5 text-slate-600">{t.quota?.used_brands ?? 0} brand</td>
                    <td className="py-3.5 text-slate-600">{t.quota?.used_social_accounts ?? 0} akun</td>
                    <td className="py-3.5 text-right space-x-2">
                      <button
                        onClick={() => {
                          setSelectedTenantForQuota(t);
                          setOverrideBrands(t.quota?.used_brands ?? 0);
                          setOverrideAccounts(t.quota?.used_social_accounts ?? 0);
                        }}
                        className="px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-[11px] font-bold"
                      >
                        Override Kuota
                      </button>
                      <button
                        onClick={() => handleToggleTenantStatus(t.id, t.status)}
                        disabled={actionLoading}
                        className={`px-2.5 py-1 rounded-lg text-[11px] font-bold ${
                          t.status === 'active'
                            ? 'bg-rose-50 text-rose-700 hover:bg-rose-100'
                            : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                        }`}
                      >
                        {t.status === 'active' ? 'Suspend' : 'Aktifkan'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* TAB 3: System Health */}
      {activeTab === 'health' && health && (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <Server className="w-5 h-5 text-brand-600" />
                <h4 className="font-bold text-navy-900 text-sm">PostgreSQL Database</h4>
              </div>
              <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                {health.database.status}
              </span>
            </div>
            <div className="text-xs text-slate-500 space-y-1">
              <div>Engine: <strong>{health.database.engine}</strong></div>
              <div>Latency: <strong>{health.database.latency_ms} ms</strong></div>
            </div>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <Cpu className="w-5 h-5 text-rose-600" />
                <h4 className="font-bold text-navy-900 text-sm">Redis & Horizon Workers</h4>
              </div>
              <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                {health.redis.status}
              </span>
            </div>
            <div className="text-xs text-slate-500 space-y-1">
              <div>Service: <strong>{health.redis.service}</strong></div>
              <div>Active Platform Queues: <strong>{health.workers.active_queues_count}</strong></div>
            </div>
          </div>

          <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <HardDrive className="w-5 h-5 text-sky-600" />
                <h4 className="font-bold text-navy-900 text-sm">Object Storage Engine</h4>
              </div>
              <span className="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                {health.storage.status}
              </span>
            </div>
            <div className="text-xs text-slate-500 space-y-1">
              <div>Driver: <strong>{health.storage.driver}</strong></div>
              <div>Storage Mode: <strong>MinIO / Local Compatible</strong></div>
            </div>
          </div>
        </div>
      )}

      {/* TAB 4: Feature Flags */}
      {activeTab === 'flags' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
          <h3 className="text-base font-bold text-navy-900">Dynamic Feature Flags Control</h3>
          <div className="divide-y divide-slate-100">
            {flags.map(f => (
              <div key={f.id} className="py-4 flex items-center justify-between gap-4">
                <div>
                  <div className="font-mono font-bold text-xs text-navy-900">{f.name}</div>
                  <div className="text-[11px] text-slate-500 mt-0.5">{f.description}</div>
                </div>
                <button
                  onClick={() => handleToggleFlag(f.name, f.is_globally_enabled)}
                  disabled={actionLoading}
                  className={`w-12 h-6 rounded-full transition-all relative p-0.5 ${
                    f.is_globally_enabled ? 'bg-brand-600' : 'bg-slate-200'
                  }`}
                >
                  <div className={`w-5 h-5 rounded-full bg-white transition-all ${
                    f.is_globally_enabled ? 'translate-x-6' : 'translate-x-0'
                  }`} />
                </button>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* TAB 5: Master Credentials (AI Engine & OAuth) */}
      {activeTab === 'credentials' && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Card 1: Master AI Engine & API Keys */}
          <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-5">
            <div>
              <div className="flex items-center gap-2">
                <Sparkles className="w-5 h-5 text-brand-600" />
                <h3 className="text-base font-bold text-navy-900">Master AI Providers & API Keys</h3>
              </div>
              <p className="text-xs text-slate-500 mt-1">
                Kredensial API Key ini digunakan oleh seluruh tenant platform AwakAi untuk AI Studio, peracik konten URL, dan video multimodal. Disimpan dengan enkripsi AES-256-CBC.
              </p>
            </div>

            {/* Provider status pills */}
            <div className="grid grid-cols-2 gap-3">
              {aiProviders.map(p => (
                <div key={p.id} className="p-3 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-between">
                  <div>
                    <span className="font-bold text-xs text-navy-900 block">{p.display_name}</span>
                    <span className="text-[10px] text-slate-500 block font-mono mt-0.5">
                      {p.api_key_masked || (p.has_api_key ? 'Terkonfigurasi (.env)' : 'Key Belum Diisi')}
                    </span>
                  </div>
                  <span className={`w-2.5 h-2.5 rounded-full ${p.has_api_key ? 'bg-emerald-500' : 'bg-amber-400'}`} />
                </div>
              ))}
            </div>

            <form onSubmit={handleSaveAiKey} className="space-y-3.5 pt-2 border-t border-slate-100">
              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Pilih AI Provider</label>
                <select
                  value={selectedAiProvider}
                  onChange={e => setSelectedAiProvider(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 outline-none"
                >
                  <option value="gemini">Google Gemini AI (Direkomendasikan: Multimodal & Cepat)</option>
                  <option value="openai">OpenAI (GPT-4o & GPT-4o Mini)</option>
                </select>
              </div>

              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">
                  API Key ({selectedAiProvider === 'gemini' ? 'Google AI Studio Key' : 'OpenAI Secret Key'})
                </label>
                <div className="relative">
                  <input
                    type="password"
                    required
                    value={aiApiKey}
                    onChange={e => setAiApiKey(e.target.value)}
                    placeholder={selectedAiProvider === 'gemini' ? 'AIzaSy...' : 'sk-proj-...'}
                    className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-brand-500 outline-none"
                  />
                </div>
                <span className="text-[10px] text-slate-400 mt-1 block">
                  Key akan langsung dienkripsi menggunakan AES-256-CBC sebelum disimpan ke database.
                </span>
              </div>

              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Custom API Base URL (Opsional)</label>
                <input
                  type="url"
                  value={aiBaseUrl}
                  onChange={e => setAiBaseUrl(e.target.value)}
                  placeholder={selectedAiProvider === 'gemini' ? 'https://generativelanguage.googleapis.com/v1beta' : 'https://api.openai.com/v1'}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-brand-500 outline-none"
                />
              </div>

              <button
                type="submit"
                disabled={actionLoading || !aiApiKey}
                className="w-full px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 disabled:opacity-50 text-white font-bold text-xs shadow-md transition-all flex items-center justify-center gap-2"
              >
                <Key className="w-3.5 h-3.5" />
                <span>Simpan & Enkripsi Master AI Key</span>
              </button>
            </form>
          </div>

          {/* Card 2: Master Social Media OAuth Credentials */}
          <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <div>
              <div className="flex items-center gap-2">
                <ShieldAlert className="w-5 h-5 text-brand-600" />
                <h3 className="text-base font-bold text-navy-900">Master OAuth Credentials Configuration</h3>
              </div>
              <p className="text-xs text-slate-500 mt-1">
                Kredensial Client ID & Client Secret global ini disimpan dengan enkripsi AES-256-CBC untuk proses OAuth tenant.
              </p>
            </div>

            <form onSubmit={handleSaveMasterCredentials} className="space-y-3.5">
              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Pilih Platform</label>
                <select
                  value={oauthPlatform}
                  onChange={e => setOauthPlatform(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 outline-none"
                >
                  <option value="instagram">Instagram Business (Meta OAuth)</option>
                  <option value="facebook">Facebook Pages (Meta OAuth)</option>
                  <option value="youtube">YouTube (Google OAuth)</option>
                  <option value="tiktok">TikTok Content Posting API</option>
                  <option value="linkedin">LinkedIn Share API</option>
                  <option value="telegram">Telegram Official Bot API</option>
                </select>
              </div>

              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Client ID</label>
                <input
                  type="text"
                  required
                  value={clientId}
                  onChange={e => setClientId(e.target.value)}
                  placeholder="Client ID resmi dari platform developer portal..."
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 outline-none"
                />
              </div>

              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Client Secret</label>
                <input
                  type="password"
                  required
                  value={clientSecret}
                  onChange={e => setClientSecret(e.target.value)}
                  placeholder="Client Secret (Akan dienkripsi otomatis)..."
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 outline-none"
                />
              </div>

              <button
                type="submit"
                disabled={actionLoading}
                className="w-full px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold text-xs shadow-md transition-all flex items-center justify-center gap-2"
              >
                <Key className="w-3.5 h-3.5" />
                <span>Simpan & Enkripsi Kredensial OAuth</span>
              </button>
            </form>
          </div>
        </div>
      )}

      {/* TAB 6: Helpdesk Admin Desk */}
      {activeTab === 'tickets' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
          <h3 className="text-base font-bold text-navy-900">Admin Helpdesk Support Desk</h3>

          <div className="divide-y divide-slate-100">
            {tickets.map(tk => (
              <div key={tk.id} className="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="font-mono font-bold text-xs text-brand-600">{tk.ticket_number}</span>
                    <span className={`px-2 py-0.5 rounded text-[10px] font-bold ${
                      tk.status === 'open' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-slate-100 text-slate-600'
                    }`}>
                      {tk.status}
                    </span>
                    <span className="text-[11px] text-slate-400">Prioritas: {tk.priority}</span>
                  </div>
                  <h4 className="text-sm font-bold text-navy-900 mt-1">{tk.subject}</h4>
                  <div className="text-[11px] text-slate-400 mt-0.5">
                    Tenant: <strong>{tk.company.name}</strong> • Pengirim: {tk.user.name} ({tk.user.email})
                  </div>
                </div>

                <div className="flex items-center gap-2">
                  <button
                    onClick={() => setSelectedTicket(tk)}
                    className="px-3 py-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-sm"
                  >
                    Buka Utas & Balas
                  </button>
                  {tk.status !== 'resolved' && (
                    <button
                      onClick={() => handleUpdateTicketStatus(tk.id, 'resolved')}
                      className="px-3 py-1.5 rounded-xl border border-emerald-300 bg-emerald-50 text-emerald-800 text-xs font-bold hover:bg-emerald-100"
                    >
                      Selesaikan
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* TAB 7: CMS Sections */}
      {activeTab === 'cms' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
          <h3 className="text-base font-bold text-navy-900">Landing Page CMS Sections</h3>
          <div className="divide-y divide-slate-100">
            {cmsSections.map(s => (
              <div key={s.id} className="py-3.5 flex items-center justify-between gap-4">
                <div className="min-w-0">
                  <div className="font-mono text-xs font-bold text-brand-600 uppercase">{s.section_key}</div>
                  <div className="text-xs font-bold text-navy-900 truncate">{s.title}</div>
                  {s.content_payload?.subtitle && (
                    <div className="text-[11px] text-slate-500 truncate mt-0.5">{s.content_payload.subtitle}</div>
                  )}
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <span
                    className={`px-2.5 py-1 rounded-full text-[10px] font-bold ${
                      s.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
                    }`}
                  >
                    {s.is_active ? 'Aktif' : 'Nonaktif'}
                  </span>
                  <button
                    type="button"
                    onClick={() => openEditCms(s)}
                    className="px-3 py-1.5 rounded-xl border border-slate-200 hover:bg-slate-50 text-xs font-bold text-slate-700"
                  >
                    Edit
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* TAB 8: Global Queue & Publishing Jobs Monitor */}
      {activeTab === 'queues' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
          <h3 className="text-base font-bold text-navy-900">Monitor Antrean &amp; Publishing Jobs Lintas Tenant</h3>
          {queueJobs.length === 0 ? (
            <p className="text-xs text-slate-400 py-8 text-center">Belum ada publishing job yang tercatat.</p>
          ) : (
            <div className="divide-y divide-slate-100 text-xs">
              {queueJobs.map((job: any) => (
                <div key={job.id} className="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-bold text-navy-900">{job.post?.title || 'Postingan'}</span>
                      <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${
                        job.status === 'success' ? 'bg-emerald-50 text-emerald-700' :
                        job.status === 'failed' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700'
                      }`}>{job.status}</span>
                    </div>
                    <div className="text-[11px] text-slate-500 mt-0.5">
                      Tenant: {job.company?.name || '-'} &bull; Akun: {job.social_account?.account_name || '-'}
                    </div>
                    {job.error_message && <p className="text-[11px] text-rose-600 mt-0.5">{job.error_message}</p>}
                  </div>
                  {job.status === 'failed' && (
                    <button
                      type="button"
                      disabled={actionLoading}
                      onClick={() => handleRetryQueueJob(job.id)}
                      className="px-3 py-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold flex items-center gap-1 self-start sm:self-center"
                    >
                      <RotateCcw className="w-3.5 h-3.5" />
                      <span>Retry Job</span>
                    </button>
                  )}
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* TAB 9: Global Audit Logs Explorer */}
      {activeTab === 'audit_logs' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
          <h3 className="text-base font-bold text-navy-900">Global Platform Audit Logs</h3>
          {auditLogs.length === 0 ? (
            <p className="text-xs text-slate-400 py-8 text-center">Belum ada aktivitas audit log yang tercatat.</p>
          ) : (
            <div className="divide-y divide-slate-100 text-xs">
              {auditLogs.map((log: any) => (
                <div key={log.id} className="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div>
                    <span className="font-mono font-bold text-brand-700">{log.action}</span>
                    <span className="text-slate-500 ml-2">({log.target_entity || 'system'})</span>
                    <div className="text-[11px] text-slate-500 mt-0.5">
                      Tenant: <strong>{log.company?.name || 'Global'}</strong> &bull; Aktor: {log.actor?.name || 'System'} ({log.actor?.email || '-'})
                    </div>
                  </div>
                  <span className="text-[11px] text-slate-400 font-mono">
                    {new Date(log.created_at).toLocaleString('id-ID')}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* TAB 10: Global System Settings */}
      {activeTab === 'settings' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-5">
          <h3 className="text-base font-bold text-navy-900">Pengaturan Sistem Global</h3>
          <form onSubmit={handleSaveSystemSetting} className="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">Key</label>
              <input
                type="text"
                required
                value={settingKeyInput}
                onChange={(e) => setSettingKeyInput(e.target.value)}
                placeholder="maintenance_mode"
                className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
              />
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">Value (JSON/Text)</label>
              <input
                type="text"
                required
                value={settingValInput}
                onChange={(e) => setSettingValInput(e.target.value)}
                placeholder='{"enabled": false}'
                className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
              />
            </div>
            <div>
              <label className="block text-[11px] font-bold text-slate-600 mb-1">Deskripsi</label>
              <input
                type="text"
                value={settingDescInput}
                onChange={(e) => setSettingDescInput(e.target.value)}
                placeholder="Keterangan singkat"
                className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
              />
            </div>
            <button
              type="submit"
              disabled={actionLoading}
              className="px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold"
            >
              Simpan Setting
            </button>
          </form>

          <div className="divide-y divide-slate-100 text-xs">
            {systemSettings.map((s) => (
              <div key={s.key} className="py-2.5 flex items-center justify-between gap-4">
                <div>
                  <div className="font-mono font-bold text-navy-900">{s.key}</div>
                  {s.description && <div className="text-[11px] text-slate-500">{s.description}</div>}
                </div>
                <code className="px-2.5 py-1 bg-slate-100 rounded-lg text-[11px] text-slate-700">
                  {JSON.stringify(s.value)}
                </code>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* CMS Edit Modal */}
      {editingCms && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 backdrop-blur-sm p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 animate-fade-in">
            <h4 className="text-sm font-bold text-navy-900 mb-1">Edit CMS Section</h4>
            <p className="text-xs font-mono text-brand-600 uppercase mb-4">{editingCms.section_key}</p>

            <form onSubmit={handleSaveCmsSection} className="space-y-3">
              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Judul Section</label>
                <input
                  type="text"
                  required
                  value={cmsTitle}
                  onChange={e => setCmsTitle(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
                />
              </div>

              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Content Payload (JSON)</label>
                <textarea
                  rows={8}
                  value={cmsPayloadJson}
                  onChange={e => setCmsPayloadJson(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-[11px] font-mono"
                />
              </div>

              <label className="flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer pt-1">
                <input
                  type="checkbox"
                  checked={cmsIsActive}
                  onChange={e => setCmsIsActive(e.target.checked)}
                  className="rounded border-slate-300 text-brand-600"
                />
                <span>Tampilkan di Landing Page Publik</span>
              </label>

              <div className="flex gap-2 pt-3">
                <button
                  type="button"
                  onClick={() => setEditingCms(null)}
                  className="flex-1 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={actionLoading}
                  className="flex-1 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold"
                >
                  Simpan CMS
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Quota Override Modal */}
      {selectedTenantForQuota && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 backdrop-blur-sm p-4">
          <div className="bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl border border-slate-100 animate-fade-in">
            <h4 className="text-sm font-bold text-navy-900 mb-1">Override Kuota Tenant</h4>
            <p className="text-xs text-slate-500 mb-4">{selectedTenantForQuota.name}</p>

            <form onSubmit={handleSaveQuotaOverride} className="space-y-3">
              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Kuota Terpakai Brand</label>
                <input
                  type="number"
                  value={overrideBrands}
                  onChange={e => setOverrideBrands(Number(e.target.value))}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
                />
              </div>

              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Kuota Terpakai Akun Sosial</label>
                <input
                  type="number"
                  value={overrideAccounts}
                  onChange={e => setOverrideAccounts(Number(e.target.value))}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
                />
              </div>

              <div className="flex gap-2 pt-3">
                <button
                  type="button"
                  onClick={() => setSelectedTenantForQuota(null)}
                  className="flex-1 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={actionLoading}
                  className="flex-1 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold"
                >
                  Simpan Override
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Ticket Reply Modal */}
      {selectedTicket && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 backdrop-blur-sm p-4">
          <div className="bg-white rounded-3xl max-w-xl w-full p-6 shadow-2xl border border-slate-100 animate-fade-in flex flex-col max-h-[85vh]">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <div>
                <h4 className="text-sm font-bold text-navy-900">{selectedTicket.subject}</h4>
                <div className="text-[11px] text-slate-400">
                  {selectedTicket.ticket_number} • {selectedTicket.company.name}
                </div>
              </div>
              <button
                onClick={() => setSelectedTicket(null)}
                className="w-7 h-7 rounded-full bg-slate-100 text-slate-500 font-bold flex items-center justify-center"
              >
                ×
              </button>
            </div>

            {/* Conversation Messages */}
            <div className="flex-1 overflow-y-auto py-4 space-y-3">
              {selectedTicket.replies?.map(r => (
                <div
                  key={r.id}
                  className={`p-3.5 rounded-2xl max-w-[85%] text-xs ${
                    r.is_staff_reply
                      ? 'ml-auto bg-brand-600 text-white'
                      : 'bg-slate-100 text-slate-800'
                  }`}
                >
                  <div className="font-bold text-[10px] mb-1 opacity-80">
                    {r.is_staff_reply ? 'Staf Dukungan AwakAi' : r.user?.name}
                  </div>
                  <div>{r.message}</div>
                </div>
              ))}
            </div>

            {/* Reply Input Form */}
            <form onSubmit={handleSendTicketReply} className="pt-3 border-t border-slate-100 flex gap-2">
              <input
                type="text"
                placeholder="Tulis balasan untuk pelanggan..."
                value={replyMessage}
                onChange={e => setReplyMessage(e.target.value)}
                required
                className="flex-1 px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
              <button
                type="submit"
                disabled={actionLoading}
                className="px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold text-xs flex items-center gap-1.5"
              >
                <Send className="w-3.5 h-3.5" />
                <span>Kirim</span>
              </button>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
