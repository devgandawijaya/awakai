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
        // Refresh page or trigger re-fetch
        window.location.reload();
      }
    } catch (err) {
      console.error('Gagal berpindah workspace:', err);
    }
  };

  return (
    <div className="min-h-screen bg-slate-50 flex flex-col lg:flex-row">
      {/* Mobile Top Header */}
      <div className="lg:hidden flex items-center justify-between bg-white border-b border-slate-200 px-4 py-3">
        <div className="flex items-center space-x-2">
          <div className="w-8 h-8 rounded-lg gradient-ai-bg flex items-center justify-center text-white">
            <Sparkles className="w-4 h-4" />
          </div>
          <span className="font-extrabold text-navy-900">AwakAi</span>
        </div>
        <button
          onClick={() => setIsSidebarOpen(!isSidebarOpen)}
          className="p-2 text-slate-600 rounded-lg hover:bg-slate-100"
        >
          {isSidebarOpen ? <X className="w-6 h-6" /> : <Menu className="w-6 h-6" />}
        </button>
      </div>

      {/* Sidebar Navigation */}
      <aside className={`
        fixed inset-y-0 left-0 z-40 w-64 bg-navy-900 text-slate-300 flex flex-col transition-transform duration-300 ease-in-out
        lg:static lg:translate-x-0
        ${isSidebarOpen ? 'translate-x-0' : '-translate-x-full'}
      `}>
        {/* Brand Header */}
        <div className="h-16 flex items-center px-6 border-b border-navy-800">
          <div className="w-9 h-9 rounded-xl gradient-ai-bg flex items-center justify-center text-white shadow-md shadow-brand-500/30">
            <Sparkles className="w-5 h-5" />
          </div>
          <div className="ml-3">
            <span className="text-lg font-black tracking-tight text-white">
              Awak<span className="text-brand-400">Ai</span>
            </span>
            <span className="block text-[10px] font-semibold text-slate-400 uppercase tracking-widest">
              Social Engine
            </span>
          </div>
        </div>

        {/* Workspace Selector Dropdown */}
        <div className="px-4 py-4 border-b border-navy-800 relative">
          <div className="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1.5 px-1">
            Workspace Aktif
          </div>
          <button
            onClick={() => setIsCompanyDropdownOpen(!isCompanyDropdownOpen)}
            className="w-full flex items-center justify-between bg-navy-800 hover:bg-navy-800/80 px-3 py-2 rounded-xl text-left border border-slate-700/60 transition-colors"
          >
            <div className="flex items-center space-x-2.5 truncate">
              <div className="w-7 h-7 rounded-lg bg-brand-600/30 text-brand-400 flex items-center justify-center flex-shrink-0">
                <Building2 className="w-4 h-4" />
              </div>
              <div className="truncate">
                <div className="text-xs font-bold text-white truncate">
                  {activeCompany?.name || 'Pilih Perusahaan'}
                </div>
                <div className="text-[10px] text-brand-400 font-medium capitalize">
                  {activeCompany?.role || 'Member'}
                </div>
              </div>
            </div>
            <ChevronDown className="w-4 h-4 text-slate-400 ml-1 flex-shrink-0" />
          </button>

          {/* Dropdown Options */}
          {isCompanyDropdownOpen && (
            <div className="absolute left-4 right-4 mt-2 bg-navy-800 border border-slate-700 rounded-xl shadow-xl z-50 py-1 overflow-hidden">
              <div className="px-3 py-1.5 text-[10px] font-bold text-slate-400 uppercase border-b border-navy-700">
                Daftar Perusahaan Anda
              </div>
              {companies.map((c) => (
                <button
                  key={c.id}
                  onClick={() => handleSwitchCompany(c.id)}
                  className={`w-full text-left px-3 py-2 text-xs flex items-center justify-between hover:bg-brand-600/20 transition-colors ${
                    activeCompany?.id === c.id ? 'text-brand-400 font-bold bg-brand-600/10' : 'text-slate-300'
                  }`}
                >
                  <span className="truncate">{c.name}</span>
                  <span className="text-[10px] px-1.5 py-0.5 rounded bg-navy-900 text-slate-400 ml-2">
                    {c.role}
                  </span>
                </button>
              ))}
            </div>
          )}
        </div>

        {/* Navigation Items */}
        <nav className="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
          {navigationItems.map((item) => {
            const Icon = item.icon;
            const isActive = activeTab === item.key;
            return (
              <button
                key={item.key}
                onClick={() => {
                  onSelectTab(item.key);
                  setIsSidebarOpen(false);
                }}
                className={`w-full flex items-center space-x-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all ${
                  isActive
                    ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30'
                    : 'text-slate-400 hover:text-white hover:bg-navy-800'
                }`}
              >
                <Icon className={`w-5 h-5 ${isActive ? 'text-white' : 'text-slate-400'}`} />
                <span>{item.label}</span>
              </button>
            );
          })}
        </nav>

        {/* AI Credit Widget */}
        <div className="p-4 mx-3 mb-3 bg-gradient-to-br from-brand-900/50 to-navy-800 rounded-xl border border-brand-500/30">
          {(() => {
            const balance = quota?.ai_credit_balance ?? 0;
            const allowance = quota?.monthly_ai_credits || Math.max(balance, 1);
            const pct = Math.max(0, Math.min(100, Math.round((balance / allowance) * 100)));
            return (
              <>
                <div className="flex items-center justify-between text-xs text-brand-300 font-semibold mb-1">
                  <span className="flex items-center space-x-1">
                    <Coins className="w-3.5 h-3.5 text-amber-400" />
                    <span>Kredit AI</span>
                  </span>
                  <span className="text-white font-bold">
                    {quota ? balance.toLocaleString('id-ID') : '...'}
                  </span>
                </div>
                <div className="w-full bg-navy-950 rounded-full h-1.5 overflow-hidden">
                  <div
                    className="bg-gradient-to-r from-brand-500 to-amber-400 h-1.5 rounded-full transition-all"
                    style={{ width: `${pct}%` }}
                  />
                </div>
                <span className="block text-[10px] text-slate-400 mt-1.5 text-right">
                  {quota ? `${pct}% tersisa (${quota.plan_name || 'Paket Aktif'})` : 'Memuat kuota...'}
                </span>
              </>
            );
          })()}
        </div>

        {/* User Footer & Logout */}
        <div className="p-4 border-t border-navy-800 flex items-center justify-between">
          <div className="flex items-center space-x-3 truncate">
            <div className="w-8 h-8 rounded-full bg-brand-700 text-white font-bold text-xs flex items-center justify-center flex-shrink-0">
              {user?.name?.charAt(0) || 'U'}
            </div>
            <div className="truncate">
              <div className="text-xs font-bold text-white truncate">{user?.name}</div>
              <div className="text-[10px] text-slate-400 truncate">{user?.email}</div>
            </div>
          </div>
          <button
            onClick={onLogout}
            title="Keluar"
            className="p-1.5 text-slate-400 hover:text-rose-400 rounded-lg hover:bg-navy-800 transition-colors flex-shrink-0"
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
            <span className="text-sm font-bold text-navy-900 bg-slate-100 px-2.5 py-1 rounded-lg">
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
