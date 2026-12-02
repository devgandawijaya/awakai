import React, { useEffect, useState } from 'react';
import {
  Sparkles,
  Share2,
  Calendar,
  Layers,
  Coins,
  HardDrive,
  ArrowUpRight,
  ShieldCheck,
  Plus
} from 'lucide-react';
import { useAuthStore } from '../../stores/authStore';
import { useWorkspaceStore } from '../../stores/workspaceStore';
import api from '../../services/api';

interface DashboardOverviewViewProps {
  onNavigateTab: (tab: string) => void;
}

export const DashboardOverviewView: React.FC<DashboardOverviewViewProps> = ({
  onNavigateTab,
}) => {
  const { user } = useAuthStore();
  const { activeCompany, quota: workspaceQuota, setQuota } = useWorkspaceStore();
  const [profileData, setProfileData] = useState<any>(null);

  useEffect(() => {
    if (workspaceQuota) return;
    const fetchCompanyData = async () => {
      try {
        const res = await api.get('/company/profile');
        if (res.data.success) {
          setProfileData(res.data.data);
          setQuota(res.data.data.quotas);
        }
      } catch (err) {
        console.error('Gagal mengambil data perusahaan:', err);
      }
    };

    fetchCompanyData();
  }, [activeCompany?.id, workspaceQuota]);

  const quotas = profileData?.quotas || workspaceQuota;

  const formatBytes = (bytes: number) => {
    if (bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
  };

  return (
    <div className="space-y-8">
      {/* Welcome Banner */}
      <div className="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
        <div>
          <div className="flex items-center space-x-2 text-xs font-bold text-brand-600 uppercase tracking-wider mb-2">
            <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
            <span>Workspace: {activeCompany?.name}</span>
            <span className="text-slate-300">•</span>
            <span className="text-slate-500 font-semibold">{activeCompany?.role_display || 'Member'}</span>
          </div>
          <h1 className="text-2xl sm:text-3xl font-extrabold text-navy-900 tracking-tight">
            Selamat Datang Kembali, {user?.name}! 👋
          </h1>
          <p className="text-sm text-slate-500 mt-1">
            Pantau seluruh aktivitas media sosial, jadwal kampanye, dan kuota AI dari dashboard terpusat.
          </p>
        </div>

        <div className="flex items-center space-x-3 w-full sm:w-auto">
          <button
            onClick={() => onNavigateTab('composer')}
            className="flex-1 sm:flex-initial px-5 py-2.5 rounded-xl gradient-ai-bg text-white font-bold text-xs shadow-md shadow-brand-500/20 hover:opacity-95 transition-all flex items-center justify-center space-x-2"
          >
            <Plus className="w-4 h-4" />
            <span>Tulis Konten Baru</span>
          </button>
        </div>
      </div>

      {/* KPI Stats Cards Grid */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        {/* Card 1: Akun Terhubung */}
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-500 uppercase tracking-wider">Akun Sosial</span>
            <div className="w-8 h-8 rounded-lg bg-pink-50 text-pink-600 flex items-center justify-center">
              <Share2 className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-4">
            <div className="text-2xl font-black text-navy-900">
              {quotas ? `${quotas.used_social_accounts} / ${quotas.max_social_accounts ?? '∞'}` : '...'}
            </div>
            <div className="flex items-center space-x-1.5 text-xs text-emerald-600 font-semibold mt-1">
              <span>Status akun aktif</span>
            </div>
          </div>
          <button
            onClick={() => onNavigateTab('social')}
            className="mt-4 pt-3 border-t border-slate-100 text-xs font-bold text-brand-600 hover:text-brand-700 flex items-center justify-between"
          >
            <span>Kelola Akun</span>
            <ArrowUpRight className="w-3.5 h-3.5" />
          </button>
        </div>

        {/* Card 2: Konten Bulan Ini */}
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-500 uppercase tracking-wider">Konten Terbit</span>
            <div className="w-8 h-8 rounded-lg bg-brand-50 text-brand-600 flex items-center justify-center">
              <Calendar className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-4">
            <div className="text-2xl font-black text-navy-900">
              {quotas ? `${quotas.used_monthly_posts} / ${quotas.monthly_post_limit ?? '∞'} Pos` : '...'}
            </div>
            <div className="flex items-center space-x-1.5 text-xs text-slate-500 font-semibold mt-1">
              <span>Bulan berjalan</span>
            </div>
          </div>
          <button
            onClick={() => onNavigateTab('calendar')}
            className="mt-4 pt-3 border-t border-slate-100 text-xs font-bold text-brand-600 hover:text-brand-700 flex items-center justify-between"
          >
            <span>Lihat Kalender</span>
            <ArrowUpRight className="w-3.5 h-3.5" />
          </button>
        </div>

        {/* Card 3: Kredit AI / Provider AI Perusahaan */}
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-500 uppercase tracking-wider">
              {quotas?.has_connected_ai ? 'Kredit AI Perusahaan' : 'Kredit AI'}
            </span>
            <div className="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center">
              <Coins className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-4">
            {quotas && !quotas.has_connected_ai && (quotas.ai_credit_balance ?? 0) === 0 ? (
              <>
                <div className="text-2xl font-black text-slate-900">0</div>
                <div className="text-xs text-amber-700 font-semibold mt-1">
                  Belum terkoneksi AI perusahaan
                </div>
              </>
            ) : quotas?.has_connected_ai && quotas?.active_ai_provider ? (
              <>
                <div className="text-2xl font-black text-navy-900">
                  {(quotas.ai_credit_balance ?? 0).toLocaleString('id-ID')}
                </div>
                <div className="flex items-center space-x-1.5 text-xs text-brand-600 font-semibold mt-1 truncate">
                  <Sparkles className="w-3.5 h-3.5 text-brand-600 shrink-0" />
                  <span className="truncate">
                    {quotas.active_ai_provider.label} • Est. ${Number(quotas.ai_total_estimated_cost_usd ?? 0).toFixed(4)}
                  </span>
                </div>
              </>
            ) : (
              <>
                <div className="text-2xl font-black text-navy-900">
                  {quotas ? (quotas.ai_credit_balance ?? 0).toLocaleString('id-ID') : '...'}
                </div>
                <div className="flex items-center space-x-1.5 text-xs text-brand-600 font-semibold mt-1">
                  <Sparkles className="w-3.5 h-3.5 text-amber-500" />
                  <span>{quotas?.plan_name || 'Kuota AI Workspace'}</span>
                </div>
              </>
            )}
          </div>
          <button
            onClick={() => onNavigateTab(!quotas?.has_connected_ai ? 'agents' : 'ai')}
            className="mt-4 pt-3 border-t border-slate-100 text-xs font-bold text-brand-600 hover:text-brand-700 flex items-center justify-between"
          >
            <span>{!quotas?.has_connected_ai ? 'Hubungkan AI Perusahaan' : 'Buka AI Studio'}</span>
            <ArrowUpRight className="w-3.5 h-3.5" />
          </button>
        </div>

        {/* Card 4: Penyimpanan S3 */}
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-500 uppercase tracking-wider">Kapasitas Media</span>
            <div className="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
              <HardDrive className="w-4 h-4" />
            </div>
          </div>
          <div className="mt-4">
            <div className="text-2xl font-black text-navy-900">
              {quotas ? formatBytes(quotas.used_storage_bytes ?? 0) : '...'}
            </div>
            <div className="flex items-center space-x-1.5 text-xs text-slate-500 font-semibold mt-1">
              <span>
                {quotas?.max_storage_bytes
                  ? `Batas ${formatBytes(quotas.max_storage_bytes)} (${quotas.plan_name || 'Paket Aktif'})`
                  : 'Memuat batas paket...'}
              </span>
            </div>
          </div>
          <button
            onClick={() => onNavigateTab('media')}
            className="mt-4 pt-3 border-t border-slate-100 text-xs font-bold text-brand-600 hover:text-brand-700 flex items-center justify-between"
          >
            <span>Pustaka Aset</span>
            <ArrowUpRight className="w-3.5 h-3.5" />
          </button>
        </div>
      </div>

      {/* Security & Tenant Isolation Status */}
      <div className="bg-slate-900 text-white rounded-2xl p-6 border border-slate-800 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
        <div className="flex items-center space-x-3">
          <div className="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center flex-shrink-0">
            <ShieldCheck className="w-6 h-6" />
          </div>
          <div>
            <h4 className="text-sm font-bold text-white">Status Keamanan Multi-Tenant: Terisolasi Penuh (Active)</h4>
            <p className="text-xs text-slate-400 mt-0.5">
              Enkripsi token AES-256-CBC aktif. Seluruh query database terisolasi di tingkat ORM melalui CompanyScope (Zero Data Leakage).
            </p>
          </div>
        </div>
        <div className="text-xs font-mono px-3 py-1.5 rounded-lg bg-slate-800 text-slate-300 border border-slate-700 flex-shrink-0">
          Company ID: {activeCompany?.id ? `${activeCompany.id.substring(0, 8)}...` : 'N/A'}
        </div>
      </div>

      {/* Quick Action Feature Panels */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div
          onClick={() => onNavigateTab('ai')}
          className="p-6 rounded-2xl bg-gradient-to-br from-brand-500/5 to-emerald-500/10 border border-brand-100 hover:border-brand-300 cursor-pointer transition-all hover:shadow-md"
        >
          <div className="w-10 h-10 rounded-xl gradient-ai-bg text-white flex items-center justify-center mb-4">
            <Sparkles className="w-5 h-5" />
          </div>
          <h3 className="text-base font-bold text-navy-900">AI Content Studio</h3>
          <p className="text-xs text-slate-600 mt-1 leading-relaxed">
            Hasilkan caption menarik, ide konten mingguan, naskah video TikTok, dan analisis tagar viral yang disesuaikan dengan suara brand Anda.
          </p>
        </div>

        <div
          onClick={() => onNavigateTab('calendar')}
          className="p-6 rounded-2xl bg-white border border-slate-200 hover:border-brand-300 cursor-pointer transition-all hover:shadow-md"
        >
          <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center mb-4">
            <Calendar className="w-5 h-5" />
          </div>
          <h3 className="text-base font-bold text-navy-900">Kalender Penjadwalan</h3>
          <p className="text-xs text-slate-600 mt-1 leading-relaxed">
            Atur jadwal tayang postingan di kalender interaktif bulanan atau mingguan dengan fitur drag-and-drop.
          </p>
        </div>

        <div
          onClick={() => onNavigateTab('media')}
          className="p-6 rounded-2xl bg-white border border-slate-200 hover:border-brand-300 cursor-pointer transition-all hover:shadow-md"
        >
          <div className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-4">
            <Layers className="w-5 h-5" />
          </div>
          <h3 className="text-base font-bold text-navy-900">Transcoding FFmpeg & Media</h3>
          <p className="text-xs text-slate-600 mt-1 leading-relaxed">
            Upload video dan biarkan sistem memproses kompresi resolusi 1080p, pemotongan rasio 9:16, serta ekstraksi thumbnail otomatis.
          </p>
        </div>
      </div>
    </div>
  );
};
