import React, { useState, useEffect } from 'react';
import {
  TrendingUp,
  TrendingDown,
  Users,
  Eye,
  Heart,
  MessageCircle,
  Share2,
  FileDown,
  RefreshCw,
  ExternalLink,
  Video,
  Layers,
  FileText,
  Table,
  CheckCircle2,
  Sparkles,
  Bookmark,
  MousePointerClick,
  Clock,
  AlertTriangle
} from 'lucide-react';
import api from '../../services/api';
import { notify } from '../../components/ui';

interface OverviewMetrics {
  period: {
    start_date: string;
    end_date: string;
    days: number;
  };
  totals: {
    reach: number;
    impressions: number;
    views: number;
    interactions: number;
    likes: number;
    comments: number;
    shares: number;
    engagement_rate: number;
    published_posts: number;
  };
  growth_percentage: {
    reach: number;
    impressions: number;
    views: number;
    interactions: number;
    engagement_rate: number;
  };
  has_real_data: boolean;
}

interface PlatformMetric {
  platform: string;
  name: string;
  posts_count: number;
  reach: number;
  impressions: number;
  views: number;
  interactions: number;
  engagement_rate: number;
  share_of_voice: number;
}

interface TimeSeriesPoint {
  date: string;
  formatted_date: string;
  reach: number;
  impressions: number;
  interactions: number;
  views: number;
  posts_count: number;
}

interface TopPost {
  metric_id: string;
  post_id: string;
  title: string;
  brand_name: string;
  platform: string;
  platform_post_id: string;
  published_at: string;
  external_post_url: string | null;
  views: number;
  likes: number;
  comments: number;
  shares: number;
  saves?: number;
  clicks?: number;
  watch_time_seconds?: number;
  reach: number;
  impressions: number;
  engagement_rate: number;
  metric_availability?: Record<string, string>;
}

interface AccountComparisonItem {
  social_account_id: string;
  account_name: string;
  username: string | null;
  platform: string;
  followers: number;
  follower_growth: number;
  reach: number;
  impressions: number;
  views: number;
  interactions: number;
  saves: number;
  clicks: number;
  watch_time_seconds: number;
}

interface AiAnalyticsInsights {
  summary?: string;
  key_findings?: string[];
  recommendations?: string[];
  data_limitations?: string;
}

interface BrandOption {
  id: string;
  name: string;
}

export const AnalyticsDashboardView: React.FC = () => {
  const [period, setPeriod] = useState<'7d' | '30d' | '90d' | 'custom'>('30d');
  const [customStartDate, setCustomStartDate] = useState<string>(() => {
    const d = new Date();
    d.setDate(d.getDate() - 14);
    return d.toISOString().slice(0, 10);
  });
  const [customEndDate, setCustomEndDate] = useState<string>(() => new Date().toISOString().slice(0, 10));
  const [selectedBrand, setSelectedBrand] = useState<string>('');
  const [brands, setBrands] = useState<BrandOption[]>([]);
  
  const [loading, setLoading] = useState<boolean>(true);
  const [syncing, setSyncing] = useState<boolean>(false);
  const [syncFeedback, setSyncFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  const [overview, setOverview] = useState<OverviewMetrics | null>(null);
  const [platforms, setPlatforms] = useState<PlatformMetric[]>([]);
  const [timeSeries, setTimeSeries] = useState<TimeSeriesPoint[]>([]);
  const [topPosts, setTopPosts] = useState<TopPost[]>([]);
  const [accountsComparison, setAccountsComparison] = useState<AccountComparisonItem[]>([]);
  const [aiInsights, setAiInsights] = useState<AiAnalyticsInsights | null>(null);
  const [insightsBasis, setInsightsBasis] = useState<{ has_real_data?: boolean } | null>(null);
  const [loadingInsights, setLoadingInsights] = useState<boolean>(false);

  // Hover state for interactive chart tooltip
  const [hoveredPoint, setHoveredPoint] = useState<TimeSeriesPoint | null>(null);

  // Modal ekspor laporan
  const [isExportModalOpen, setIsExportModalOpen] = useState<boolean>(false);
  const [exportFormat, setExportFormat] = useState<'pdf' | 'xlsx'>('pdf');
  const [exporting, setExporting] = useState<boolean>(false);

  useEffect(() => {
    fetchBrands();
  }, []);

  useEffect(() => {
    fetchAllAnalyticsData();
  }, [period, selectedBrand, customStartDate, customEndDate]);

  const fetchBrands = async () => {
    try {
      const res = await api.get('/brands');
      if (res.data.success && Array.isArray(res.data.data)) {
        setBrands(res.data.data);
      }
    } catch {
      // Ignore
    }
  };

  const buildAnalyticsParams = () => {
    const params: Record<string, string> = {};
    if (period === 'custom') {
      params.start_date = customStartDate;
      params.end_date = customEndDate;
    } else {
      params.period = period;
    }
    if (selectedBrand) {
      params.brand_id = selectedBrand;
    }
    return params;
  };

  const fetchAllAnalyticsData = async () => {
    setLoading(true);
    try {
      const params = buildAnalyticsParams();

      const [resOverview, resPlatforms, resSeries, resTopPosts, resAccounts] = await Promise.all([
        api.get('/analytics/overview', { params }),
        api.get('/analytics/platforms', { params }),
        api.get('/analytics/time-series', { params }),
        api.get('/analytics/top-posts', { params: { ...params, limit: '5' } }),
        api.get('/analytics/accounts', { params }).catch(() => null),
      ]);

      if (resOverview.data.success) {
        setOverview(resOverview.data.data);
      }
      if (resPlatforms.data.success) {
        setPlatforms(resPlatforms.data.data);
      }
      if (resSeries.data.success) {
        setTimeSeries(resSeries.data.data);
      }
      if (resTopPosts.data.success) {
        setTopPosts(resTopPosts.data.data);
      }
      if (resAccounts?.data?.success && Array.isArray(resAccounts.data.data)) {
        setAccountsComparison(resAccounts.data.data);
      }
    } catch (err) {
      console.error('Failed to load analytics data', err);
    } finally {
      setLoading(false);
    }
  };

  const handleGenerateAiInsights = async () => {
    setLoadingInsights(true);
    try {
      const res = await api.post('/analytics/insights', buildAnalyticsParams());
      if (res.data.success) {
        setAiInsights(res.data.data?.insights || null);
        setInsightsBasis({ has_real_data: res.data.data?.has_real_data });
        notify.success('Insight analitik AI berhasil dihasilkan.');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menghasilkan insight analitik AI.');
    } finally {
      setLoadingInsights(false);
    }
  };

  const handleSyncNow = async () => {
    setSyncing(true);
    setSyncFeedback(null);
    try {
      const res = await api.post('/analytics/sync-now');
      if (res.data.success) {
        setSyncFeedback({
          type: 'success',
          message: `Sinkronisasi berhasil! ${res.data.data?.synced_count ?? 0} metrik postingan diperbarui.`,
        });
        fetchAllAnalyticsData();
      }
    } catch {
      setSyncFeedback({
        type: 'error',
        message: 'Sinkronisasi gagal. Pastikan token akun media sosial masih aktif.',
      });
    } finally {
      setSyncing(false);
      setTimeout(() => setSyncFeedback(null), 5000);
    }
  };

  const handleDownloadExport = async () => {
    setExporting(true);
    try {
      const endpoint = exportFormat === 'pdf' ? '/analytics/export/pdf' : '/analytics/export/excel';
      const params: Record<string, string> = {
        export_format: exportFormat,
        ...buildAnalyticsParams(),
      };

      const response = await api.post(endpoint, params, {
        responseType: 'blob',
      });

      // Buat URL blob dan trigger download otomatis
      const blob = new Blob([response.data], {
        type:
          exportFormat === 'pdf'
            ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      });
      const url = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `awakai_analytics_report_${period}.${exportFormat === 'pdf' ? 'pdf' : 'xlsx'}`);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      notify.success(`Laporan ${exportFormat.toUpperCase()} berhasil diunduh.`);
      setIsExportModalOpen(false);
    } catch (err) {
      console.error('Export download failed', err);
      notify.error('Gagal mengekspor laporan. Silakan coba kembali.');
    } finally {
      setExporting(false);
    }
  };

  // Helper format angka besar (12.4K, 1.2M)
  const formatNumber = (num: number): string => {
    if (num >= 1_000_000) return (num / 1_000_000).toFixed(1) + 'M';
    if (num >= 1_000) return (num / 1_000).toFixed(1) + 'K';
    return num.toLocaleString('id-ID');
  };

  // Platform styling badge
  const getPlatformBadge = (platform: string) => {
    switch (platform.toLowerCase()) {
      case 'instagram':
        return { bg: 'bg-pink-50 text-pink-700 border-pink-200', dot: 'bg-pink-500', name: 'Instagram' };
      case 'facebook':
        return { bg: 'bg-blue-50 text-blue-700 border-blue-200', dot: 'bg-blue-600', name: 'Facebook' };
      case 'youtube':
        return { bg: 'bg-red-50 text-red-700 border-red-200', dot: 'bg-red-600', name: 'YouTube' };
      case 'tiktok':
        return { bg: 'bg-slate-900 text-white border-slate-700', dot: 'bg-emerald-400', name: 'TikTok' };
      case 'linkedin':
        return { bg: 'bg-sky-50 text-sky-800 border-sky-200', dot: 'bg-sky-600', name: 'LinkedIn' };
      case 'telegram':
        return { bg: 'bg-cyan-50 text-cyan-800 border-cyan-200', dot: 'bg-cyan-500', name: 'Telegram' };
      default:
        return { bg: 'bg-slate-100 text-slate-700 border-slate-200', dot: 'bg-slate-500', name: platform };
    }
  };

  // Hitung nilai maksimum untuk scaling diagram SVG
  const maxReachInSeries = Math.max(...timeSeries.map(p => p.reach), 100);
  const maxImpressionsInSeries = Math.max(...timeSeries.map(p => p.impressions), 100);
  const maxInteractionsInSeries = Math.max(...timeSeries.map(p => p.interactions), 10);
  const chartHeight = 180;
  const chartWidth = 700;

  return (
    <div className="space-y-6 max-w-7xl mx-auto pb-12">
      {/* Top Header & Actions */}
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-2xl font-black text-navy-900 tracking-tight">
              Analitik & Laporan Performa
            </h1>
            <span className="px-2.5 py-0.5 rounded-full text-xs font-bold bg-brand-50 text-brand-700 border border-brand-200">
              API Resmi
            </span>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Metrik performa konten langsung dari API Meta, YouTube, TikTok, LinkedIn, dan Telegram.
          </p>
        </div>

        {/* Filters and Action Buttons */}
        <div className="flex flex-wrap items-center gap-2.5">
          {/* Period selector */}
          <div className="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200 text-xs font-semibold">
            <button
              onClick={() => setPeriod('7d')}
              className={`px-3 py-1.5 rounded-lg transition-all ${
                period === '7d' ? 'bg-white text-navy-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              7 Hari
            </button>
            <button
              onClick={() => setPeriod('30d')}
              className={`px-3 py-1.5 rounded-lg transition-all ${
                period === '30d' ? 'bg-white text-navy-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              30 Hari
            </button>
            <button
              onClick={() => setPeriod('90d')}
              className={`px-3 py-1.5 rounded-lg transition-all ${
                period === '90d' ? 'bg-white text-navy-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              90 Hari
            </button>
            <button
              onClick={() => setPeriod('custom')}
              className={`px-3 py-1.5 rounded-lg transition-all ${
                period === 'custom' ? 'bg-white text-navy-900 shadow-sm font-bold' : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Kustom
            </button>
          </div>

          {period === 'custom' && (
            <div className="flex items-center gap-1.5 text-xs">
              <input
                type="date"
                value={customStartDate}
                max={customEndDate}
                onChange={(e) => setCustomStartDate(e.target.value)}
                className="px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-700"
              />
              <span className="text-slate-400">–</span>
              <input
                type="date"
                value={customEndDate}
                min={customStartDate}
                onChange={(e) => setCustomEndDate(e.target.value)}
                className="px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-700"
              />
            </div>
          )}

          {/* Brand Filter */}
          {brands.length > 0 && (
            <div className="relative">
              <select
                value={selectedBrand}
                onChange={(e) => setSelectedBrand(e.target.value)}
                className="pl-3 pr-8 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
              >
                <option value="">Semua Brand</option>
                {brands.map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.name}
                  </option>
                ))}
              </select>
            </div>
          )}

          {/* Sync Button */}
          <button
            onClick={handleSyncNow}
            disabled={syncing}
            className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition-all shadow-sm disabled:opacity-60"
            title="Tarik data metrik terbaru dari API platform"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${syncing ? 'animate-spin text-brand-600' : ''}`} />
            <span>{syncing ? 'Menyinkronkan...' : 'Sinkronkan'}</span>
          </button>

          {/* Export Report Button */}
          <button
            onClick={() => setIsExportModalOpen(true)}
            className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-gradient-to-r from-brand-600 to-brand-600 hover:from-brand-700 hover:to-brand-700 text-white text-xs font-bold shadow-md shadow-brand-500/20 transition-all"
          >
            <FileDown className="w-3.5 h-3.5" />
            <span>Ekspor Laporan</span>
          </button>
        </div>
      </div>

      {/* Sync feedback banner */}
      {syncFeedback && (
        <div
          className={`px-4 py-3 rounded-xl text-xs font-medium flex items-center justify-between border ${
            syncFeedback.type === 'error'
              ? 'bg-rose-50 border-rose-200 text-rose-800'
              : 'bg-emerald-50 border-emerald-200 text-emerald-800'
          }`}
        >
          <div className="flex items-center gap-2">
            <CheckCircle2 className={`w-4 h-4 ${syncFeedback.type === 'error' ? 'text-rose-600' : 'text-emerald-600'}`} />
            <span>{syncFeedback.message}</span>
          </div>
          <button onClick={() => setSyncFeedback(null)} className="text-emerald-600 hover:text-emerald-900 font-bold">
            ×
          </button>
        </div>
      )}

      {/* Loading state skeleton */}
      {loading && !overview ? (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 animate-pulse">
          {[...Array(5)].map((_, i) => (
            <div key={i} className="bg-white p-5 rounded-2xl border border-slate-200 h-32" />
          ))}
        </div>
      ) : (
        <>
          {/* KPI Summary Cards (5 Cards) */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            {/* 1. Total Reach */}
            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm hover:border-slate-300 transition-all">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-500">Jangkauan (Reach)</span>
                <div className="w-8 h-8 rounded-lg bg-brand-50 text-brand-600 flex items-center justify-center">
                  <Users className="w-4 h-4" />
                </div>
              </div>
              <div className="mt-3">
                <div className="text-2xl font-black text-navy-900 tracking-tight">
                  {formatNumber(overview?.totals.reach ?? 0)}
                </div>
                <div className="flex items-center gap-1 mt-1 text-xs font-semibold">
                  {(overview?.growth_percentage.reach ?? 0) >= 0 ? (
                    <span className="text-emerald-600 flex items-center">
                      <TrendingUp className="w-3.5 h-3.5 mr-0.5" />
                      +{overview?.growth_percentage.reach}%
                    </span>
                  ) : (
                    <span className="text-rose-600 flex items-center">
                      <TrendingDown className="w-3.5 h-3.5 mr-0.5" />
                      {overview?.growth_percentage.reach}%
                    </span>
                  )}
                  <span className="text-slate-400 font-normal">vs lalu</span>
                </div>
              </div>
            </div>

            {/* 2. Total Impressions */}
            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm hover:border-slate-300 transition-all">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-500">Total Impresi</span>
                <div className="w-8 h-8 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center">
                  <Eye className="w-4 h-4" />
                </div>
              </div>
              <div className="mt-3">
                <div className="text-2xl font-black text-navy-900 tracking-tight">
                  {formatNumber(overview?.totals.impressions ?? 0)}
                </div>
                <div className="flex items-center gap-1 mt-1 text-xs font-semibold">
                  {(overview?.growth_percentage.impressions ?? 0) >= 0 ? (
                    <span className="text-emerald-600 flex items-center">
                      <TrendingUp className="w-3.5 h-3.5 mr-0.5" />
                      +{overview?.growth_percentage.impressions}%
                    </span>
                  ) : (
                    <span className="text-rose-600 flex items-center">
                      <TrendingDown className="w-3.5 h-3.5 mr-0.5" />
                      {overview?.growth_percentage.impressions}%
                    </span>
                  )}
                  <span className="text-slate-400 font-normal">vs lalu</span>
                </div>
              </div>
            </div>

            {/* 3. Engagement Rate */}
            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm hover:border-slate-300 transition-all">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-500">Rata-rata Engagement</span>
                <div className="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                  <TrendingUp className="w-4 h-4" />
                </div>
              </div>
              <div className="mt-3">
                <div className="text-2xl font-black text-navy-900 tracking-tight">
                  {(overview?.totals.engagement_rate ?? 0).toFixed(2)}%
                </div>
                <div className="flex items-center gap-1 mt-1 text-xs font-semibold">
                  {(overview?.growth_percentage.engagement_rate ?? 0) >= 0 ? (
                    <span className="text-emerald-600 flex items-center">
                      <TrendingUp className="w-3.5 h-3.5 mr-0.5" />
                      +{overview?.growth_percentage.engagement_rate ?? 0}%
                    </span>
                  ) : (
                    <span className="text-rose-600 flex items-center">
                      <TrendingDown className="w-3.5 h-3.5 mr-0.5" />
                      {overview?.growth_percentage.engagement_rate ?? 0}%
                    </span>
                  )}
                  <span className="text-slate-400 font-normal">vs lalu</span>
                </div>
              </div>
            </div>

            {/* 4. Total Video Views */}
            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm hover:border-slate-300 transition-all">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-500">Penayangan Video</span>
                <div className="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center">
                  <Video className="w-4 h-4" />
                </div>
              </div>
              <div className="mt-3">
                <div className="text-2xl font-black text-navy-900 tracking-tight">
                  {formatNumber(overview?.totals.views ?? 0)}
                </div>
                <div className="flex items-center gap-1 mt-1 text-xs font-semibold">
                  {(overview?.growth_percentage.views ?? 0) >= 0 ? (
                    <span className="text-emerald-600 flex items-center">
                      <TrendingUp className="w-3.5 h-3.5 mr-0.5" />
                      +{overview?.growth_percentage.views}%
                    </span>
                  ) : (
                    <span className="text-rose-600 flex items-center">
                      <TrendingDown className="w-3.5 h-3.5 mr-0.5" />
                      {overview?.growth_percentage.views}%
                    </span>
                  )}
                  <span className="text-slate-400 font-normal">vs lalu</span>
                </div>
              </div>
            </div>

            {/* 5. Total Interactions */}
            <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm hover:border-slate-300 transition-all">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-500">Total Interaksi</span>
                <div className="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center">
                  <Heart className="w-4 h-4" />
                </div>
              </div>
              <div className="mt-3">
                <div className="text-2xl font-black text-navy-900 tracking-tight">
                  {formatNumber(overview?.totals.interactions ?? 0)}
                </div>
                <div className="flex items-center gap-2 mt-1 text-[11px] text-slate-400">
                  <span className="flex items-center gap-0.5">
                    <Heart className="w-3 h-3 text-rose-500" /> {formatNumber(overview?.totals.likes ?? 0)}
                  </span>
                  <span className="flex items-center gap-0.5">
                    <MessageCircle className="w-3 h-3 text-blue-500" /> {formatNumber(overview?.totals.comments ?? 0)}
                  </span>
                  <span className="flex items-center gap-0.5">
                    <Share2 className="w-3 h-3 text-brand-500" /> {formatNumber(overview?.totals.shares ?? 0)}
                  </span>
                </div>
              </div>
            </div>
          </div>

          {/* Interactive Chart Section: Performance Trends */}
          <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-slate-100 gap-2">
              <div>
                <h3 className="text-base font-bold text-navy-900">
                  Tren Performa Konten Harian
                </h3>
                <p className="text-xs text-slate-500">
                  Perkembangan jangkauan (Reach) dan impresi harian sepanjang periode {overview?.period.days ?? 30} hari.
                </p>
              </div>

              {/* Chart Legend */}
              <div className="flex items-center gap-4 text-xs font-semibold">
                <div className="flex items-center gap-1.5">
                  <div className="w-3 h-3 rounded-full bg-brand-500" />
                  <span className="text-slate-700">Jangkauan (Reach)</span>
                </div>
                <div className="flex items-center gap-1.5">
                  <div className="w-3 h-3 rounded-full bg-sky-400" />
                  <span className="text-slate-700">Impresi</span>
                </div>
                <div className="flex items-center gap-1.5">
                  <div className="w-3 h-3 rounded-full bg-emerald-500" />
                  <span className="text-slate-700">Interaksi</span>
                </div>
              </div>
            </div>

            {/* SVG Visual Representation */}
            <div className="relative mt-6 pt-4">
              {timeSeries.length === 0 ? (
                <div className="h-48 flex items-center justify-center text-slate-400 text-xs">
                  Belum ada data metrik harian pada rentang waktu ini.
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <svg
                    viewBox={`0 0 ${chartWidth} ${chartHeight}`}
                    className="w-full h-48 select-none"
                    preserveAspectRatio="none"
                  >
                    {/* Horizontal grid lines */}
                    <line x1="0" y1="0" x2={chartWidth} y2="0" stroke="#f1f5f9" strokeWidth="1" />
                    <line x1="0" y1={chartHeight * 0.33} x2={chartWidth} y2={chartHeight * 0.33} stroke="#f1f5f9" strokeWidth="1" />
                    <line x1="0" y1={chartHeight * 0.66} x2={chartWidth} y2={chartHeight * 0.66} stroke="#f1f5f9" strokeWidth="1" />
                    <line x1="0" y1={chartHeight} x2={chartWidth} y2={chartHeight} stroke="#e2e8f0" strokeWidth="1" />

                    {/* Area fill for Impressions */}
                    {timeSeries.length > 1 && (
                      <polygon
                        fill="rgba(56, 189, 248, 0.12)"
                        points={`
                          0,${chartHeight} 
                          ${timeSeries.map((p, idx) => {
                            const x = (idx / (timeSeries.length - 1)) * chartWidth;
                            const y = chartHeight - (p.impressions / maxImpressionsInSeries) * (chartHeight - 20);
                            return `${x},${y}`;
                          }).join(' ')} 
                          ${chartWidth},${chartHeight}
                        `}
                      />
                    )}

                    {/* Polyline for Impressions (Sky) */}
                    {timeSeries.length > 1 && (
                      <polyline
                        fill="none"
                        stroke="#38bdf8"
                        strokeWidth="2"
                        strokeDasharray="4 2"
                        points={timeSeries.map((p, idx) => {
                          const x = (idx / (timeSeries.length - 1)) * chartWidth;
                          const y = chartHeight - (p.impressions / maxImpressionsInSeries) * (chartHeight - 20);
                          return `${x},${y}`;
                        }).join(' ')}
                      />
                    )}

                    {/* Area fill for Reach */}
                    {timeSeries.length > 1 && (
                      <polygon
                        fill="rgba(99, 102, 241, 0.18)"
                        points={`
                          0,${chartHeight} 
                          ${timeSeries.map((p, idx) => {
                            const x = (idx / (timeSeries.length - 1)) * chartWidth;
                            const y = chartHeight - (p.reach / maxReachInSeries) * (chartHeight - 20);
                            return `${x},${y}`;
                          }).join(' ')} 
                          ${chartWidth},${chartHeight}
                        `}
                      />
                    )}

                    {/* Polyline for Reach (Indigo) */}
                    {timeSeries.length > 1 && (
                      <polyline
                        fill="none"
                        stroke="#16A34A"
                        strokeWidth="2.5"
                        points={timeSeries.map((p, idx) => {
                          const x = (idx / (timeSeries.length - 1)) * chartWidth;
                          const y = chartHeight - (p.reach / maxReachInSeries) * (chartHeight - 20);
                          return `${x},${y}`;
                        }).join(' ')}
                      />
                    )}

                    {/* Polyline for Interactions (Emerald) */}
                    {timeSeries.length > 1 && (
                      <polyline
                        fill="none"
                        stroke="#10b981"
                        strokeWidth="2"
                        points={timeSeries.map((p, idx) => {
                          const x = (idx / (timeSeries.length - 1)) * chartWidth;
                          const y = chartHeight - (p.interactions / maxInteractionsInSeries) * (chartHeight - 20);
                          return `${x},${y}`;
                        }).join(' ')}
                      />
                    )}

                    {/* Hover points on SVG */}
                    {timeSeries.map((p, idx) => {
                      const x = timeSeries.length > 1 ? (idx / (timeSeries.length - 1)) * chartWidth : chartWidth / 2;
                      const yReach = chartHeight - (p.reach / maxReachInSeries) * (chartHeight - 20);
                      return (
                        <g key={p.date} className="cursor-pointer" onMouseEnter={() => setHoveredPoint(p)}>
                          <circle
                            cx={x}
                            cy={yReach}
                            r={hoveredPoint?.date === p.date ? 6 : 3.5}
                            fill="#16A34A"
                            stroke="#ffffff"
                            strokeWidth="2"
                          />
                        </g>
                      );
                    })}
                  </svg>

                  {/* Dates horizontal labels */}
                  <div className="flex justify-between text-[11px] font-semibold text-slate-400 mt-2 px-1">
                    {timeSeries.filter((_, i) => i % Math.max(1, Math.floor(timeSeries.length / 7)) === 0).map((p) => (
                      <span key={p.date}>{p.formatted_date}</span>
                    ))}
                  </div>
                </div>
              )}

              {/* Hover Tooltip Box */}
              {hoveredPoint && (
                <div className="absolute top-2 right-4 bg-navy-950 text-white text-xs p-3 rounded-xl shadow-xl border border-slate-800 z-10 animate-fade-in pointer-events-none">
                  <div className="font-bold text-slate-300 pb-1 border-b border-slate-800 mb-2">
                    {hoveredPoint.date} ({hoveredPoint.formatted_date})
                  </div>
                  <div className="space-y-1">
                    <div className="flex items-center justify-between gap-4">
                      <span className="text-brand-400">Jangkauan:</span>
                      <span className="font-bold">{hoveredPoint.reach.toLocaleString('id-ID')}</span>
                    </div>
                    <div className="flex items-center justify-between gap-4">
                      <span className="text-sky-400">Impresi:</span>
                      <span className="font-bold">{hoveredPoint.impressions.toLocaleString('id-ID')}</span>
                    </div>
                    <div className="flex items-center justify-between gap-4">
                      <span className="text-emerald-400">Interaksi:</span>
                      <span className="font-bold">{hoveredPoint.interactions.toLocaleString('id-ID')}</span>
                    </div>
                  </div>
                </div>
              )}
            </div>
          </div>

          {/* Two Columns: Platform Comparison (Left) & Top Performing Posts (Right) */}
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {/* Left 6 cols: Cross-Platform Performance Breakdown */}
            <div className="lg:col-span-6 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
              <div>
                <div className="flex items-center justify-between pb-4 border-b border-slate-100">
                  <div className="flex items-center gap-2">
                    <Layers className="w-4 h-4 text-brand-600" />
                    <h3 className="text-base font-bold text-navy-900">
                      Performa Lintas Platform
                    </h3>
                  </div>
                  <span className="text-xs text-slate-500 font-medium">
                    {platforms.filter((p) => p.posts_count > 0).length} Platform Aktif ({platforms.length} Didukung)
                  </span>
                </div>

                <div className="space-y-3.5 mt-4">
                  {platforms.map((p) => {
                    const badge = getPlatformBadge(p.platform);
                    return (
                      <div
                        key={p.platform}
                        className="p-3.5 rounded-xl border border-slate-100 hover:border-slate-200 bg-slate-50/50 transition-all"
                      >
                        <div className="flex items-center justify-between">
                          <div className="flex items-center gap-2">
                            <span className={`w-2 h-2 rounded-full ${badge.dot}`} />
                            <span className="text-xs font-bold text-navy-900">{p.name}</span>
                            <span className="text-[11px] text-slate-400 font-medium">
                              ({p.posts_count} post)
                            </span>
                          </div>
                          <div className="text-right">
                            <span className="text-xs font-black text-navy-900">
                              {p.engagement_rate.toFixed(2)}%
                            </span>
                            <span className="text-[10px] text-slate-400 block">engagement</span>
                          </div>
                        </div>

                        {/* Share of voice progress bar */}
                        <div className="mt-2.5">
                          <div className="flex items-center justify-between text-[11px] text-slate-500 mb-1">
                            <span>Share of Voice: {p.share_of_voice}%</span>
                            <span>{formatNumber(p.reach)} jangkauan</span>
                          </div>
                          <div className="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                            <div
                              className="bg-brand-600 h-1.5 rounded-full transition-all duration-500"
                              style={{ width: `${Math.max(p.share_of_voice, 2)}%` }}
                            />
                          </div>
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>

              <div className="mt-4 pt-3 border-t border-slate-100 text-[11px] text-slate-400 flex items-center justify-between">
                <span>Dihitung dari total like, komentar, & share resmi</span>
                <span className="font-semibold text-brand-600">Audit Compliance</span>
              </div>
            </div>

            {/* Right 6 cols: Top Performing Posts */}
            <div className="lg:col-span-6 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
              <div>
                <div className="flex items-center justify-between pb-4 border-b border-slate-100">
                  <div className="flex items-center gap-2">
                    <TrendingUp className="w-4 h-4 text-emerald-600" />
                    <h3 className="text-base font-bold text-navy-900">
                      Postingan Performa Terbaik (Top 5)
                    </h3>
                  </div>
                  <span className="text-xs text-slate-500 font-medium">
                    Peringkat Engagement
                  </span>
                </div>

                {topPosts.length === 0 ? (
                  <div className="py-12 text-center text-slate-400 text-xs">
                    Belum ada postingan terbit dengan metrik yang tercatat.
                  </div>
                ) : (
                  <div className="divide-y divide-slate-100 mt-2">
                    {topPosts.map((post, index) => {
                      const badge = getPlatformBadge(post.platform);
                      return (
                        <div key={post.metric_id} className="py-3 flex items-start justify-between gap-3">
                          <div className="flex items-start gap-2.5">
                            <div className="w-6 h-6 rounded-lg bg-slate-100 text-slate-700 font-black text-xs flex items-center justify-center shrink-0 mt-0.5">
                              #{index + 1}
                            </div>
                            <div>
                              <div className="flex items-center gap-1.5">
                                <span className={`px-2 py-0.5 rounded text-[10px] font-bold border ${badge.bg}`}>
                                  {badge.name}
                                </span>
                                <span className="text-[11px] text-slate-400 font-medium">
                                  {post.brand_name}
                                </span>
                              </div>
                              <h4 className="text-xs font-bold text-navy-900 mt-1 line-clamp-1">
                                {post.title}
                              </h4>
                              <div className="flex flex-wrap items-center gap-3 mt-1 text-[11px] text-slate-500">
                                <span className="flex items-center gap-1">
                                  <Heart className="w-3 h-3 text-rose-500" /> {formatNumber(post.likes)}
                                </span>
                                <span className="flex items-center gap-1">
                                  <MessageCircle className="w-3 h-3 text-blue-500" /> {formatNumber(post.comments)}
                                </span>
                                <span className="flex items-center gap-1">
                                  <Eye className="w-3 h-3 text-slate-400" /> {formatNumber(post.reach)} jangkauan
                                </span>
                                <span className="flex items-center gap-1">
                                  <Bookmark className="w-3 h-3 text-amber-500" />{' '}
                                  {post.metric_availability?.saves === 'unavailable'
                                    ? 'Tdk tersedia'
                                    : formatNumber(post.saves ?? 0)}
                                </span>
                                <span className="flex items-center gap-1">
                                  <MousePointerClick className="w-3 h-3 text-emerald-500" />{' '}
                                  {post.metric_availability?.clicks === 'unavailable'
                                    ? 'Tdk tersedia'
                                    : formatNumber(post.clicks ?? 0)}
                                </span>
                              </div>
                              {post.metric_availability &&
                                Object.values(post.metric_availability).some(
                                  (v) => v === 'unavailable' || v === 'permission_error'
                                ) && (
                                  <div className="mt-1 inline-flex items-center gap-1 text-[10px] text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded">
                                    <AlertTriangle className="w-2.5 h-2.5" />
                                    <span>Sebagian metrik tidak disediakan API platform</span>
                                  </div>
                                )}
                            </div>
                          </div>

                          <div className="text-right shrink-0">
                            <div className="px-2 py-1 rounded-lg bg-emerald-50 text-emerald-700 font-black text-xs inline-block">
                              {post.engagement_rate.toFixed(2)}%
                            </div>
                            {post.external_post_url && (
                              <a
                                href={post.external_post_url}
                                target="_blank"
                                rel="noreferrer"
                                className="text-[10px] text-brand-600 hover:text-brand-800 flex items-center justify-end gap-0.5 mt-1 font-semibold"
                              >
                                <span>Lihat Post</span>
                                <ExternalLink className="w-2.5 h-2.5" />
                              </a>
                            )}
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>

              <div className="mt-4 pt-3 border-t border-slate-100 text-[11px] text-slate-400 flex items-center justify-between">
                <span>Diperbarui otomatis tiap 6 jam via Scheduler</span>
                <span className="font-semibold text-slate-600">Post Metrics Log</span>
              </div>
            </div>
          </div>

          {/* Account Comparison & Honest AI Insights */}
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div className="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
              <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                  <h3 className="text-base font-bold text-navy-900">Perbandingan Performa Akun</h3>
                  <p className="text-xs text-slate-500">Metrik aktual saves, clicks, watch time &amp; pertumbuhan followers.</p>
                </div>
                <span className="text-xs font-semibold text-slate-500">{accountsComparison.length} akun</span>
              </div>
              {accountsComparison.length === 0 ? (
                <div className="py-8 text-center text-xs text-slate-400">
                  Belum ada data metrik tingkat akun yang tersinkronisasi.
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead className="text-[11px] uppercase text-slate-400 border-b border-slate-100">
                      <tr>
                        <th className="py-2 pr-3">Akun</th>
                        <th className="py-2 px-2 text-right">Followers</th>
                        <th className="py-2 px-2 text-right">Reach</th>
                        <th className="py-2 px-2 text-right">Saves</th>
                        <th className="py-2 px-2 text-right">Clicks</th>
                        <th className="py-2 pl-2 text-right">Watch Time</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {accountsComparison.map((acc) => (
                        <tr key={acc.social_account_id} className="hover:bg-slate-50">
                          <td className="py-2.5 pr-3">
                            <div className="font-bold text-navy-900">{acc.account_name}</div>
                            <div className="text-[11px] text-slate-400 capitalize">{acc.platform} {acc.username ? `• @${acc.username}` : ''}</div>
                          </td>
                          <td className="py-2.5 px-2 text-right font-semibold text-navy-900">
                            {formatNumber(acc.followers)}
                            <span className={`block text-[10px] ${acc.follower_growth >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
                              {acc.follower_growth >= 0 ? '+' : ''}{acc.follower_growth}
                            </span>
                          </td>
                          <td className="py-2.5 px-2 text-right">{formatNumber(acc.reach)}</td>
                          <td className="py-2.5 px-2 text-right">{formatNumber(acc.saves)}</td>
                          <td className="py-2.5 px-2 text-right">{formatNumber(acc.clicks)}</td>
                          <td className="py-2.5 pl-2 text-right font-mono">
                            <span className="inline-flex items-center gap-1"><Clock className="w-3 h-3 text-slate-400" />{acc.watch_time_seconds}s</span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            <div className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between space-y-4">
              <div>
                <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                  <div className="flex items-center gap-2">
                    <Sparkles className="w-4 h-4 text-brand-600" />
                    <h3 className="text-base font-bold text-navy-900">AI Performance Insights</h3>
                  </div>
                  <button
                    type="button"
                    onClick={handleGenerateAiInsights}
                    disabled={loadingInsights}
                    className="px-3 py-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold flex items-center gap-1.5 disabled:opacity-50"
                  >
                    <RefreshCw className={`w-3.5 h-3.5 ${loadingInsights ? 'animate-spin' : ''}`} />
                    <span>{loadingInsights ? 'Menganalisis...' : 'Analisis AI'}</span>
                  </button>
                </div>

                {!aiInsights ? (
                  <div className="py-8 text-center text-xs text-slate-500">
                    Klik <strong>Analisis AI</strong> untuk mendapatkan ringkasan temuan &amp; rekomendasi berbasis metrik aktual tanpa fabrikasi angka.
                  </div>
                ) : (
                  <div className="space-y-3 mt-3 text-xs">
                    {insightsBasis && !insightsBasis.has_real_data && (
                      <div className="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[11px]">
                        Belum ada metrik API historis pada periode ini — AI hanya menilai berdasarkan profil workspace saat ini.
                      </div>
                    )}
                    {aiInsights.summary && <p className="text-slate-700 leading-relaxed bg-slate-50 p-3 rounded-xl border border-slate-100">{aiInsights.summary}</p>}
                    {Array.isArray(aiInsights.key_findings) && aiInsights.key_findings.length > 0 && (
                      <div>
                        <span className="font-bold text-slate-700 block mb-1">Temuan Utama:</span>
                        <ul className="list-disc pl-4 space-y-1 text-slate-600">
                          {aiInsights.key_findings.map((f, i) => <li key={i}>{f}</li>)}
                        </ul>
                      </div>
                    )}
                    {Array.isArray(aiInsights.recommendations) && aiInsights.recommendations.length > 0 && (
                      <div>
                        <span className="font-bold text-brand-700 block mb-1">Rekomendasi Strategis:</span>
                        <ul className="list-disc pl-4 space-y-1 text-slate-600">
                          {aiInsights.recommendations.map((r, i) => <li key={i}>{r}</li>)}
                        </ul>
                      </div>
                    )}
                    {aiInsights.data_limitations && (
                      <p className="text-[11px] text-slate-400 italic">Keterbatasan data: {aiInsights.data_limitations}</p>
                    )}
                  </div>
                )}
              </div>
            </div>
          </div>
        </>
      )}

      {/* Export Report Modal */}
      {isExportModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 backdrop-blur-sm p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 animate-fade-in">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <FileDown className="w-5 h-5 text-brand-600" />
                <h3 className="text-lg font-bold text-navy-900">
                  Ekspor Laporan Performa
                </h3>
              </div>
              <button
                onClick={() => setIsExportModalOpen(false)}
                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center font-bold"
              >
                ×
              </button>
            </div>

            <div className="space-y-4 my-5">
              {/* Format selection */}
              <div>
                <label className="text-xs font-bold text-slate-700 block mb-2">
                  Format Berkas Laporan
                </label>
                <div className="grid grid-cols-2 gap-3">
                  <button
                    type="button"
                    onClick={() => setExportFormat('pdf')}
                    className={`flex items-center gap-3 p-3.5 rounded-xl border text-left transition-all ${
                      exportFormat === 'pdf'
                        ? 'border-brand-500 bg-brand-50/50 ring-2 ring-brand-500/20'
                        : 'border-slate-200 hover:border-slate-300'
                    }`}
                  >
                    <FileText className={`w-5 h-5 ${exportFormat === 'pdf' ? 'text-brand-600' : 'text-slate-400'}`} />
                    <div>
                      <div className="text-xs font-bold text-navy-900">Dokumen PDF (.pdf)</div>
                      <div className="text-[11px] text-slate-500">Laporan resmi PDF siap bagikan</div>
                    </div>
                  </button>

                  <button
                    type="button"
                    onClick={() => setExportFormat('xlsx')}
                    className={`flex items-center gap-3 p-3.5 rounded-xl border text-left transition-all ${
                      exportFormat === 'xlsx'
                        ? 'border-brand-500 bg-brand-50/50 ring-2 ring-brand-500/20'
                        : 'border-slate-200 hover:border-slate-300'
                    }`}
                  >
                    <Table className={`w-5 h-5 ${exportFormat === 'xlsx' ? 'text-brand-600' : 'text-slate-400'}`} />
                    <div>
                      <div className="text-xs font-bold text-navy-900">Excel Workbook (.xlsx)</div>
                      <div className="text-[11px] text-slate-500">Format standar Microsoft Excel</div>
                    </div>
                  </button>
                </div>
              </div>

              {/* Selected scope summary */}
              <div className="p-3.5 bg-slate-50 rounded-xl border border-slate-200/80 text-xs text-slate-600 space-y-1">
                <div className="flex justify-between">
                  <span className="text-slate-400">Periode:</span>
                  <span className="font-semibold text-navy-900">
                    {period === '7d'
                      ? '7 Hari Terakhir'
                      : period === '30d'
                      ? '30 Hari Terakhir'
                      : period === '90d'
                      ? '90 Hari Terakhir'
                      : `${customStartDate} s/d ${customEndDate}`}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-400">Cakupan Brand:</span>
                  <span className="font-semibold text-navy-900">
                    {selectedBrand ? brands.find(b => b.id === selectedBrand)?.name : 'Seluruh Brand'}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-400">Sumber Data:</span>
                  <span className="font-semibold text-emerald-600">Verifikasi Resmi Platform API</span>
                </div>
              </div>
            </div>

            <div className="flex items-center gap-3 pt-3 border-t border-slate-100">
              <button
                type="button"
                onClick={() => setIsExportModalOpen(false)}
                className="flex-1 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={handleDownloadExport}
                disabled={exporting}
                className="flex-1 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-md shadow-brand-500/20 flex items-center justify-center gap-1.5 disabled:opacity-60"
              >
                {exporting ? (
                  <>
                    <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                    <span>Menyiapkan File...</span>
                  </>
                ) : (
                  <>
                    <FileDown className="w-3.5 h-3.5" />
                    <span>Unduh Sekarang</span>
                  </>
                )}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
