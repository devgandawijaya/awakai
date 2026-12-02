import React, { useState } from 'react';
import {
  Sparkles,
  LayoutDashboard,
  PenSquare,
  Calendar,
  Image as ImageIcon,
  Share2,
  BarChart3,
  Users,
  CreditCard,
  Settings,
  LogOut,
  Building2,
  ChevronDown,
  Coins,
  Menu,
  Activity,
  CheckSquare,
  LifeBuoy,
  ShieldAlert,
  Bot,
  Scissors,
  Zap,
  Compass,
  X
} from 'lucide-react';
import { useAuthStore } from '../stores/authStore';
import { useWorkspaceStore } from '../stores/workspaceStore';
import { NotificationDropdown } from '../modules/notification/NotificationDropdown';
import api from '../services/api';

interface DashboardLayoutProps {
  children: React.ReactNode;
  activeTab: string;
  onSelectTab: (tab: string, postId?: string) => void;
  onLogout: () => void;
}

export const DashboardLayout: React.FC<DashboardLayoutProps> = ({
  children,
  activeTab,
  onSelectTab,
  onLogout,
}) => {
  const { user, companies } = useAuthStore();
  const { activeCompany, setActiveCompany, quota } = useWorkspaceStore();
  const [isSidebarOpen, setIsSidebarOpen] = useState(false);
  const [isCompanyDropdownOpen, setIsCompanyDropdownOpen] = useState(false);

  const isSuperAdmin = Boolean(user?.is_super_admin);
  const perms = activeCompany?.permissions;
  const hasPerm = (perm?: string) => {
    if (!perm || isSuperAdmin) return true;
    if (!perms || perms.length === 0) return false;
    return perms.includes('*') || perms.includes(perm);
  };

  const allNavigationItems = [
    { key: 'overview', label: 'Ringkasan', icon: LayoutDashboard },
    { key: 'composer', label: 'Tulis Konten', icon: PenSquare, perm: 'content.create' },
    { key: 'approvals', label: 'Persetujuan Konten', icon: CheckSquare, perm: 'approval.view' },
    { key: 'ai', label: 'AI Content Studio', icon: Sparkles, perm: 'ai.generate_text' },
    { key: 'agents', label: 'AI Providers & Agents', icon: Bot, perm: 'ai.generate_text' },
    { key: 'clipper', label: 'AI Video Clipper', icon: Scissors, perm: 'media.view' },
    { key: 'automation', label: 'Otomatisasi AI', icon: Zap, perm: 'content.create' },
    { key: 'strategy', label: 'Strategi Konten AI', icon: Compass, perm: 'analytics.view' },
    { key: 'calendar', label: 'Kalender Konten', icon: Calendar, perm: 'publishing.view_calendar' },
    { key: 'publishing', label: 'Monitor Antrean', icon: Activity, perm: 'publishing.view_logs' },
    { key: 'media', label: 'Pustaka Media', icon: ImageIcon, perm: 'media.view' },
    { key: 'social', label: 'Akun Terhubung', icon: Share2, perm: 'social.view' },
    { key: 'analytics', label: 'Analitik & Laporan', icon: BarChart3, perm: 'analytics.view' },
    { key: 'team', label: 'Anggota Tim & RBAC', icon: Users, perm: 'team.view' },
    { key: 'billing', label: 'Langganan & Kuota', icon: CreditCard, perm: 'company.manage_billing' },
    { key: 'helpdesk', label: 'Pusat Bantuan', icon: LifeBuoy, perm: 'support.view_ticket' },
    { key: 'settings', label: 'Pengaturan Brand', icon: Settings, perm: 'brand.view' },
    { key: 'workspace-settings', label: 'Pengaturan Akun', icon: Building2 },
    ...(isSuperAdmin ? [{ key: 'admin', label: 'Super Admin', icon: ShieldAlert }] : []),
  ];

  const navigationItems = allNavigationItems.filter((item) => hasPerm(item.perm));

  const handleSwitchCompany = async (companyId: string) => {
    try {
      const res = await api.post('/auth/switch-workspace', { company_id: companyId });
      if (res.data.success) {
        const switched = res.data.data.active_company;
        setActiveCompany(switched);
        setIsCompanyDropdownOpen(false);
        window.location.reload();
      }
    } catch (err) {
      console.error('Gagal berpindah workspace:', err);
    }
  };

  return (
    <div className="min-h-screen bg-slate-50/70 flex flex-col lg:flex-row">
      {/* Mobile Top Header */}
      <div className="lg:hidden flex items-center justify-between bg-white border-b border-slate-200 px-4 py-3">
        <div className="flex items-center space-x-2">
          <div className="w-8 h-8 rounded-lg gradient-ai-bg flex items-center justify-center text-white">
            <Sparkles className="w-4 h-4" />
          </div>
          <span className="font-extrabold text-slate-900">
            Awak<span className="text-brand-600">Ai</span>
          </span>
        </div>
        <button
          type="button"
          aria-label="Buka menu navigasi"
          onClick={() => setIsSidebarOpen(!isSidebarOpen)}
          className="p-2 text-slate-600 rounded-lg hover:bg-slate-100"
        >
          {isSidebarOpen ? <X className="w-6 h-6" /> : <Menu className="w-6 h-6" />}
        </button>
      </div>

      {/* Sidebar Navigation (Crisp White & Enterprise Green) */}
      <aside className={`
        fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 text-slate-700 flex flex-col transition-transform duration-300 ease-in-out
        lg:static lg:translate-x-0
        ${isSidebarOpen ? 'translate-x-0' : '-translate-x-full'}
      `}>
        {/* Brand Header */}
        <div className="h-16 flex items-center px-6 border-b border-slate-200">
          <div className="w-9 h-9 rounded-xl gradient-ai-bg flex items-center justify-center text-white shadow-md shadow-brand-600/20">
            <Sparkles className="w-5 h-5" />
          </div>
          <div className="ml-3">
            <span className="text-lg font-black tracking-tight text-slate-900">
              Awak<span className="text-brand-600">Ai</span>
            </span>
            <span className="block text-[10px] font-semibold text-brand-700 uppercase tracking-widest">
              Social Engine
            </span>
          </div>
        </div>

        {/* Workspace Selector Dropdown */}
        <div className="px-4 py-4 border-b border-slate-200 relative">
          <div className="text-[11px] font-semibold text-slate-500 uppercase tracking-wider mb-1.5 px-1">
            Workspace Aktif
          </div>
          <button
            type="button"
            onClick={() => setIsCompanyDropdownOpen(!isCompanyDropdownOpen)}
            className="w-full flex items-center justify-between bg-slate-50 hover:bg-brand-50/60 px-3 py-2 rounded-xl text-left border border-slate-200 transition-colors"
          >
            <div className="flex items-center space-x-2.5 truncate">
              <div className="w-7 h-7 rounded-lg bg-brand-100 text-brand-700 flex items-center justify-center flex-shrink-0">
                <Building2 className="w-4 h-4" />
              </div>
              <div className="truncate">
                <div className="text-xs font-bold text-slate-900 truncate">
                  {activeCompany?.name || 'Pilih Perusahaan'}
                </div>
                <div className="text-[10px] text-brand-700 font-semibold capitalize">
                  {activeCompany?.role || 'Member'}
                </div>
              </div>
            </div>
            <ChevronDown className="w-4 h-4 text-slate-400 ml-1 flex-shrink-0" />
          </button>

          {/* Dropdown Options */}
          {isCompanyDropdownOpen && (
            <div className="absolute left-4 right-4 mt-2 bg-white border border-slate-200 rounded-xl shadow-xl z-50 py-1 overflow-hidden">
              <div className="px-3 py-1.5 text-[10px] font-bold text-slate-400 uppercase border-b border-slate-100">
                Daftar Perusahaan Anda
              </div>
              {companies.map((c) => (
                <button
                  key={c.id}
                  type="button"
                  onClick={() => handleSwitchCompany(c.id)}
                  className={`w-full text-left px-3 py-2 text-xs flex items-center justify-between hover:bg-brand-50 transition-colors ${
                    activeCompany?.id === c.id ? 'text-brand-700 font-bold bg-brand-50/70' : 'text-slate-700'
                  }`}
                >
                  <span className="truncate">{c.name}</span>
                  <span className="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 ml-2">
                    {c.role}
                  </span>
                </button>
              ))}
            </div>
          )}
        </div>

        {/* Navigation Items */}
        <nav className="flex-1 px-3 py-4 space-y-1 overflow-y-auto" aria-label="Navigasi Dashboard">
          {navigationItems.map((item) => {
            const Icon = item.icon;
            const isActive = activeTab === item.key;
            return (
              <button
                key={item.key}
                type="button"
                onClick={() => {
                  onSelectTab(item.key);
                  setIsSidebarOpen(false);
                }}
                className={`w-full flex items-center space-x-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all ${
                  isActive
                    ? 'bg-brand-600 text-white shadow-sm shadow-brand-600/25'
                    : 'text-slate-600 hover:text-brand-700 hover:bg-brand-50/70'
                }`}
              >
                <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-slate-400'}`} />
                <span className="truncate">{item.label}</span>
              </button>
            );
          })}
        </nav>

        {/* AI Credit / Active Company Provider Widget */}
        <div className="p-4 mx-3 mb-3 bg-brand-50/90 rounded-xl border border-brand-200">
          {(() => {
            const hasConnectedAi = Boolean(quota?.has_connected_ai);
            const balance = quota?.ai_credit_balance ?? 0;
            const allowance = quota?.monthly_ai_credits || Math.max(balance, 1);
            const pct = allowance > 0 ? Math.max(0, Math.min(100, Math.round((balance / allowance) * 100))) : 0;

            if (quota && !hasConnectedAi && balance === 0) {
              return (
                <>
                  <div className="flex items-center justify-between text-xs text-slate-700 font-semibold mb-1.5">
                    <span className="flex items-center space-x-1">
                      <Coins className="w-3.5 h-3.5 text-slate-500" />
                      <span>Kredit AI</span>
                    </span>
                    <span className="text-slate-900 font-bold">0</span>
                  </div>
                  <p className="text-[10px] text-slate-500 leading-relaxed mb-2">
                    Belum terkoneksi dengan AI perusahaan.
                  </p>
                  <button
                    type="button"
                    onClick={() => {
                      onSelectTab('agents');
                      setIsSidebarOpen(false);
                    }}
                    className="w-full py-1.5 px-2.5 rounded-lg bg-brand-600 text-white text-[10px] font-bold hover:bg-brand-700 transition-colors"
                  >
                    Hubungkan AI Perusahaan →
                  </button>
                </>
              );
            }

            if (hasConnectedAi && quota?.active_ai_provider) {
              return (
                <>
                  <div className="flex items-center justify-between text-xs text-brand-800 font-semibold mb-1">
                    <span className="flex items-center space-x-1">
                      <Bot className="w-3.5 h-3.5 text-brand-600" />
                      <span>Kredit AI</span>
                    </span>
                    <span className="text-slate-900 font-bold">
                      {balance.toLocaleString('id-ID')}
                    </span>
                  </div>
                  <div className="w-full bg-white rounded-full h-1.5 overflow-hidden border border-brand-100 my-1.5">
                    <div
                      className="bg-gradient-to-r from-brand-600 to-emerald-400 h-1.5 rounded-full transition-all"
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                  <div className="text-[10px] font-bold text-slate-800 truncate">
                    {quota.active_ai_provider.label || quota.active_ai_provider.provider_name}
                  </div>
                  <span className="block text-[10px] text-brand-700 mt-0.5 font-medium truncate">
                    {quota.active_ai_provider.default_model_code || 'Model aktif'} • Aktif
                  </span>
                </>
              );
            }

            return (
              <>
                <div className="flex items-center justify-between text-xs text-brand-800 font-semibold mb-1.5">
                  <span className="flex items-center space-x-1">
                    <Coins className="w-3.5 h-3.5 text-brand-600" />
                    <span>Kredit AI</span>
                  </span>
                  <span className="text-slate-900 font-bold">
                    {quota ? balance.toLocaleString('id-ID') : '...'}
                  </span>
                </div>
                <div className="w-full bg-white rounded-full h-1.5 overflow-hidden border border-brand-100">
                  <div
                    className="bg-gradient-to-r from-brand-600 to-emerald-400 h-1.5 rounded-full transition-all"
                    style={{ width: `${pct}%` }}
                  />
                </div>
                <span className="block text-[10px] text-brand-700 mt-1.5 text-right font-medium">
                  {quota ? `${pct}% tersisa (${quota.plan_name || 'Paket Aktif'})` : 'Memuat kuota...'}
                </span>
              </>
            );
          })()}
        </div>

        {/* User Footer & Logout */}
        <div className="p-4 border-t border-slate-200 flex items-center justify-between bg-white">
          <div className="flex items-center space-x-3 truncate">
            <div className="w-8 h-8 rounded-full bg-brand-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0">
              {user?.name?.charAt(0) || 'U'}
            </div>
            <div className="truncate">
              <div className="text-xs font-bold text-slate-900 truncate">{user?.name}</div>
              <div className="text-[10px] text-slate-500 truncate">{user?.email}</div>
            </div>
          </div>
          <button
            type="button"
            onClick={onLogout}
            title="Keluar"
            aria-label="Keluar dari akun"
            className="p-1.5 text-slate-400 hover:text-rose-600 rounded-lg hover:bg-rose-50 transition-colors flex-shrink-0"
          >
            <LogOut className="w-4 h-4" />
          </button>
        </div>
      </aside>

      {/* Main Content Area */}
      <div className="flex-1 flex flex-col min-w-0 overflow-hidden">
        {/* Top Navbar */}
        <header className="h-16 bg-white border-b border-slate-200 px-6 hidden lg:flex items-center justify-between">
          <div className="flex items-center space-x-2">
            <span className="text-sm font-semibold text-slate-500">Perusahaan:</span>
            <span className="text-sm font-bold text-brand-800 bg-brand-50 border border-brand-200 px-2.5 py-1 rounded-lg">
              {activeCompany?.name || 'Workspace'}
            </span>
          </div>

          <div className="flex items-center space-x-4">
            <NotificationDropdown onNavigate={onSelectTab} />
            <div className="h-5 w-px bg-slate-200" />
            <div className="flex items-center space-x-2">
              <div className="w-8 h-8 rounded-full bg-brand-100 text-brand-700 font-bold text-xs flex items-center justify-center">
                {user?.name?.charAt(0) || 'U'}
              </div>
              <span className="text-xs font-semibold text-slate-700">{user?.name}</span>
            </div>
          </div>
        </header>

        {/* View Port Content */}
        <main className="flex-1 p-6 overflow-y-auto">
          {children}
        </main>
      </div>
    </div>
  );
};
