import React, { useState, useEffect } from 'react';
import {
  CreditCard,
  Check,
  Zap,
  ShieldCheck,
  Download,
  RefreshCw,
  FileText,
  CheckCircle2,
  ArrowRight
} from 'lucide-react';
import api from '../../services/api';
import { ConfirmDialog, notify } from '../../components/ui';

interface PlanFeature {
  id: string;
  code: string;
  name: string;
  description: string;
  price_monthly: number;
  price_yearly: number;
  max_brands: number;
  max_social_accounts: number;
  max_team_members: number;
  storage_limit_bytes: number;
  monthly_post_limit: number;
  monthly_ai_credits: number;
  features: string[];
  is_free: boolean;
}

interface QuotaDetail {
  used: number;
  limit: number;
  percentage: number;
}

interface SubscriptionData {
  plan: {
    id: string;
    code: string;
    name: string;
    price_monthly: number;
    price_yearly: number;
    features: string[];
    is_free: boolean;
  };
  subscription: {
    id: string;
    status: string;
    billing_cycle: 'monthly' | 'yearly';
    starts_at: string;
    ends_at: string;
    days_remaining: number;
    is_active: boolean;
  } | null;
  quotas: {
    brands: QuotaDetail;
    social_accounts: QuotaDetail;
    team_members: QuotaDetail;
    monthly_posts: QuotaDetail;
    storage: {
      used_bytes: number;
      limit_bytes: number;
      percentage: number;
    };
    ai_credits: {
      balance: number;
      monthly_allowance: number;
    };
  };
}

interface InvoiceItem {
  id: string;
  invoice_number: string;
  subtotal: number;
  tax_amount: number;
  total_amount: number;
  currency: string;
  status: string;
  billing_name: string;
  due_date: string;
  paid_at: string | null;
  created_at: string;
}

export const BillingView: React.FC = () => {
  const [billingCycle, setBillingCycle] = useState<'monthly' | 'yearly'>('monthly');
  const [plans, setPlans] = useState<PlanFeature[]>([]);
  const [subscriptionData, setSubscriptionData] = useState<SubscriptionData | null>(null);
  const [invoices, setInvoices] = useState<InvoiceItem[]>([]);
  
  const [loading, setLoading] = useState<boolean>(true);
  const [actionLoading, setActionLoading] = useState<boolean>(false);
  const [toastMessage, setToastMessage] = useState<string | null>(null);

  // Modal checkout
  const [selectedPlanForCheckout, setSelectedPlanForCheckout] = useState<PlanFeature | null>(null);
  const [paymentGateway, setPaymentGateway] = useState<'midtrans' | 'xendit' | 'stripe'>('midtrans');
  const [billingName, setBillingName] = useState<string>('');
  const [billingEmail, setBillingEmail] = useState<string>('');
  const [checkoutResult, setCheckoutResult] = useState<{
    invoice_number: string;
    amount: number;
    snap_token?: string;
    redirect_url?: string;
  } | null>(null);

  useEffect(() => {
    fetchBillingOverview();
  }, []);

  const fetchBillingOverview = async () => {
    setLoading(true);
    try {
      const [resPlans, resSubs, resInvoices] = await Promise.all([
        api.get('/billing/plans'),
        api.get('/billing/subscription'),
        api.get('/billing/invoices'),
      ]);

      if (resPlans.data.success) {
        setPlans(resPlans.data.data);
      }
      if (resSubs.data.success) {
        setSubscriptionData(resSubs.data.data);
      }
      if (resInvoices.data.success) {
        setInvoices(resInvoices.data.data?.data || resInvoices.data.data || []);
      }
    } catch (err) {
      console.error('Failed to load billing information', err);
    } finally {
      setLoading(false);
    }
  };

  const handleOpenCheckout = (plan: PlanFeature) => {
    setSelectedPlanForCheckout(plan);
    setCheckoutResult(null);
  };

  const handleProcessCheckout = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedPlanForCheckout) return;

    setActionLoading(true);
    try {
      const res = await api.post('/billing/checkout', {
        plan_code: selectedPlanForCheckout.code,
        billing_cycle: billingCycle,
        payment_gateway: paymentGateway,
        billing_name: billingName,
        billing_email: billingEmail,
      });

      if (res.data.success) {
        setCheckoutResult(res.data.data);
        setToastMessage('Tagihan checkout berhasil dibuat!');
        fetchBillingOverview();
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal memproses checkout.');
    } finally {
      setActionLoading(false);
    }
  };

  const [confirmCancelSubOpen, setConfirmCancelSubOpen] = useState(false);

  // Simulasi pelunasan webhook untuk pengujian sandbox langsung di UI
  const handleSimulatePaymentSettlement = async (invoiceNumber: string) => {
    setActionLoading(true);
    try {
      const res = await api.post('/billing/sandbox-confirm', {
        invoice_number: invoiceNumber,
      });

      if (res.data.success) {
        setToastMessage(`Invoice ${invoiceNumber} berhasil dilunasi! Paket langganan Anda telah aktif.`);
        setSelectedPlanForCheckout(null);
        setCheckoutResult(null);
        fetchBillingOverview();
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menjalankan simulasi pembayaran sandbox.');
      fetchBillingOverview();
    } finally {
      setActionLoading(false);
    }
  };

  const handleDownloadInvoice = async (invoiceId: string, invoiceNumber: string) => {
    try {
      const response = await api.get(`/billing/invoices/${invoiceId}/download`, {
        responseType: 'blob',
      });
      const blob = new Blob([response.data], { type: 'text/html;charset=utf-8;' });
      const url = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `${invoiceNumber}.html`);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);
    } catch {
      notify.error('Gagal mengunduh invoice.');
    }
  };

  const handleCancelSubscription = () => {
    setConfirmCancelSubOpen(true);
  };

  const executeCancelSubscription = async () => {
    setConfirmCancelSubOpen(false);
    setActionLoading(true);
    try {
      const res = await api.post('/billing/cancel');
      if (res.data.success) {
        setToastMessage('Langganan berhasil dibatalkan. Fitur tetap aktif hingga akhir periode.');
        fetchBillingOverview();
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal membatalkan langganan.');
    } finally {
      setActionLoading(false);
    }
  };

  const formatRupiah = (val: number): string => {
    return 'Rp ' + Number(val).toLocaleString('id-ID');
  };

  const formatStorage = (bytes: number): string => {
    if (bytes >= 1073741824) {
      return (bytes / 1073741824).toFixed(1) + ' GB';
    }
    return (bytes / 1048576).toFixed(0) + ' MB';
  };

  return (
    <div className="space-y-8 max-w-7xl mx-auto pb-16">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-2xl font-black text-navy-900 tracking-tight">
              Langganan, Kuota & Penagihan
            </h1>
            <span className="px-2.5 py-0.5 rounded-full text-xs font-bold bg-brand-50 text-brand-700 border border-brand-200">
              SaaS Monetization
            </span>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Kelola paket langganan workspace perusahaan, pantau kuota pemakaian real-time, dan riwayat invoice resmi.
          </p>
        </div>

        <button
          onClick={fetchBillingOverview}
          disabled={loading}
          className="flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold transition-all shadow-sm"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-brand-600' : ''}`} />
          <span>Segarkan Data</span>
        </button>
      </div>

      {/* Toast Feedback */}
      {toastMessage && (
        <div className="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs font-medium flex items-center justify-between animate-fade-in">
          <div className="flex items-center gap-2">
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            <span>{toastMessage}</span>
          </div>
          <button onClick={() => setToastMessage(null)} className="font-bold text-emerald-700 hover:text-emerald-900">
            ×
          </button>
        </div>
      )}

      {/* Section 1: Current Plan & Quota Utilization Banner */}
      {subscriptionData && (
        <div className="bg-gradient-to-br from-brand-950 via-brand-900 to-emerald-900 text-white rounded-3xl p-6 sm:p-8 shadow-xl relative overflow-hidden">
          <div className="absolute right-0 top-0 translate-x-12 -translate-y-12 w-64 h-64 bg-brand-500/10 rounded-full blur-3xl pointer-events-none" />

          <div className="flex flex-col md:flex-row md:items-center justify-between gap-6 pb-6 border-b border-white/10">
            <div>
              <div className="flex items-center gap-2.5">
                <span className="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-brand-500 text-white shadow-sm">
                  {subscriptionData.plan.name}
                </span>
                {subscriptionData.subscription?.status === 'active' && (
                  <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                    Aktif
                  </span>
                )}
                {subscriptionData.subscription?.status === 'cancelled' && (
                  <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-500/20 text-rose-300 border border-rose-500/30">
                    Dibatalkan
                  </span>
                )}
              </div>
              <h2 className="text-xl font-black mt-2 text-white">
                Paket Langganan Saat Ini
              </h2>
              <p className="text-xs text-slate-300 mt-1">
                {subscriptionData.subscription ? (
                  <>
                    Siklus tagihan <strong>{subscriptionData.subscription.billing_cycle === 'yearly' ? 'Tahunan' : 'Bulanan'}</strong>, 
                    berakhir dalam <strong>{subscriptionData.subscription.days_remaining} hari</strong> ({new Date(subscriptionData.subscription.ends_at).toLocaleDateString('id-ID')}).
                  </>
                ) : (
                  'Anda saat ini menggunakan paket gratis Free Tier dengan kuota terbatas.'
                )}
              </p>
            </div>

            <div className="flex items-center gap-3">
              {subscriptionData.subscription && subscriptionData.subscription.status === 'active' && (
                <button
                  onClick={handleCancelSubscription}
                  disabled={actionLoading}
                  className="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-slate-200 text-xs font-bold transition-all border border-white/10"
                >
                  Batalkan Langganan
                </button>
              )}
              <a
                href="#pricing-tiers"
                className="px-5 py-2.5 rounded-xl bg-brand-500 hover:bg-brand-600 text-white text-xs font-bold shadow-lg shadow-brand-500/30 transition-all flex items-center gap-1.5"
              >
                <Zap className="w-3.5 h-3.5" />
                <span>Upgrade Paket</span>
              </a>
            </div>
          </div>

          {/* Quotas Grid */}
          <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 mt-6">
            {/* Brands */}
            <div className="bg-white/5 border border-white/10 rounded-2xl p-4">
              <span className="text-[11px] font-semibold text-slate-400 block">Brand Workspace</span>
              <div className="text-lg font-black mt-1">
                {subscriptionData.quotas.brands.used} <span className="text-xs text-slate-400 font-normal">/ {subscriptionData.quotas.brands.limit}</span>
              </div>
              <div className="w-full bg-white/10 h-1.5 rounded-full mt-2 overflow-hidden">
                <div
                  className={`h-full rounded-full ${subscriptionData.quotas.brands.percentage >= 100 ? 'bg-rose-500' : subscriptionData.quotas.brands.percentage >= 80 ? 'bg-amber-400' : 'bg-brand-400'}`}
                  style={{ width: `${subscriptionData.quotas.brands.percentage}%` }}
                />
              </div>
              <span className="text-[10px] text-slate-400 mt-1 block">{subscriptionData.quotas.brands.percentage}% terpakai</span>
            </div>

            {/* Social Accounts */}
            <div className="bg-white/5 border border-white/10 rounded-2xl p-4">
              <span className="text-[11px] font-semibold text-slate-400 block">Akun Sosial</span>
              <div className="text-lg font-black mt-1">
                {subscriptionData.quotas.social_accounts.used} <span className="text-xs text-slate-400 font-normal">/ {subscriptionData.quotas.social_accounts.limit}</span>
              </div>
              <div className="w-full bg-white/10 h-1.5 rounded-full mt-2 overflow-hidden">
                <div
                  className={`h-full rounded-full ${subscriptionData.quotas.social_accounts.percentage >= 100 ? 'bg-rose-500' : subscriptionData.quotas.social_accounts.percentage >= 80 ? 'bg-amber-400' : 'bg-sky-400'}`}
                  style={{ width: `${subscriptionData.quotas.social_accounts.percentage}%` }}
                />
              </div>
              <span className="text-[10px] text-slate-400 mt-1 block">{subscriptionData.quotas.social_accounts.percentage}% terpakai</span>
            </div>

            {/* Team Members */}
            <div className="bg-white/5 border border-white/10 rounded-2xl p-4">
              <span className="text-[11px] font-semibold text-slate-400 block">Anggota Tim</span>
              <div className="text-lg font-black mt-1">
                {subscriptionData.quotas.team_members.used} <span className="text-xs text-slate-400 font-normal">/ {subscriptionData.quotas.team_members.limit}</span>
              </div>
              <div className="w-full bg-white/10 h-1.5 rounded-full mt-2 overflow-hidden">
                <div
                  className={`h-full rounded-full ${subscriptionData.quotas.team_members.percentage >= 100 ? 'bg-rose-500' : subscriptionData.quotas.team_members.percentage >= 80 ? 'bg-amber-400' : 'bg-brand-400'}`}
                  style={{ width: `${subscriptionData.quotas.team_members.percentage}%` }}
                />
              </div>
              <span className="text-[10px] text-slate-400 mt-1 block">{subscriptionData.quotas.team_members.percentage}% terpakai</span>
            </div>

            {/* Monthly Posts */}
            <div className="bg-white/5 border border-white/10 rounded-2xl p-4">
              <span className="text-[11px] font-semibold text-slate-400 block">Post Bulanan</span>
              <div className="text-lg font-black mt-1">
                {subscriptionData.quotas.monthly_posts.used} <span className="text-xs text-slate-400 font-normal">/ {subscriptionData.quotas.monthly_posts.limit}</span>
              </div>
              <div className="w-full bg-white/10 h-1.5 rounded-full mt-2 overflow-hidden">
                <div
                  className={`h-full rounded-full ${subscriptionData.quotas.monthly_posts.percentage >= 100 ? 'bg-rose-500' : subscriptionData.quotas.monthly_posts.percentage >= 80 ? 'bg-amber-400' : 'bg-emerald-400'}`}
                  style={{ width: `${subscriptionData.quotas.monthly_posts.percentage}%` }}
                />
              </div>
              <span className="text-[10px] text-slate-400 mt-1 block">{subscriptionData.quotas.monthly_posts.percentage}% terpakai</span>
            </div>

            {/* Storage */}
            <div className="bg-white/5 border border-white/10 rounded-2xl p-4">
              <span className="text-[11px] font-semibold text-slate-400 block">Media Storage</span>
              <div className="text-base font-black mt-1">
                {formatStorage(subscriptionData.quotas.storage.used_bytes)} <span className="text-[11px] text-slate-400 font-normal">/ {formatStorage(subscriptionData.quotas.storage.limit_bytes)}</span>
              </div>
              <div className="w-full bg-white/10 h-1.5 rounded-full mt-2 overflow-hidden">
                <div
                  className={`h-full rounded-full ${subscriptionData.quotas.storage.percentage >= 100 ? 'bg-rose-500' : subscriptionData.quotas.storage.percentage >= 80 ? 'bg-amber-400' : 'bg-teal-400'}`}
                  style={{ width: `${subscriptionData.quotas.storage.percentage}%` }}
                />
              </div>
              <span className="text-[10px] text-slate-400 mt-1 block">{subscriptionData.quotas.storage.percentage}% kapasitas</span>
            </div>

            {/* AI Credits */}
            <div className="bg-white/5 border border-white/10 rounded-2xl p-4">
              <span className="text-[11px] font-semibold text-slate-400 block">AI Credits Saldo</span>
              <div className="text-lg font-black mt-1 text-brand-300">
                {subscriptionData.quotas.ai_credits.balance.toLocaleString('id-ID')}
              </div>
              <span className="text-[10px] text-slate-400 mt-2 block">
                +{subscriptionData.quotas.ai_credits.monthly_allowance.toLocaleString('id-ID')} / bulan
              </span>
            </div>
          </div>
        </div>
      )}

      {/* Section 2: Pricing Tiers & Billing Cycle Toggle */}
      <div id="pricing-tiers" className="space-y-6">
        <div className="text-center max-w-xl mx-auto space-y-3">
          <h2 className="text-2xl font-black text-navy-900 tracking-tight">
            Pilihan Paket Langganan AwakAi
          </h2>
          <p className="text-xs text-slate-500">
            Dapatkan kapasitas brand yang lebih banyak, kuota akun tak terbatas, dan kredit AI studio prioritas.
          </p>

          {/* Billing Cycle Switch */}
          <div className="inline-flex items-center p-1 bg-slate-100 border border-slate-200 rounded-2xl mt-2 text-xs font-bold">
            <button
              onClick={() => setBillingCycle('monthly')}
              className={`px-4 py-2 rounded-xl transition-all ${
                billingCycle === 'monthly'
                  ? 'bg-white text-navy-900 shadow-sm'
                  : 'text-slate-500 hover:text-slate-900'
              }`}
            >
              Penagihan Bulanan
            </button>
            <button
              onClick={() => setBillingCycle('yearly')}
              className={`px-4 py-2 rounded-xl transition-all flex items-center gap-1.5 ${
                billingCycle === 'yearly'
                  ? 'bg-brand-600 text-white shadow-sm'
                  : 'text-slate-500 hover:text-slate-900'
              }`}
            >
              <span>Penagihan Tahunan</span>
              <span className={`px-1.5 py-0.5 rounded text-[10px] font-black ${
                billingCycle === 'yearly' ? 'bg-white text-brand-700' : 'bg-emerald-100 text-emerald-800'
              }`}>
                HEMAT ~20%
              </span>
            </button>
          </div>
        </div>

        {/* Pricing Cards Grid */}
        <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-4">
          {plans.map((p) => {
            const isCurrent = subscriptionData?.plan.code === p.code;
            const isPopular = p.code === 'pro';
            const price = billingCycle === 'yearly' ? p.price_yearly : p.price_monthly;

            return (
              <div
                key={p.id}
                className={`rounded-3xl p-6 flex flex-col justify-between transition-all relative ${
                  isPopular
                    ? 'bg-white border-2 border-brand-500 shadow-xl shadow-brand-500/10 ring-4 ring-brand-500/10'
                    : 'bg-white border border-slate-200 hover:border-slate-300 shadow-sm'
                }`}
              >
                {isPopular && (
                  <div className="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-1 rounded-full bg-gradient-to-r from-brand-600 to-brand-600 text-white text-[10px] font-black uppercase tracking-wider shadow-md">
                    Paling Populer
                  </div>
                )}

                <div>
                  <h3 className="text-base font-black text-navy-900">{p.name}</h3>
                  <p className="text-[11px] text-slate-500 mt-1 line-clamp-2 h-8">{p.description}</p>

                  <div className="mt-4 pb-4 border-b border-slate-100">
                    <div className="text-2xl font-black text-navy-900">
                      {price === 0 ? 'Gratis' : formatRupiah(price)}
                    </div>
                    <span className="text-[11px] text-slate-400 font-medium">
                      {price === 0 ? 'Selamanya' : billingCycle === 'yearly' ? '/ tahun' : '/ bulan'}
                    </span>
                  </div>

                  {/* Feature list */}
                  <div className="space-y-2.5 my-4">
                    {(p.features || []).map((feat, i) => (
                      <div key={i} className="flex items-start gap-2 text-xs text-slate-600">
                        <Check className="w-3.5 h-3.5 text-emerald-600 shrink-0 mt-0.5" />
                        <span className="line-clamp-2">{feat}</span>
                      </div>
                    ))}
                  </div>
                </div>

                <div className="pt-4 border-t border-slate-100">
                  {isCurrent ? (
                    <div className="w-full py-2.5 rounded-xl bg-slate-100 text-slate-500 text-xs font-bold text-center">
                      Paket Saat Ini
                    </div>
                  ) : (
                    <button
                      onClick={() => handleOpenCheckout(p)}
                      className={`w-full py-2.5 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center justify-center gap-1.5 ${
                        isPopular
                          ? 'bg-brand-600 hover:bg-brand-700 text-white shadow-brand-500/30'
                          : 'bg-navy-900 hover:bg-navy-950 text-white'
                      }`}
                    >
                      <span>Pilih {p.name}</span>
                      <ArrowRight className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Section 3: Invoices History Table */}
      <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div className="flex items-center justify-between pb-4 border-b border-slate-100">
          <div className="flex items-center gap-2">
            <FileText className="w-5 h-5 text-brand-600" />
            <h3 className="text-base font-bold text-navy-900">
              Riwayat Tagihan & Invoice
            </h3>
          </div>
          <span className="text-xs text-slate-500 font-medium">
            Kepatuhan PPN 11%
          </span>
        </div>

        {invoices.length === 0 ? (
          <div className="py-12 text-center text-slate-400 text-xs">
            Belum ada riwayat tagihan atau invoice yang diterbitkan.
          </div>
        ) : (
          <div className="overflow-x-auto mt-4">
            <table className="w-full text-xs text-left">
              <thead>
                <tr className="border-b border-slate-200 text-slate-400 font-semibold">
                  <th className="pb-3">No. Invoice</th>
                  <th className="pb-3">Tanggal Terbit</th>
                  <th className="pb-3">Subtotal</th>
                  <th className="pb-3">PPN (11%)</th>
                  <th className="pb-3 font-bold text-navy-900">Total Tagihan</th>
                  <th className="pb-3 text-center">Status</th>
                  <th className="pb-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {invoices.map((inv) => (
                  <tr key={inv.id} className="hover:bg-slate-50/50">
                    <td className="py-3.5 font-bold text-navy-900">{inv.invoice_number}</td>
                    <td className="py-3.5 text-slate-500">{new Date(inv.created_at).toLocaleDateString('id-ID')}</td>
                    <td className="py-3.5 text-slate-600">{formatRupiah(inv.subtotal)}</td>
                    <td className="py-3.5 text-slate-600">{formatRupiah(inv.tax_amount)}</td>
                    <td className="py-3.5 font-black text-navy-900">{formatRupiah(inv.total_amount)}</td>
                    <td className="py-3.5 text-center">
                      {inv.status === 'paid' ? (
                        <span className="px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                          Lunas
                        </span>
                      ) : inv.status === 'failed' || inv.status === 'expired' ? (
                        <span className="px-2.5 py-1 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                          {inv.status === 'expired' ? 'Kedaluwarsa' : 'Gagal'}
                        </span>
                      ) : inv.status === 'refunded' ? (
                        <span className="px-2.5 py-1 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                          Refund
                        </span>
                      ) : (
                        <span className="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                          Menunggu
                        </span>
                      )}
                    </td>
                    <td className="py-3.5 text-right">
                      <button
                        onClick={() => handleDownloadInvoice(inv.id, inv.invoice_number)}
                        className="px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-[11px] font-semibold transition-all inline-flex items-center gap-1"
                      >
                        <Download className="w-3 h-3" />
                        <span>Unduh Invoice (.html)</span>
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Checkout Modal */}
      {selectedPlanForCheckout && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 backdrop-blur-sm p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-8 shadow-2xl border border-slate-100 animate-fade-in max-h-[90vh] overflow-y-auto">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <CreditCard className="w-5 h-5 text-brand-600" />
                <h3 className="text-lg font-black text-navy-900">
                  Checkout Upgrade Paket
                </h3>
              </div>
              <button
                onClick={() => setSelectedPlanForCheckout(null)}
                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center font-bold"
              >
                ×
              </button>
            </div>

            {/* If checkoutResult exists, show Snap Token / Payment link */}
            {checkoutResult ? (
              <div className="my-6 space-y-4 text-center">
                <div className="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto">
                  <CheckCircle2 className="w-7 h-7" />
                </div>
                <div>
                  <h4 className="text-base font-bold text-navy-900">Tagihan Siap Dibayar</h4>
                  <p className="text-xs text-slate-500 mt-1">
                    Invoice: <strong>{checkoutResult.invoice_number}</strong>
                  </p>
                  <div className="text-2xl font-black text-brand-600 mt-2">
                    {formatRupiah(checkoutResult.amount)}
                  </div>
                </div>

                {checkoutResult.redirect_url && (
                  <a
                    href={checkoutResult.redirect_url}
                    target="_blank"
                    rel="noreferrer"
                    className="w-full py-3 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold text-xs shadow-md transition-all block"
                  >
                    Buka Halaman Pembayaran Snap
                  </a>
                )}

                {/* Sandbox settlement button strictly gated for dev */}
                {import.meta.env.DEV && (
                  <div className="pt-4 border-t border-slate-100">
                    <span className="text-[11px] text-slate-400 block mb-2">Simulasi Pengujian Lokal Sandbox:</span>
                    <button
                      onClick={() => handleSimulatePaymentSettlement(checkoutResult.invoice_number)}
                      disabled={actionLoading}
                      className="w-full py-2.5 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition-all"
                    >
                      Simulasikan Pembayaran Lunas (Webhook Settlement)
                    </button>
                  </div>
                )}
              </div>
            ) : (
              <form onSubmit={handleProcessCheckout} className="space-y-4 my-5">
                {/* Plan Summary */}
                <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200 space-y-2 text-xs">
                  <div className="flex justify-between font-bold text-navy-900">
                    <span>{selectedPlanForCheckout.name}</span>
                    <span>{billingCycle === 'yearly' ? 'Tagihan Tahunan' : 'Tagihan Bulanan'}</span>
                  </div>
                  <div className="flex justify-between text-slate-500">
                    <span>Subtotal</span>
                    <span>
                      {formatRupiah(billingCycle === 'yearly' ? selectedPlanForCheckout.price_yearly : selectedPlanForCheckout.price_monthly)}
                    </span>
                  </div>
                  <div className="flex justify-between text-slate-500">
                    <span>PPN (11%)</span>
                    <span>
                      {formatRupiah(Math.round((billingCycle === 'yearly' ? selectedPlanForCheckout.price_yearly : selectedPlanForCheckout.price_monthly) * 0.11))}
                    </span>
                  </div>
                  <div className="flex justify-between font-black text-sm text-brand-600 pt-2 border-t border-slate-200">
                    <span>Total Pembayaran</span>
                    <span>
                      {formatRupiah(Math.round((billingCycle === 'yearly' ? selectedPlanForCheckout.price_yearly : selectedPlanForCheckout.price_monthly) * 1.11))}
                    </span>
                  </div>
                </div>

                {/* Gateway Selector */}
                <div>
                  <label className="text-xs font-bold text-slate-700 block mb-2">
                    Pilihan Payment Gateway Resmi
                  </label>
                  <div className="grid grid-cols-3 gap-2.5">
                    <button
                      type="button"
                      onClick={() => setPaymentGateway('midtrans')}
                      className={`p-3 rounded-xl border text-center transition-all ${
                        paymentGateway === 'midtrans'
                          ? 'border-brand-500 bg-brand-50/50 ring-2 ring-brand-500/20 font-bold text-brand-700'
                          : 'border-slate-200 hover:border-slate-300 text-slate-600'
                      }`}
                    >
                      <div className="text-xs font-bold">Midtrans</div>
                      <div className="text-[10px] text-slate-400">QRIS / GoPay / VA</div>
                    </button>

                    <button
                      type="button"
                      onClick={() => setPaymentGateway('xendit')}
                      className={`p-3 rounded-xl border text-center transition-all ${
                        paymentGateway === 'xendit'
                          ? 'border-brand-500 bg-brand-50/50 ring-2 ring-brand-500/20 font-bold text-brand-700'
                          : 'border-slate-200 hover:border-slate-300 text-slate-600'
                      }`}
                    >
                      <div className="text-xs font-bold">Xendit</div>
                      <div className="text-[10px] text-slate-400">Direct Invoice</div>
                    </button>

                    <button
                      type="button"
                      onClick={() => setPaymentGateway('stripe')}
                      className={`p-3 rounded-xl border text-center transition-all ${
                        paymentGateway === 'stripe'
                          ? 'border-brand-500 bg-brand-50/50 ring-2 ring-brand-500/20 font-bold text-brand-700'
                          : 'border-slate-200 hover:border-slate-300 text-slate-600'
                      }`}
                    >
                      <div className="text-xs font-bold">Stripe</div>
                      <div className="text-[10px] text-slate-400">Kartu Kredit Global</div>
                    </button>
                  </div>
                </div>

                {/* Billing Details Input */}
                <div>
                  <label className="text-xs font-bold text-slate-700 block mb-1">
                    Nama Penagihan / Perusahaan
                  </label>
                  <input
                    type="text"
                    required
                    value={billingName}
                    onChange={(e) => setBillingName(e.target.value)}
                    placeholder="Contoh: PT Kreatif Nusantara"
                    className="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                  />
                </div>

                <div>
                  <label className="text-xs font-bold text-slate-700 block mb-1">
                    Email Pengiriman Invoice
                  </label>
                  <input
                    type="email"
                    required
                    value={billingEmail}
                    onChange={(e) => setBillingEmail(e.target.value)}
                    placeholder="finance@perusahaan.com"
                    className="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                  />
                </div>

                <div className="flex items-center gap-3 pt-3 border-t border-slate-100">
                  <button
                    type="button"
                    onClick={() => setSelectedPlanForCheckout(null)}
                    className="flex-1 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={actionLoading}
                    className="flex-1 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-md shadow-brand-500/20 flex items-center justify-center gap-1.5 disabled:opacity-60"
                  >
                    {actionLoading ? (
                      <>
                        <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                        <span>Membuat Invoice...</span>
                      </>
                    ) : (
                      <>
                        <ShieldCheck className="w-3.5 h-3.5" />
                        <span>Bayar Sekarang</span>
                      </>
                    )}
                  </button>
                </div>
              </form>
            )}
          </div>
        </div>
      )}

      <ConfirmDialog
        open={confirmCancelSubOpen}
        onClose={() => setConfirmCancelSubOpen(false)}
        onConfirm={executeCancelSubscription}
        title="Batalkan Langganan?"
        message="Apakah Anda yakin ingin membatalkan langganan berbayar ini? Fitur tetap aktif hingga akhir periode penagihan."
        confirmLabel="Ya, Batalkan"
        danger
      />
    </div>
  );
};
