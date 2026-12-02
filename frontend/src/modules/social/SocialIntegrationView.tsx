import React, { useEffect, useState } from 'react';
import {
  Share2,
  Plus,
  RefreshCw,
  Trash2,
  CheckCircle2,
  AlertCircle,
  HelpCircle,
  Clock,
  Send,
  X,
  ShieldCheck,
  Radio,
  KeyRound,
  Copy,
  Check,
  Settings2,
} from 'lucide-react';
import api from '../../services/api';
import { Badge, Button, ConfirmDialog, Modal, notify } from '../../components/ui';

interface SocialAccount {
  id: string;
  brand_id: string;
  brand_name?: string;
  platform_id: string;
  platform_code: string;
  platform_name: string;
  platform_icon?: string;
  platform_account_id: string;
  account_name: string;
  username?: string;
  profile_picture_url?: string;
  account_type: string;
  connection_status: 'connected' | 'expired' | 'revoked' | 'error';
  connected_at: string;
  token_expires_at?: string;
  expires_in_days?: number | null;
  is_token_expired: boolean;
}

interface Brand {
  id: string;
  name: string;
}

interface SocialPlatformItem {
  id: string;
  code: string;
  name: string;
  logo_icon?: string;
  is_active: boolean;
}

interface OAuthCredentialItem {
  platform_id: string;
  platform_code: string;
  platform_name: string;
  is_configured: boolean;
  source: 'company' | 'global' | 'env' | 'none';
  has_company_credential: boolean;
  is_active: boolean;
  client_id: string | null;
  has_client_secret: boolean;
  client_secret_masked: string | null;
  app_id: string | null;
  redirect_url: string;
  default_callback_url: string;
  default_scopes: string[];
  suggested_scopes: string[];
  environment: 'production' | 'sandbox';
  updated_at?: string | null;
}

interface IntegrationGuide {
  id: string;
  platform: {
    code: string;
    name: string;
  };
  title: string;
  step_instructions: string[];
  troubleshooting_notes?: string;
}

const PLATFORM_CONFIGS: Record<string, { name: string; color: string; bg: string; border: string; desc: string }> = {
  instagram: {
    name: 'Instagram Business',
    color: 'text-pink-600',
    bg: 'bg-pink-50',
    border: 'border-pink-200',
    desc: 'Feed, Carousel, Reels, & Story lewat Meta Graph API',
  },
  facebook: {
    name: 'Facebook Pages',
    color: 'text-blue-600',
    bg: 'bg-blue-50',
    border: 'border-blue-200',
    desc: 'Postingan teks, gambar, video, dan link di Page resmi',
  },
  youtube: {
    name: 'YouTube Channel',
    color: 'text-red-600',
    bg: 'bg-red-50',
    border: 'border-red-200',
    desc: 'Video panjang dan YouTube Shorts otomatis',
  },
  tiktok: {
    name: 'TikTok Creator',
    color: 'text-neutral-900',
    bg: 'bg-neutral-100',
    border: 'border-neutral-300',
    desc: 'Direct video publishing via Content Posting API v2',
  },
  linkedin: {
    name: 'LinkedIn Organization',
    color: 'text-sky-700',
    bg: 'bg-sky-50',
    border: 'border-sky-200',
    desc: 'Company Page & Personal Profile UGC Postings',
  },
  telegram: {
    name: 'Telegram Channel',
    color: 'text-cyan-600',
    bg: 'bg-cyan-50',
    border: 'border-cyan-200',
    desc: 'Penerbitan instan ke Channel/Grup via Bot API',
  },
  x: {
    name: 'X (Twitter)',
    color: 'text-slate-900',
    bg: 'bg-slate-100',
    border: 'border-slate-300',
    desc: 'Tweet, thread, dan media melalui X API v2',
  },
  pinterest: {
    name: 'Pinterest Business',
    color: 'text-rose-700',
    bg: 'bg-rose-50',
    border: 'border-rose-200',
    desc: 'Visual Pin & Board SEO melalui Pinterest API v5',
  },
};

export const SocialIntegrationView: React.FC = () => {
  const [accounts, setAccounts] = useState<SocialAccount[]>([]);
  const [brands, setBrands] = useState<Brand[]>([]);
  const [platforms, setPlatforms] = useState<SocialPlatformItem[]>([]);
  const [oauthCredentials, setOauthCredentials] = useState<Record<string, OAuthCredentialItem>>({});
  const [selectedBrandId, setSelectedBrandId] = useState<string>('');
  const [guides, setGuides] = useState<IntegrationGuide[]>([]);
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [healthCheckingId, setHealthCheckingId] = useState<string | null>(null);
  const [oauthFeedback, setOauthFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  // Telegram Modal state
  const [isTelegramModalOpen, setIsTelegramModalOpen] = useState(false);
  const [tgBotToken, setTgBotToken] = useState('');
  const [tgChatId, setTgChatId] = useState('');
  const [tgAccountName, setTgAccountName] = useState('');
  const [tgSubmitting, setTgSubmitting] = useState(false);
  const [tgError, setTgError] = useState<string | null>(null);

  // OAuth Config Modal state
  const [oauthModalPlatform, setOauthModalPlatform] = useState<string | null>(null);
  const [oauthModalPromptReason, setOauthModalPromptReason] = useState<string | null>(null);
  const [oauthClientId, setOauthClientId] = useState('');
  const [oauthClientSecret, setOauthClientSecret] = useState('');
  const [oauthAppId, setOauthAppId] = useState('');
  const [oauthRedirectUrl, setOauthRedirectUrl] = useState('');
  const [oauthScopesText, setOauthScopesText] = useState('');
  const [oauthEnvironment, setOauthEnvironment] = useState<'production' | 'sandbox'>('production');
  const [oauthSaving, setOauthSaving] = useState(false);
  const [oauthFormError, setOauthFormError] = useState<string | null>(null);
  const [copiedCallback, setCopiedCallback] = useState(false);

  // Confirm Dialogs
  const [disconnectTarget, setDisconnectTarget] = useState<{ id: string; name: string } | null>(null);
  const [deleteCredTarget, setDeleteCredTarget] = useState<string | null>(null);

  // Guide Modal state
  const [activeGuide, setActiveGuide] = useState<IntegrationGuide | null>(null);

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const connectedPlatform = params.get('connected');
    const oauthError = params.get('error');
    if (connectedPlatform) {
      setOauthFeedback({
        type: 'success',
        message: `Akun ${connectedPlatform.toUpperCase()} berhasil dihubungkan ke workspace Anda.`,
      });
    } else if (oauthError) {
      setOauthFeedback({
        type: 'error',
        message: `Otorisasi OAuth gagal: ${oauthError}`,
      });
    }
    if (connectedPlatform || oauthError) {
      params.delete('connected');
      params.delete('error');
      const nextSearch = params.toString();
      window.history.replaceState({}, '', `${window.location.pathname}${nextSearch ? `?${nextSearch}` : ''}`);
    }

    fetchInitialData();
  }, []);

  useEffect(() => {
    if (selectedBrandId) {
      fetchAccounts(selectedBrandId);
    }
  }, [selectedBrandId]);

  const fetchOAuthCredentials = async () => {
    try {
      const res = await api.get('/social/oauth-credentials');
      if (res.data.success && Array.isArray(res.data.data)) {
        const nextMap: Record<string, OAuthCredentialItem> = {};
        for (const item of res.data.data as OAuthCredentialItem[]) {
          nextMap[item.platform_code] = item;
        }
        setOauthCredentials(nextMap);
      }
    } catch (err) {
      console.error('Failed fetching OAuth credentials', err);
    }
  };

  const fetchInitialData = async () => {
    setIsLoading(true);
    try {
      const [brandsRes, guidesRes, platformsRes, oauthRes] = await Promise.all([
        api.get('/brands'),
        api.get('/social/guides'),
        api.get('/social/platforms'),
        api.get('/social/oauth-credentials').catch(() => ({ data: { success: false, data: [] } })),
      ]);

      if (platformsRes.data.success && Array.isArray(platformsRes.data.data)) {
        setPlatforms(platformsRes.data.data);
      }

      if (oauthRes.data.success && Array.isArray(oauthRes.data.data)) {
        const nextMap: Record<string, OAuthCredentialItem> = {};
        for (const item of oauthRes.data.data as OAuthCredentialItem[]) {
          nextMap[item.platform_code] = item;
        }
        setOauthCredentials(nextMap);
      }

      if (brandsRes.data.success && brandsRes.data.data.length > 0) {
        setBrands(brandsRes.data.data);
        setSelectedBrandId(brandsRes.data.data[0].id);
      } else {
        await fetchAccounts();
      }

      if (guidesRes.data.success) {
        setGuides(guidesRes.data.data);
      }
    } catch (err) {
      console.error('Failed to load initial social integration data', err);
    } finally {
      setIsLoading(false);
    }
  };

  const fetchAccounts = async (brandId?: string) => {
    try {
      const url = brandId ? `/social/accounts?brand_id=${brandId}` : '/social/accounts';
      const res = await api.get(url);
      if (res.data.success) {
        setAccounts(res.data.data);
      }
    } catch (err) {
      console.error('Failed fetching accounts', err);
    }
  };

  const openOAuthConfigModal = (platformCode: string, reason?: string) => {
    const existing = oauthCredentials[platformCode];
    const defaultCallback = `${window.location.origin}/api/v1/social/oauth/${platformCode}/callback`;
    setOauthModalPlatform(platformCode);
    setOauthModalPromptReason(reason || null);
    setOauthClientId(existing?.client_id || '');
    setOauthClientSecret('');
    setOauthAppId(existing?.app_id || '');
    setOauthRedirectUrl(existing?.redirect_url || existing?.default_callback_url || defaultCallback);
    const scopes = existing?.default_scopes?.length ? existing.default_scopes : existing?.suggested_scopes || [];
    setOauthScopesText(scopes.join(', '));
    setOauthEnvironment(existing?.environment || 'production');
    setOauthFormError(null);
    setCopiedCallback(false);
  };

  const handleSaveOAuthCredential = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!oauthModalPlatform) return;

    setOauthSaving(true);
    setOauthFormError(null);

    try {
      const parsedScopes = oauthScopesText
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);

      const res = await api.put(`/social/oauth-credentials/${oauthModalPlatform}`, {
        client_id: oauthClientId.trim(),
        client_secret: oauthClientSecret.trim() || undefined,
        app_id: oauthAppId.trim() || undefined,
        redirect_url: oauthRedirectUrl.trim() || undefined,
        default_scopes: parsedScopes,
        environment: oauthEnvironment,
        is_active: true,
      });

      if (res.data.success) {
        await fetchOAuthCredentials();
        setOauthModalPlatform(null);
        setOauthModalPromptReason(null);
        notify.success(`Kredensial OAuth ${PLATFORM_CONFIGS[oauthModalPlatform]?.name || oauthModalPlatform} berhasil disimpan.`);
      }
    } catch (err: any) {
      const apiMsg =
        err.response?.data?.errors?.client_secret?.[0] ||
        err.response?.data?.message ||
        'Gagal menyimpan kredensial OAuth.';
      setOauthFormError(apiMsg);
    } finally {
      setOauthSaving(false);
    }
  };

  const handleDeleteCompanyCredential = async () => {
    if (!deleteCredTarget) return;
    try {
      const res = await api.delete(`/social/oauth-credentials/${deleteCredTarget}`);
      if (res.data.success) {
        await fetchOAuthCredentials();
        setDeleteCredTarget(null);
        setOauthModalPlatform(null);
        notify.info(`Kredensial OAuth perusahaan untuk ${deleteCredTarget} telah dihapus.`);
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menghapus kredensial OAuth.');
    }
  };

  const handleCopyCallbackUrl = async (urlToCopy: string) => {
    try {
      await navigator.clipboard.writeText(urlToCopy);
      setCopiedCallback(true);
      setTimeout(() => setCopiedCallback(false), 1800);
    } catch {
      notify.info(`Redirect URI: ${urlToCopy}`);
    }
  };

  const handleOAuthConnect = async (platformCode: string) => {
    if (!selectedBrandId) {
      notify.error('Pilih Brand terlebih dahulu sebelum menghubungkan akun media sosial.');
      return;
    }

    const credStatus = oauthCredentials[platformCode];
    if (credStatus && !credStatus.is_configured) {
      openOAuthConfigModal(
        platformCode,
        'Konfigurasikan Client ID & Client Secret aplikasi OAuth perusahaan Anda terlebih dahulu sebelum menghubungkan akun.'
      );
      return;
    }

    try {
      const res = await api.get(`/social/oauth/${platformCode}/redirect?brand_id=${selectedBrandId}`);
      if (res.data.success && res.data.data.auth_url) {
        window.location.href = res.data.data.auth_url;
      }
    } catch (err: any) {
      const message = err.response?.data?.message || `Gagal menginisiasi OAuth untuk ${platformCode}`;
      if (message.toLowerCase().includes('belum dikonfigurasi')) {
        openOAuthConfigModal(platformCode, message);
      } else {
        notify.error(message);
      }
    }
  };

  const handleConnectTelegram = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedBrandId || !tgBotToken || !tgChatId) return;

    setTgSubmitting(true);
    setTgError(null);

    try {
      const res = await api.post('/social/accounts/telegram', {
        brand_id: selectedBrandId,
        bot_token: tgBotToken,
        chat_id: tgChatId,
        account_name: tgAccountName || undefined,
      });

      if (res.data.success) {
        setIsTelegramModalOpen(false);
        setTgBotToken('');
        setTgChatId('');
        setTgAccountName('');
        fetchAccounts(selectedBrandId);
        notify.success('Telegram Bot berhasil terhubung.');
      }
    } catch (err: any) {
      setTgError(err.response?.data?.message || 'Gagal menghubungkan Telegram Bot.');
    } finally {
      setTgSubmitting(false);
    }
  };

  const handleHealthCheck = async (accountId: string) => {
    setHealthCheckingId(accountId);
    try {
      const res = await api.post(`/social/accounts/${accountId}/health-check`);
      if (res.data.success) {
        fetchAccounts(selectedBrandId);
        notify.success('Health check koneksi berhasil diperbarui.');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal melakukan health check akun.');
    } finally {
      setHealthCheckingId(null);
    }
  };

  const handleDisconnectConfirmed = async () => {
    if (!disconnectTarget) return;
    try {
      const res = await api.delete(`/social/accounts/${disconnectTarget.id}`);
      if (res.data.success) {
        setAccounts((prev) => prev.filter((acc) => acc.id !== disconnectTarget.id));
        notify.success(`Akun "${disconnectTarget.name}" berhasil diputuskan.`);
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal memutuskan akun.');
    } finally {
      setDisconnectTarget(null);
    }
  };

  const openGuideForPlatform = (platformCode: string) => {
    const found = guides.find((g) => g.platform?.code === platformCode);
    if (found) {
      setActiveGuide(found);
    }
  };

  const oauthCredList = Object.values(oauthCredentials);
  const configuredOAuthCount = oauthCredList.filter((item) => item.is_configured).length;
  const activeModalCredential = oauthModalPlatform ? oauthCredentials[oauthModalPlatform] : null;
  const modalCallbackUrl =
    activeModalCredential?.default_callback_url ||
    (oauthModalPlatform ? `${window.location.origin}/api/v1/social/oauth/${oauthModalPlatform}/callback` : '');

  return (
    <div className="space-y-8 max-w-7xl mx-auto pb-12">
      {/* Header & Brand Filter */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
          <div className="flex items-center gap-2">
            <Share2 className="w-6 h-6 text-green-600" />
            <h1 className="text-2xl font-bold text-slate-900">Integrasi Akun Media Sosial</h1>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Kelola OAuth App credentials milik perusahaan secara langsung di aplikasi, lalu hubungkan akun sosial tiap brand.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-3">
          <div className="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-green-50 border border-green-200 text-xs font-semibold text-green-800">
            <KeyRound className="w-3.5 h-3.5 text-green-600" />
            <span>
              OAuth App Perusahaan: {configuredOAuthCount}/{oauthCredList.length || 7} Siap
            </span>
          </div>

          {brands.length > 0 && (
            <div className="flex items-center gap-2">
              <span className="text-xs font-semibold text-slate-500 uppercase tracking-wider">Brand Aktif:</span>
              <select
                value={selectedBrandId}
                onChange={(e) => setSelectedBrandId(e.target.value)}
                className="text-sm border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-green-600"
              >
                {brands.map((b) => (
                  <option key={b.id} value={b.id}>{b.name}</option>
                ))}
              </select>
            </div>
          )}
        </div>
      </div>

      {oauthFeedback && (
        <div
          className={`flex items-center justify-between px-4 py-3 rounded-xl border text-xs font-semibold ${
            oauthFeedback.type === 'success'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-rose-50 border-rose-200 text-rose-800'
          }`}
        >
          <span>{oauthFeedback.message}</span>
          <button
            type="button"
            onClick={() => setOauthFeedback(null)}
            className="p-1 rounded hover:bg-black/5"
          >
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* Connected Accounts Section */}
      <div className="space-y-4">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            <ShieldCheck className="w-5 h-5 text-emerald-600" />
            <h2 className="text-lg font-bold text-slate-900">
              Akun Aktif Terhubung ({accounts.length})
            </h2>
          </div>
          <Button
            variant="outline"
            size="sm"
            onClick={() => fetchAccounts(selectedBrandId)}
            icon={<RefreshCw className="w-3.5 h-3.5" />}
          >
            Muat Ulang
          </Button>
        </div>

        {isLoading ? (
          <div className="p-12 text-center bg-white rounded-2xl border border-slate-200">
            <RefreshCw className="w-8 h-8 text-green-600 animate-spin mx-auto mb-3" />
            <p className="text-sm text-slate-500">Memeriksa status integrasi media sosial...</p>
          </div>
        ) : accounts.length === 0 ? (
          <div className="p-10 text-center bg-white rounded-2xl border border-dashed border-slate-300">
            <div className="w-12 h-12 rounded-xl bg-green-50 text-green-600 flex items-center justify-center mx-auto mb-3">
              <Share2 className="w-6 h-6" />
            </div>
            <h3 className="text-base font-bold text-slate-900">Belum Ada Saluran Terhubung</h3>
            <p className="text-sm text-slate-500 mt-1 max-w-md mx-auto">
              Atur Client ID &amp; Secret perusahaan Anda pada kartu platform di bawah, lalu klik hubungkan untuk menyambungkan akun media sosial.
            </p>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {accounts.map((account) => {
              const platformCfg = PLATFORM_CONFIGS[account.platform_code] || {
                name: account.platform_name,
                color: 'text-slate-800',
                bg: 'bg-slate-100',
                border: 'border-slate-200',
              };

              const isConnected = account.connection_status === 'connected' && !account.is_token_expired;
              const isChecking = healthCheckingId === account.id;

              return (
                <div
                  key={account.id}
                  className="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition"
                >
                  <div>
                    <div className="flex items-center justify-between mb-3">
                      <span className={`text-xs font-bold uppercase tracking-wider px-2.5 py-1 rounded-md border ${platformCfg.bg} ${platformCfg.color} ${platformCfg.border}`}>
                        {account.platform_name}
                      </span>
                      <span className={`text-xs font-semibold px-2 py-0.5 rounded-full flex items-center gap-1 ${
                        isConnected
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                          : account.connection_status === 'revoked' || account.connection_status === 'error'
                          ? 'bg-rose-50 text-rose-700 border border-rose-200'
                          : 'bg-amber-50 text-amber-700 border border-amber-200'
                      }`}>
                        {isConnected ? (
                          <>
                            <CheckCircle2 className="w-3.5 h-3.5" />
                            Terhubung
                          </>
                        ) : account.connection_status === 'revoked' ? (
                          <>
                            <AlertCircle className="w-3.5 h-3.5" />
                            Dicabut
                          </>
                        ) : account.connection_status === 'error' ? (
                          <>
                            <AlertCircle className="w-3.5 h-3.5" />
                            Bermasalah
                          </>
                        ) : (
                          <>
                            <AlertCircle className="w-3.5 h-3.5" />
                            Kedaluwarsa
                          </>
                        )}
                      </span>
                    </div>

                    <div className="flex items-center gap-3 mt-2">
                      {account.profile_picture_url ? (
                        <img
                          src={account.profile_picture_url}
                          alt={account.account_name}
                          className="w-12 h-12 rounded-xl object-cover border border-slate-200"
                        />
                      ) : (
                        <div className={`w-12 h-12 rounded-xl flex items-center justify-center font-bold text-lg ${platformCfg.bg} ${platformCfg.color}`}>
                          {account.account_name.charAt(0)}
                        </div>
                      )}
                      <div className="overflow-hidden">
                        <h4 className="text-sm font-bold text-slate-900 truncate" title={account.account_name}>
                          {account.account_name}
                        </h4>
                        <p className="text-xs text-slate-500 truncate">
                          {account.username || account.platform_account_id}
                        </p>
                        <span className="text-[10px] uppercase font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded mt-1 inline-block">
                          {account.account_type}
                        </span>
                      </div>
                    </div>

                    <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                      <div className="flex items-center gap-1">
                        <Clock className="w-3.5 h-3.5" />
                        <span>Masa Aktif Token:</span>
                      </div>
                      <span className={`font-semibold ${
                        typeof account.expires_in_days === 'number' && account.expires_in_days <= 7
                          ? 'text-amber-600'
                          : 'text-slate-700'
                      }`}>
                        {typeof account.expires_in_days === 'number' ? `${account.expires_in_days} Hari` : 'Permanen'}
                      </span>
                    </div>
                  </div>

                  <div className="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                    <button
                      type="button"
                      onClick={() => handleHealthCheck(account.id)}
                      disabled={isChecking}
                      className="flex-1 text-xs font-semibold py-1.5 px-3 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-700 flex items-center justify-center gap-1.5 transition disabled:opacity-50"
                      title="Tes responsivitas token ke API platform"
                    >
                      <Radio className={`w-3.5 h-3.5 ${isChecking ? 'animate-spin text-green-600' : 'text-slate-500'}`} />
                      {isChecking ? 'Menguji...' : 'Uji Koneksi'}
                    </button>
                    <button
                      type="button"
                      onClick={() => setDisconnectTarget({ id: account.id, name: account.account_name })}
                      className="p-1.5 rounded-lg border border-slate-200 text-slate-400 hover:text-red-600 hover:border-red-200 hover:bg-red-50 transition"
                      title="Putuskan akun ini"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </div>

      {/* Connect New Channels & In-App OAuth Configuration Hub */}
      <div className="space-y-4">
        <div>
          <h2 className="text-lg font-bold text-slate-900">Hubungkan Saluran &amp; Konfigurasi OAuth Perusahaan</h2>
          <p className="text-sm text-slate-500">
            Setiap perusahaan dapat mengisi Client ID &amp; Secret aplikasinya sendiri langsung dari sini (terenkripsi AES-256) tanpa mengubah file server.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
          {(platforms.length > 0
            ? platforms.map((p) => ({
                ...(PLATFORM_CONFIGS[p.code] || {
                  color: 'text-slate-700',
                  bg: 'bg-slate-100',
                  border: 'border-slate-200',
                  desc: `Publikasi konten langsung ke ${p.name}`,
                }),
                code: p.code,
                name: PLATFORM_CONFIGS[p.code]?.name || p.name,
              }))
            : Object.entries(PLATFORM_CONFIGS).map(([code, cfg]) => ({ code, ...cfg }))
          ).map((cfg) => {
            const code = cfg.code;
            const hasGuide = guides.some((g) => g.platform?.code === code);
            const credStatus = oauthCredentials[code];
            const isTelegram = code === 'telegram';

            return (
              <div
                key={code}
                className="bg-white rounded-2xl p-5 border border-slate-200 hover:border-green-300 hover:shadow-md transition flex flex-col justify-between"
              >
                <div>
                  <div className="flex items-center justify-between gap-2 mb-2">
                    <span className={`text-xs font-bold uppercase tracking-wider px-2.5 py-1 rounded-md ${cfg.bg} ${cfg.color}`}>
                      {cfg.name}
                    </span>
                    <div className="flex items-center gap-1.5">
                      {!isTelegram && credStatus && (
                        <Badge
                          tone={
                            credStatus.source === 'company'
                              ? 'green'
                              : credStatus.is_configured
                              ? 'neutral'
                              : 'amber'
                          }
                        >
                          {credStatus.source === 'company'
                            ? 'OAuth Perusahaan'
                            : credStatus.is_configured
                            ? 'OAuth Default'
                            : 'Belum Dikonfigurasi'}
                        </Badge>
                      )}
                      {hasGuide && (
                        <button
                          type="button"
                          onClick={() => openGuideForPlatform(code)}
                          className="text-xs text-slate-400 hover:text-green-600 flex items-center gap-1 transition"
                          title="Lihat panduan setup"
                        >
                          <HelpCircle className="w-3.5 h-3.5" />
                        </button>
                      )}
                    </div>
                  </div>
                  <p className="text-xs text-slate-500 mt-2 mb-4">
                    {cfg.desc}
                  </p>
                </div>

                {isTelegram ? (
                  <button
                    type="button"
                    onClick={() => setIsTelegramModalOpen(true)}
                    className="w-full text-xs font-bold py-2.5 px-4 rounded-xl bg-cyan-600 text-white hover:bg-cyan-700 flex items-center justify-center gap-2 transition"
                  >
                    <Send className="w-3.5 h-3.5" />
                    Hubungkan Bot Telegram
                  </button>
                ) : (
                  <div className="flex items-center gap-2">
                    <button
                      type="button"
                      onClick={() => openOAuthConfigModal(code)}
                      className="text-xs font-semibold py-2.5 px-3 rounded-xl border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 hover:border-green-400 flex items-center justify-center gap-1.5 transition"
                      title={`Konfigurasi OAuth ${cfg.name}`}
                    >
                      <Settings2 className="w-3.5 h-3.5 text-green-600" />
                      OAuth App
                    </button>
                    <button
                      type="button"
                      onClick={() => handleOAuthConnect(code)}
                      className="flex-1 text-xs font-bold py-2.5 px-4 rounded-xl bg-green-600 text-white hover:bg-green-700 flex items-center justify-center gap-1.5 transition"
                    >
                      <Plus className="w-3.5 h-3.5" />
                      Hubungkan
                    </button>
                  </div>
                )}
              </div>
            );
          })}
        </div>
      </div>

      {/* In-App Company OAuth App Configuration Modal */}
      <Modal
        open={oauthModalPlatform !== null}
        onClose={() => {
          setOauthModalPlatform(null);
          setOauthModalPromptReason(null);
        }}
        title={
          oauthModalPlatform
            ? `Konfigurasi OAuth App — ${PLATFORM_CONFIGS[oauthModalPlatform]?.name || oauthModalPlatform}`
            : 'Konfigurasi OAuth App'
        }
        description="Simpan Client ID & Client Secret milik perusahaan Anda agar tim dapat menghubungkan akun tanpa konfigurasi .env."
        maxWidthClass="max-w-2xl"
      >
        {oauthModalPlatform && (
          <form onSubmit={handleSaveOAuthCredential} className="space-y-4">
            {oauthModalPromptReason && (
              <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-start gap-2">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5 text-amber-600" />
                <span>{oauthModalPromptReason}</span>
              </div>
            )}

            {oauthFormError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-start gap-2">
                <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                <span>{oauthFormError}</span>
              </div>
            )}

            <div className="p-3 rounded-xl bg-slate-50 border border-slate-200">
              <div className="flex items-center justify-between gap-2 mb-1">
                <span className="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                  Callback / Redirect URI (Daftarkan di Developer Console Platform)
                </span>
                <button
                  type="button"
                  onClick={() => handleCopyCallbackUrl(oauthRedirectUrl || modalCallbackUrl)}
                  className="inline-flex items-center gap-1 text-[11px] font-semibold text-green-700 hover:text-green-800"
                >
                  {copiedCallback ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
                  {copiedCallback ? 'Disalin' : 'Salin URI'}
                </button>
              </div>
              <code className="block text-[11px] font-mono text-slate-700 break-all">
                {oauthRedirectUrl || modalCallbackUrl}
              </code>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Client ID / App Key *
                </label>
                <input
                  type="text"
                  required
                  value={oauthClientId}
                  onChange={(e) => setOauthClientId(e.target.value)}
                  placeholder="Masukkan Client ID dari portal developer"
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 font-mono focus:outline-none focus:ring-2 focus:ring-green-600"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Client Secret {activeModalCredential?.has_client_secret ? '(Opsional saat edit)' : '*'}
                </label>
                <input
                  type="password"
                  required={!activeModalCredential?.has_client_secret}
                  value={oauthClientSecret}
                  onChange={(e) => setOauthClientSecret(e.target.value)}
                  placeholder={
                    activeModalCredential?.has_client_secret
                      ? `Tersimpan (${activeModalCredential.client_secret_masked}) — kosongkan jika tetap`
                      : 'Masukkan Client Secret'
                  }
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 font-mono focus:outline-none focus:ring-2 focus:ring-green-600"
                />
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  App ID (Opsional)
                </label>
                <input
                  type="text"
                  value={oauthAppId}
                  onChange={(e) => setOauthAppId(e.target.value)}
                  placeholder="Khusus platform tertentu (mis. Meta/TikTok App ID)"
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 font-mono focus:outline-none focus:ring-2 focus:ring-green-600"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Environment
                </label>
                <select
                  value={oauthEnvironment}
                  onChange={(e) => setOauthEnvironment(e.target.value as 'production' | 'sandbox')}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:ring-2 focus:ring-green-600"
                >
                  <option value="production">Production</option>
                  <option value="sandbox">Sandbox</option>
                </select>
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Redirect URI Override (Opsional)
              </label>
              <input
                type="url"
                value={oauthRedirectUrl}
                onChange={(e) => setOauthRedirectUrl(e.target.value)}
                placeholder={modalCallbackUrl}
                className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 font-mono focus:outline-none focus:ring-2 focus:ring-green-600"
              />
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Default Scopes (pisahkan dengan koma)
              </label>
              <input
                type="text"
                value={oauthScopesText}
                onChange={(e) => setOauthScopesText(e.target.value)}
                placeholder="scope_1, scope_2"
                className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 font-mono focus:outline-none focus:ring-2 focus:ring-green-600"
              />
            </div>

            <div className="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
              {activeModalCredential?.has_company_credential ? (
                <Button
                  type="button"
                  variant="danger"
                  size="sm"
                  onClick={() => setDeleteCredTarget(oauthModalPlatform)}
                >
                  Hapus Kredensial
                </Button>
              ) : (
                <span />
              )}

              <div className="flex items-center gap-2">
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  onClick={() => {
                    setOauthModalPlatform(null);
                    setOauthModalPromptReason(null);
                  }}
                >
                  Batal
                </Button>
                <Button type="submit" size="sm" loading={oauthSaving}>
                  Simpan Konfigurasi OAuth
                </Button>
              </div>
            </div>
          </form>
        )}
      </Modal>

      {/* Telegram Bot Modal */}
      {isTelegramModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl p-6 max-w-lg w-full shadow-2xl border border-slate-200">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <Send className="w-5 h-5 text-cyan-600" />
                <h3 className="text-lg font-bold text-slate-900">Integrasi Bot Telegram</h3>
              </div>
              <button
                type="button"
                onClick={() => setIsTelegramModalOpen(false)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleConnectTelegram} className="space-y-4 mt-4">
              {tgError && (
                <div className="p-3 rounded-xl bg-red-50 text-red-700 text-xs flex items-center gap-2">
                  <AlertCircle className="w-4 h-4 shrink-0" />
                  <span>{tgError}</span>
                </div>
              )}

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Telegram Bot Token *
                </label>
                <input
                  type="password"
                  required
                  placeholder="Contoh: 123456789:ABCdefGhIJKlmNoPQRsTUVwxyZ"
                  value={tgBotToken}
                  onChange={(e) => setTgBotToken(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 font-mono focus:outline-none focus:ring-2 focus:ring-green-600"
                />
                <p className="text-[11px] text-slate-400 mt-1">
                  Dapatkan token HTTP API resmi melalui percakapan dengan <strong>@BotFather</strong> di Telegram.
                </p>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Channel / Group Chat ID *
                </label>
                <input
                  type="text"
                  required
                  placeholder="Contoh: @nama_channel atau -1001234567890"
                  value={tgChatId}
                  onChange={(e) => setTgChatId(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-green-600"
                />
                <p className="text-[11px] text-slate-400 mt-1">
                  Pastikan bot Anda telah ditambahkan sebagai <strong>Administrator</strong> dengan izin <em>Post Messages</em>.
                </p>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Label / Nama Tampilan Akun (Opsional)
                </label>
                <input
                  type="text"
                  placeholder="Contoh: AwakAi Telegram Channel"
                  value={tgAccountName}
                  onChange={(e) => setTgAccountName(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-green-600"
                />
              </div>

              <div className="pt-2 flex justify-end gap-2">
                <Button type="button" variant="secondary" size="sm" onClick={() => setIsTelegramModalOpen(false)}>
                  Batal
                </Button>
                <Button type="submit" size="sm" loading={tgSubmitting}>
                  Simpan &amp; Hubungkan
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Setup Guide Modal */}
      {activeGuide && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl p-6 max-w-xl w-full shadow-2xl border border-slate-200">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div>
                <span className="text-xs font-bold text-green-600 uppercase tracking-wider">
                  Panduan Integrasi
                </span>
                <h3 className="text-lg font-bold text-slate-900 mt-0.5">
                  {activeGuide.title}
                </h3>
              </div>
              <button
                type="button"
                onClick={() => setActiveGuide(null)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="mt-4 space-y-4">
              <div>
                <h4 className="text-xs font-bold uppercase text-slate-500 tracking-wider mb-2">
                  Langkah-Langkah Setup:
                </h4>
                <ol className="space-y-2">
                  {activeGuide.step_instructions.map((step, idx) => (
                    <li key={idx} className="text-xs text-slate-700 flex items-start gap-2">
                      <span className="w-5 h-5 rounded-full bg-green-50 text-green-700 font-bold flex items-center justify-center shrink-0 text-[11px]">
                        {idx + 1}
                      </span>
                      <span className="mt-0.5">{step}</span>
                    </li>
                  ))}
                </ol>
              </div>

              {activeGuide.troubleshooting_notes && (
                <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs">
                  <div className="flex items-center gap-1.5 font-bold mb-1">
                    <AlertCircle className="w-4 h-4 text-amber-600" />
                    Catatan Troubleshooting:
                  </div>
                  <p className="text-amber-800 leading-relaxed">
                    {activeGuide.troubleshooting_notes}
                  </p>
                </div>
              )}
            </div>

            <div className="mt-6 pt-3 border-t border-slate-100 flex justify-end">
              <Button size="sm" onClick={() => setActiveGuide(null)}>
                Tutup Panduan
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Confirm Disconnect Account */}
      <ConfirmDialog
        open={disconnectTarget !== null}
        onClose={() => setDisconnectTarget(null)}
        onConfirm={handleDisconnectConfirmed}
        title="Putuskan Akun Media Sosial?"
        message={`Apakah Anda yakin ingin memutuskan integrasi akun "${disconnectTarget?.name || ''}"? Jadwal konten aktif pada akun ini mungkin terpengaruh.`}
        confirmLabel="Putuskan Akun"
        danger
      />

      {/* Confirm Delete Company OAuth Credential */}
      <ConfirmDialog
        open={deleteCredTarget !== null}
        onClose={() => setDeleteCredTarget(null)}
        onConfirm={handleDeleteCompanyCredential}
        title="Hapus Kredensial OAuth Perusahaan?"
        message={`Kredensial OAuth App perusahaan untuk platform "${deleteCredTarget || ''}" akan dihapus.`}
        confirmLabel="Hapus Kredensial"
        danger
      />
    </div>
  );
};
