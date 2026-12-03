import React, { useState, useEffect } from 'react';
import {
  Building2,
  Shield,
  Laptop,
  History,
  FileText,
  Save,
  Loader2,
  CheckCircle2,
  AlertCircle,
  Trash2,
  RefreshCw,
  Key
} from 'lucide-react';
import api from '../../services/api';
import { ConfirmDialog } from '../../components/ui';
import { useAuthStore } from '../../stores/authStore';
import { useWorkspaceStore } from '../../stores/workspaceStore';

export const WorkspaceSettingsView: React.FC = () => {
  const { user, setUser, companies, setCompanies } = useAuthStore();
  const { activeCompany, setActiveCompany } = useWorkspaceStore();

  const [activeTab, setActiveTab] = useState<'company' | 'security' | 'sessions' | 'history' | 'audit' | 'ai_byok'>('company');
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  // Custom AI (BYOK) form state
  const [customAiEnabled, setCustomAiEnabled] = useState(false);
  const [geminiKey, setGeminiKey] = useState('');
  const [openaiKey, setOpenaiKey] = useState('');
  const [hasGeminiKey, setHasGeminiKey] = useState(false);
  const [hasOpenaiKey, setHasOpenaiKey] = useState(false);
  const [geminiKeyMasked, setGeminiKeyMasked] = useState('');
  const [openaiKeyMasked, setOpenaiKeyMasked] = useState('');
  const [loadingAiSettings, setLoadingAiSettings] = useState(false);
  const [savingAiSettings, setSavingAiSettings] = useState(false);

  // Company profile form
  const [companyName, setCompanyName] = useState(activeCompany?.name || '');
  const [companyLogoUrl, setCompanyLogoUrl] = useState(activeCompany?.logo_url || '');
  const [timezone, setTimezone] = useState(activeCompany?.timezone || 'Asia/Jakarta');
  const [defaultLanguage, setDefaultLanguage] = useState('id');

  // User security form
  const [userName, setUserName] = useState(user?.name || '');
  const [userAvatarUrl, setUserAvatarUrl] = useState(user?.avatar_url || '');
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [newPasswordConfirm, setNewPasswordConfirm] = useState('');

  // Active Sessions
  const [sessions, setSessions] = useState<any[]>([]);

  // Login History
  const [loginHistory, setLoginHistory] = useState<any[]>([]);

  // Audit Logs
  const [auditLogs, setAuditLogs] = useState<any[]>([]);

  useEffect(() => {
    if (user) {
      setUserName(user.name || '');
      setUserAvatarUrl(user.avatar_url || '');
    }
  }, [user?.id, user?.name]);

  useEffect(() => {
    fetchCompanyData();
    if (activeTab === 'sessions') fetchSessions();
    if (activeTab === 'history') fetchLoginHistory();
    if (activeTab === 'audit') fetchAuditLogs();
    if (activeTab === 'ai_byok') fetchAiSettings();
  }, [activeTab, activeCompany?.id]);

  const fetchAiSettings = async () => {
    setLoadingAiSettings(true);
    try {
      const res = await api.get('/company/ai-settings');
      if (res.data.success) {
        const d = res.data.data;
        setCustomAiEnabled(!!d.custom_ai_enabled);
        setHasGeminiKey(!!d.has_gemini_key);
        setHasOpenaiKey(!!d.has_openai_key);
        setGeminiKeyMasked(d.gemini_key_masked || '');
        setOpenaiKeyMasked(d.openai_key_masked || '');
      }
    } catch (err: any) {
      console.error('Failed to fetch AI settings', err);
    } finally {
      setLoadingAiSettings(false);
    }
  };

  const handleSaveAiSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingAiSettings(true);
    setFeedback(null);
    try {
      const payload: any = {
        custom_ai_enabled: customAiEnabled,
      };
      if (geminiKey.trim()) payload.gemini_api_key = geminiKey.trim();
      if (openaiKey.trim()) payload.openai_api_key = openaiKey.trim();

      const res = await api.put('/company/ai-settings', payload);
      if (res.data.success) {
        setFeedback({ type: 'success', message: 'Konfigurasi Custom AI Key (BYOK) berhasil disimpan!' });
        setGeminiKey('');
        setOpenaiKey('');
        fetchAiSettings();
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menyimpan konfigurasi AI Key.' });
    } finally {
      setSavingAiSettings(false);
    }
  };

  const fetchCompanyData = async () => {
    try {
      const res = await api.get('/company/profile');
      if (res.data.success) {
        const d = res.data.data;
        setCompanyName(d.name || '');
        setCompanyLogoUrl(d.logo_url || '');
        setTimezone(d.timezone || 'Asia/Jakarta');
        setDefaultLanguage(d.default_language || 'id');
      }
    } catch {
      // Ignore
    }
  };

  const fetchSessions = async () => {
    setLoading(true);
    try {
      const res = await api.get('/auth/sessions');
      if (res.data.success) {
        setSessions(res.data.data || []);
      }
    } catch (err: any) {
      console.error(err);
    } finally {
      setLoading(false);
    }
  };

  const fetchLoginHistory = async () => {
    setLoading(true);
    try {
      const res = await api.get('/auth/login-history');
      if (res.data.success) {
        setLoginHistory(res.data.data || []);
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal memuat riwayat login.' });
    } finally {
      setLoading(false);
    }
  };

  const fetchAuditLogs = async () => {
    setLoading(true);
    try {
      const res = await api.get('/company/audit-logs');
      if (res.data.success) {
        setAuditLogs(res.data.data || []);
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal memuat audit log (memerlukan izin company.view_audit_logs).' });
    } finally {
      setLoading(false);
    }
  };

  const [confirmClearProvider, setConfirmClearProvider] = useState<'gemini' | 'openai' | null>(null);
  const [confirmRevokeSessionId, setConfirmRevokeSessionId] = useState<string | null>(null);

  const handleClearByokKey = (provider: 'gemini' | 'openai') => {
    setConfirmClearProvider(provider);
  };

  const executeClearByokKey = async (provider: 'gemini' | 'openai') => {
    setConfirmClearProvider(null);
    setSavingAiSettings(true);
    setFeedback(null);
    try {
      const payload: any = { custom_ai_enabled: customAiEnabled };
      if (provider === 'gemini') payload.gemini_api_key = null;
      if (provider === 'openai') payload.openai_api_key = null;

      const res = await api.put('/company/ai-settings', payload);
      if (res.data.success) {
        setFeedback({ type: 'success', message: `Kunci API ${provider.toUpperCase()} berhasil dihapus.` });
        fetchAiSettings();
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menghapus kunci API.' });
    } finally {
      setSavingAiSettings(false);
    }
  };

  const handleSaveCompany = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setFeedback(null);

    try {
      const res = await api.put('/company/profile', {
        name: companyName,
        logo_url: companyLogoUrl || null,
        timezone,
        default_language: defaultLanguage,
      });

      if (res.data.success) {
        setFeedback({ type: 'success', message: 'Profil workspace perusahaan berhasil disimpan!' });
        if (activeCompany) {
          setActiveCompany({
            ...activeCompany,
            name: companyName,
            logo_url: companyLogoUrl,
            timezone,
          });
          setCompanies(
            companies.map((c) =>
              c.id === activeCompany.id
                ? { ...c, name: companyName, logo_url: companyLogoUrl, timezone }
                : c
            )
          );
        }
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menyimpan profil perusahaan.' });
    } finally {
      setSaving(false);
    }
  };

  const handleSaveSecurity = async (e: React.FormEvent) => {
    e.preventDefault();
    if (newPassword && newPassword !== newPasswordConfirm) {
      setFeedback({ type: 'error', message: 'Konfirmasi kata sandi baru tidak cocok.' });
      return;
    }

    setSaving(true);
    setFeedback(null);

    try {
      const payload: any = {
        name: userName,
        avatar_url: userAvatarUrl || null,
      };

      if (newPassword) {
        payload.current_password = currentPassword;
        payload.new_password = newPassword;
        payload.new_password_confirmation = newPasswordConfirm;
      }

      const res = await api.put('/auth/profile', payload);

      if (res.data.success) {
        setFeedback({ type: 'success', message: 'Profil akun & keamanan berhasil diperbarui!' });
        setUser({
          ...user!,
          name: userName,
          avatar_url: userAvatarUrl,
        });
        setCurrentPassword('');
        setNewPassword('');
        setNewPasswordConfirm('');
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal memperbarui keamanan akun.' });
    } finally {
      setSaving(false);
    }
  };

  const handleRevokeSession = (sessionId: string) => {
    setConfirmRevokeSessionId(sessionId);
  };

  const executeRevokeSession = async (sessionId: string) => {
    setConfirmRevokeSessionId(null);
    try {
      const res = await api.delete(`/auth/sessions/${sessionId}`);
      if (res.data.success) {
        setFeedback({ type: 'success', message: 'Sesi perangkat berhasil dicabut.' });
        fetchSessions();
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: 'Gagal mencabut sesi.' });
    }
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center space-x-2 text-xs font-bold text-brand-600 uppercase tracking-wider mb-2">
            <Building2 className="w-4 h-4" />
            <span>Workspace: {activeCompany?.name}</span>
          </div>
          <h1 className="text-2xl sm:text-3xl font-extrabold text-navy-900 tracking-tight">
            Pengaturan Workspace & Keamanan
          </h1>
          <p className="text-sm text-slate-500 mt-1">
            Konfigurasi identitas perusahaan, manajemen keamanan sesi akun, dan log audit aktivitas.
          </p>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex space-x-2 border-b border-slate-200 overflow-x-auto pb-1 text-xs font-bold">
        <button
          onClick={() => { setActiveTab('company'); setFeedback(null); }}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors whitespace-nowrap ${
            activeTab === 'company' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <Building2 className="w-4 h-4" />
          <span>Profil Perusahaan</span>
        </button>

        <button
          onClick={() => { setActiveTab('security'); setFeedback(null); }}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors whitespace-nowrap ${
            activeTab === 'security' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <Shield className="w-4 h-4" />
          <span>Keamanan & Kata Sandi</span>
        </button>

        <button
          onClick={() => { setActiveTab('sessions'); setFeedback(null); }}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors whitespace-nowrap ${
            activeTab === 'sessions' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <Laptop className="w-4 h-4" />
          <span>Sesi Aktif ({sessions.length})</span>
        </button>

        <button
          onClick={() => { setActiveTab('history'); setFeedback(null); }}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors whitespace-nowrap ${
            activeTab === 'history' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <History className="w-4 h-4" />
          <span>Riwayat Login</span>
        </button>

        <button
          onClick={() => { setActiveTab('audit'); setFeedback(null); }}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors whitespace-nowrap ${
            activeTab === 'audit' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <FileText className="w-4 h-4" />
          <span>Audit Log Aktivitas</span>
        </button>

        <button
          onClick={() => { setActiveTab('ai_byok'); setFeedback(null); }}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors whitespace-nowrap ${
            activeTab === 'ai_byok' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <Key className="w-4 h-4" />
          <span>Custom AI Key (BYOK)</span>
        </button>
      </div>

      {feedback && (
        <div className={`p-4 rounded-xl text-xs flex items-center space-x-2.5 border ${
          feedback.type === 'success' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200'
        }`}>
          {feedback.type === 'success' ? <CheckCircle2 className="w-4 h-4 flex-shrink-0" /> : <AlertCircle className="w-4 h-4 flex-shrink-0" />}
          <span>{feedback.message}</span>
        </div>
      )}

      {/* Tab 1: Company Profile */}
      {activeTab === 'company' && (
        <div className="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm max-w-2xl">
          <h3 className="text-base font-bold text-navy-900 mb-4">Pengaturan Dasar Workspace</h3>
          <form onSubmit={handleSaveCompany} className="space-y-4">
            <div>
              <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                Nama Perusahaan / Organisasi <span className="text-rose-500">*</span>
              </label>
              <input
                type="text"
                required
                value={companyName}
                onChange={(e) => setCompanyName(e.target.value)}
                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                URL Logo Perusahaan (Opsional)
              </label>
              <input
                type="url"
                value={companyLogoUrl}
                onChange={(e) => setCompanyLogoUrl(e.target.value)}
                placeholder="https://perusahaan.com/logo.png"
                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                  Zona Waktu Operasional
                </label>
                <select
                  value={timezone}
                  onChange={(e) => setTimezone(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none bg-white"
                >
                  <option value="Asia/Jakarta">WIB — Asia/Jakarta (UTC+7)</option>
                  <option value="Asia/Makassar">WITA — Asia/Makassar (UTC+8)</option>
                  <option value="Asia/Jayapura">WIT — Asia/Jayapura (UTC+9)</option>
                  <option value="Asia/Singapore">SGT — Asia/Singapore (UTC+8)</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                  Bahasa Default Sistem
                </label>
                <select
                  value={defaultLanguage}
                  onChange={(e) => setDefaultLanguage(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none bg-white"
                >
                  <option value="id">Bahasa Indonesia</option>
                  <option value="en">English (US)</option>
                </select>
              </div>
            </div>

            <div className="pt-4 flex justify-end">
              <button
                type="submit"
                disabled={saving}
                className="px-6 py-2.5 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md shadow-brand-500/20 hover:opacity-95 flex items-center space-x-1.5 disabled:opacity-50"
              >
                {saving ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Save className="w-3.5 h-3.5" />}
                <span>Simpan Perubahan</span>
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Tab 2: User Security */}
      {activeTab === 'security' && (
        <div className="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm max-w-2xl">
          <h3 className="text-base font-bold text-navy-900 mb-4">Profil Akun & Kata Sandi</h3>
          <form onSubmit={handleSaveSecurity} className="space-y-4">
            <div>
              <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                Nama Lengkap Anda
              </label>
              <input
                type="text"
                required
                value={userName}
                onChange={(e) => setUserName(e.target.value)}
                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                Alamat Email (Tidak Dapat Diubah)
              </label>
              <input
                type="email"
                disabled
                value={user?.email || ''}
                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs bg-slate-100 text-slate-500 cursor-not-allowed"
              />
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                URL Avatar Profil (Opsional)
              </label>
              <input
                type="url"
                value={userAvatarUrl}
                onChange={(e) => setUserAvatarUrl(e.target.value)}
                placeholder="https://example.com/avatar.jpg"
                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>

            <div className="pt-4 border-t border-slate-100">
              <h4 className="text-xs font-bold text-navy-900 uppercase tracking-wider mb-3">
                Ganti Kata Sandi (Kosongkan jika tidak ingin mengubah)
              </h4>

              <div className="space-y-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-600 mb-1">
                    Kata Sandi Saat Ini
                  </label>
                  <input
                    type="password"
                    value={currentPassword}
                    onChange={(e) => setCurrentPassword(e.target.value)}
                    placeholder="••••••••"
                    className="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                  />
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="block text-xs font-semibold text-slate-600 mb-1">
                      Kata Sandi Baru
                    </label>
                    <input
                      type="password"
                      value={newPassword}
                      onChange={(e) => setNewPassword(e.target.value)}
                      placeholder="Minimal 8 karakter"
                      className="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-slate-600 mb-1">
                      Konfirmasi Kata Sandi Baru
                    </label>
                    <input
                      type="password"
                      value={newPasswordConfirm}
                      onChange={(e) => setNewPasswordConfirm(e.target.value)}
                      placeholder="Ulangi kata sandi"
                      className="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                    />
                  </div>
                </div>
              </div>
            </div>

            <div className="pt-4 flex justify-end">
              <button
                type="submit"
                disabled={saving}
                className="px-6 py-2.5 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md shadow-brand-500/20 hover:opacity-95 flex items-center space-x-1.5 disabled:opacity-50"
              >
                {saving ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Save className="w-3.5 h-3.5" />}
                <span>Perbarui Keamanan</span>
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Tab 3: Active Sessions */}
      {activeTab === 'sessions' && (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="text-sm font-bold text-navy-900">Perangkat & Browser yang Sedang Aktif</h3>
            <button onClick={fetchSessions} className="p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-slate-100">
              <RefreshCw className="w-4 h-4" />
            </button>
          </div>

          {loading ? (
            <div className="py-12 text-center text-xs text-slate-400 flex flex-col items-center justify-center gap-2">
              <Loader2 className="w-5 h-5 animate-spin text-brand-600" />
              <span>Memuat sesi aktif...</span>
            </div>
          ) : sessions.length === 0 ? (
            <div className="py-12 text-center text-xs text-slate-400">
              Tidak ada sesi lain yang tercatat.
            </div>
          ) : (
            <div className="divide-y divide-slate-100 text-xs">
              {sessions.map((s) => (
                <div key={s.id} className="p-5 flex items-center justify-between hover:bg-slate-50/50 transition-colors">
                  <div className="flex items-center space-x-3.5">
                    <div className="w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center">
                      <Laptop className="w-5 h-5" />
                    </div>
                    <div>
                      <div className="font-bold text-navy-900 line-clamp-1">{s.user_agent || 'Web Browser'}</div>
                      <div className="text-[11px] text-slate-400 mt-0.5 flex items-center space-x-2">
                        <span>IP: {s.ip_address || 'Tidak tercatat'}</span>
                        <span>•</span>
                        <span>Aktivitas: {new Date(s.last_activity_at).toLocaleString('id-ID')}</span>
                      </div>
                    </div>
                  </div>

                  <button
                    onClick={() => handleRevokeSession(s.id)}
                    className="px-3 py-1.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50 text-[11px] font-bold transition-colors flex items-center space-x-1"
                  >
                    <Trash2 className="w-3 h-3" />
                    <span>Cabut Akses</span>
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Tab 4: Login History */}
      {activeTab === 'history' && (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="text-sm font-bold text-navy-900">Riwayat Percobaan Login Terakhir</h3>
            <button onClick={fetchLoginHistory} className="p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-slate-100">
              <RefreshCw className="w-4 h-4" />
            </button>
          </div>

          {loading ? (
            <div className="py-12 text-center text-xs text-slate-400 flex flex-col items-center justify-center gap-2">
              <Loader2 className="w-5 h-5 animate-spin text-brand-600" />
              <span>Memuat riwayat login...</span>
            </div>
          ) : loginHistory.length === 0 ? (
            <div className="py-12 text-center text-xs text-slate-400">
              Belum ada riwayat login tercatat.
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-400 font-bold border-b border-slate-100">
                    <th className="py-3 px-6">Waktu Percobaan</th>
                    <th className="py-3 px-6">Status</th>
                    <th className="py-3 px-6">IP Address</th>
                    <th className="py-3 px-6">Perangkat / Browser</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {loginHistory.map((h) => (
                    <tr key={h.id} className="hover:bg-slate-50/50">
                      <td className="py-3.5 px-6 font-medium text-slate-700">
                        {new Date(h.attempted_at).toLocaleString('id-ID')}
                      </td>
                      <td className="py-3.5 px-6">
                        <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold ${
                          h.status === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'
                        }`}>
                          ● {h.status === 'success' ? 'Berhasil' : 'Gagal'}
                        </span>
                      </td>
                      <td className="py-3.5 px-6 font-mono text-[11px] text-slate-500">
                        {h.ip_address || '—'}
                      </td>
                      <td className="py-3.5 px-6 text-slate-500 text-[11px] max-w-xs truncate">
                        {h.user_agent || 'Web Client'}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      )}

      {/* Tab 5: Company Audit Logs */}
      {activeTab === 'audit' && (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
              <h3 className="text-sm font-bold text-navy-900">Jejak Audit Aktivitas Perusahaan</h3>
              <p className="text-[11px] text-slate-400">Pencatatan perubahan data sensitif, publikasi, dan pengaturan tenant.</p>
            </div>
            <button onClick={fetchAuditLogs} className="p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-slate-100">
              <RefreshCw className="w-4 h-4" />
            </button>
          </div>

          {loading ? (
            <div className="py-12 text-center text-xs text-slate-400 flex flex-col items-center justify-center gap-2">
              <Loader2 className="w-5 h-5 animate-spin text-brand-600" />
              <span>Memuat audit logs...</span>
            </div>
          ) : auditLogs.length === 0 ? (
            <div className="py-12 text-center text-xs text-slate-400">
              Belum ada log audit aktivitas yang tercatat untuk workspace ini.
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-400 font-bold border-b border-slate-100">
                    <th className="py-3 px-6">Waktu</th>
                    <th className="py-3 px-6">Pelaku (User)</th>
                    <th className="py-3 px-6">Aksi & Modul</th>
                    <th className="py-3 px-6">IP Address</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {auditLogs.map((log) => (
                    <tr key={log.id} className="hover:bg-slate-50/50">
                      <td className="py-3.5 px-6 font-medium text-slate-600 text-[11px]">
                        {new Date(log.created_at).toLocaleString('id-ID')}
                      </td>
                      <td className="py-3.5 px-6">
                        <div className="font-bold text-navy-900">{log.user_name || 'System'}</div>
                        <div className="text-[10px] text-slate-400">{log.user_email || 'automated'}</div>
                      </td>
                      <td className="py-3.5 px-6">
                        <span className="font-mono text-[11px] font-bold text-brand-600 uppercase">
                          {log.action}
                        </span>
                        <div className="text-[10px] text-slate-500">{log.entity_type}</div>
                      </td>
                      <td className="py-3.5 px-6 font-mono text-[11px] text-slate-400">
                        {log.ip_address || '—'}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      )}

      {/* Tab 6: Custom AI Key (BYOK) */}
      {activeTab === 'ai_byok' && (
        <div className="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm max-w-3xl space-y-6">
          <div className="flex items-start justify-between gap-4 pb-5 border-b border-slate-100">
            <div>
              <div className="flex items-center space-x-2">
                <div className="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
                  <Key className="w-4 h-4" />
                </div>
                <h3 className="text-base font-bold text-navy-900">Custom AI Key (Bring Your Own Key)</h3>
              </div>
              <p className="text-xs text-slate-500 mt-1 max-w-xl">
                Gunakan API Key Google Gemini atau OpenAI milik perusahaan Anda sendiri. Ketika aktif, seluruh pembuatan konten AI di workspace ini akan menggunakan kuota API Anda sendiri dan <span className="font-bold text-emerald-600">bebas pemotongan kredit platform (0 Kredit)</span>.
              </p>
            </div>
            <span className="shrink-0 px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
              Multi-Tenant Isolated
            </span>
          </div>

          {loadingAiSettings ? (
            <div className="py-12 text-center text-xs text-slate-400 flex flex-col items-center justify-center gap-2">
              <Loader2 className="w-5 h-5 animate-spin text-brand-600" />
              <span>Memuat konfigurasi AI workspace...</span>
            </div>
          ) : (
            <form onSubmit={handleSaveAiSettings} className="space-y-6">
              {/* Toggle BYOK */}
              <div className="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex items-center justify-between">
                <div>
                  <h4 className="text-xs font-bold text-navy-900">Aktifkan Kunci AI Mandiri (BYOK)</h4>
                  <p className="text-[11px] text-slate-500 mt-0.5">
                    Jika diaktifkan, permintaan AI memprioritaskan API key perusahaan Anda dan tidak mengurangi saldo kredit workspace.
                  </p>
                </div>
                <label className="relative inline-flex items-center cursor-pointer">
                  <input
                    type="checkbox"
                    checked={customAiEnabled}
                    onChange={(e) => setCustomAiEnabled(e.target.checked)}
                    className="sr-only peer"
                  />
                  <div className="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-brand-600"></div>
                </label>
              </div>

              {/* Gemini Key Input */}
              <div className="space-y-2">
                <div className="flex items-center justify-between">
                  <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                    Google Gemini API Key
                  </label>
                  {hasGeminiKey ? (
                    <div className="flex items-center gap-2">
                      <span className="text-[10px] font-semibold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200 flex items-center gap-1">
                        <CheckCircle2 className="w-3 h-3" /> Tersimpan: {geminiKeyMasked}
                      </span>
                      <button
                        type="button"
                        onClick={() => handleClearByokKey('gemini')}
                        className="text-[10px] font-bold text-rose-600 hover:underline"
                      >
                        Hapus
                      </button>
                    </div>
                  ) : (
                    <span className="text-[10px] text-slate-400">Belum dikonfigurasi</span>
                  )}
                </div>
                <input
                  type="password"
                  value={geminiKey}
                  onChange={(e) => setGeminiKey(e.target.value)}
                  placeholder={hasGeminiKey ? 'Masukkan kunci baru untuk mengganti' : 'AIzaSy...'}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
                <p className="text-[11px] text-slate-400">
                  Digunakan untuk model Google Gemini dan analisis multimodal audio/video (<a href="https://aistudio.google.com" target="_blank" rel="noreferrer" className="text-brand-600 underline">aistudio.google.com</a>).
                </p>
              </div>

              {/* OpenAI Key Input */}
              <div className="space-y-2">
                <div className="flex items-center justify-between">
                  <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                    OpenAI API Key
                  </label>
                  {hasOpenaiKey ? (
                    <div className="flex items-center gap-2">
                      <span className="text-[10px] font-semibold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200 flex items-center gap-1">
                        <CheckCircle2 className="w-3 h-3" /> Tersimpan: {openaiKeyMasked}
                      </span>
                      <button
                        type="button"
                        onClick={() => handleClearByokKey('openai')}
                        className="text-[10px] font-bold text-rose-600 hover:underline"
                      >
                        Hapus
                      </button>
                    </div>
                  ) : (
                    <span className="text-[10px] text-slate-400">Belum dikonfigurasi</span>
                  )}
                </div>
                <input
                  type="password"
                  value={openaiKey}
                  onChange={(e) => setOpenaiKey(e.target.value)}
                  placeholder={hasOpenaiKey ? 'Masukkan kunci baru untuk mengganti' : 'sk-proj-...'}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
                <p className="text-[11px] text-slate-400">
                  Digunakan untuk model OpenAI GPT yang aktif di workspace (<a href="https://platform.openai.com" target="_blank" rel="noreferrer" className="text-brand-600 underline">platform.openai.com</a>).
                </p>
              </div>

              {/* Security info banner */}
              <div className="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-500 flex items-start space-x-2.5">
                <Shield className="w-4 h-4 text-brand-600 shrink-0 mt-0.5" />
                <span>
                  <strong>Keamanan Data Tingkat Perusahaan:</strong> Seluruh API Key dienkripsi menggunakan standar AES-256-CBC sebelum disimpan ke database. Kunci Anda tidak akan pernah terekspos di log jaringan atau antarmuka publik.
                </span>
              </div>

              <div className="pt-2 flex justify-end">
                <button
                  type="submit"
                  disabled={savingAiSettings}
                  className="px-6 py-2.5 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md shadow-brand-500/20 hover:opacity-95 flex items-center space-x-1.5 disabled:opacity-50"
                >
                  {savingAiSettings ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Save className="w-3.5 h-3.5" />}
                  <span>Simpan Kunci AI Workspace</span>
                </button>
              </div>
            </form>
          )}
        </div>
      )}

      <ConfirmDialog
        open={Boolean(confirmClearProvider)}
        onClose={() => setConfirmClearProvider(null)}
        onConfirm={() => confirmClearProvider && executeClearByokKey(confirmClearProvider)}
        title="Hapus Kunci API AI?"
        message={`Hapus kunci API ${confirmClearProvider === 'gemini' ? 'Google Gemini' : 'OpenAI'} kustom untuk workspace ini?`}
        confirmLabel="Ya, Hapus Kunci"
        danger
      />

      <ConfirmDialog
        open={Boolean(confirmRevokeSessionId)}
        onClose={() => setConfirmRevokeSessionId(null)}
        onConfirm={() => confirmRevokeSessionId && executeRevokeSession(confirmRevokeSessionId)}
        title="Cabut Sesi Perangkat?"
        message="Yakin ingin mencabut sesi login pada perangkat ini?"
        confirmLabel="Ya, Cabut Sesi"
        danger
      />
    </div>
  );
};
export default WorkspaceSettingsView;
