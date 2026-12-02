import React, { useState, useEffect, Suspense, lazy } from 'react';
import { useAuthStore } from './stores/authStore';
import { useWorkspaceStore } from './stores/workspaceStore';
import { PublicLayout } from './layouts/PublicLayout';
import { AuthLayout } from './layouts/AuthLayout';
import { DashboardLayout } from './layouts/DashboardLayout';
import { ToastViewport } from './components/ui';
import { LandingPageView } from './modules/landing/LandingPageView';
import { LoginView } from './modules/auth/LoginView';
import { RegisterView } from './modules/auth/RegisterView';
import { ComposerSeedDraft } from './types';
import api from './services/api';

const DashboardOverviewView = lazy(() =>
  import('./modules/dashboard/DashboardOverviewView').then((m) => ({ default: m.DashboardOverviewView }))
);
const BrandManagementView = lazy(() =>
  import('./modules/brand/BrandManagementView').then((m) => ({ default: m.BrandManagementView }))
);
const MediaLibraryView = lazy(() =>
  import('./modules/media/MediaLibraryView').then((m) => ({ default: m.MediaLibraryView }))
);
const ContentComposerView = lazy(() =>
  import('./modules/content/ContentComposerView').then((m) => ({ default: m.ContentComposerView }))
);
const ApprovalCenterView = lazy(() =>
  import('./modules/approval/ApprovalCenterView').then((m) => ({ default: m.ApprovalCenterView }))
);
const CalendarView = lazy(() =>
  import('./modules/calendar/CalendarView').then((m) => ({ default: m.CalendarView }))
);
const SocialIntegrationView = lazy(() =>
  import('./modules/social/SocialIntegrationView').then((m) => ({ default: m.SocialIntegrationView }))
);
const PublishingMonitorView = lazy(() =>
  import('./modules/publishing/PublishingMonitorView').then((m) => ({ default: m.PublishingMonitorView }))
);
const AIContentStudioView = lazy(() =>
  import('./modules/ai/AIContentStudioView').then((m) => ({ default: m.AIContentStudioView }))
);
const AIProvidersAndAgentsView = lazy(() =>
  import('./modules/agents/AIProvidersAndAgentsView').then((m) => ({ default: m.AIProvidersAndAgentsView }))
);
const VideoClipperView = lazy(() =>
  import('./modules/clipper/VideoClipperView').then((m) => ({ default: m.VideoClipperView }))
);
const AutomationView = lazy(() =>
  import('./modules/automation/AutomationView').then((m) => ({ default: m.AutomationView }))
);
const ContentStrategyView = lazy(() =>
  import('./modules/strategy/ContentStrategyView').then((m) => ({ default: m.ContentStrategyView }))
);
const AnalyticsDashboardView = lazy(() =>
  import('./modules/analytics/AnalyticsDashboardView').then((m) => ({ default: m.AnalyticsDashboardView }))
);
const BillingView = lazy(() =>
  import('./modules/billing/BillingView').then((m) => ({ default: m.BillingView }))
);
const SuperAdminDashboardView = lazy(() =>
  import('./modules/admin/SuperAdminDashboardView').then((m) => ({ default: m.SuperAdminDashboardView }))
);
const SupportTicketView = lazy(() =>
  import('./modules/support/SupportTicketView').then((m) => ({ default: m.SupportTicketView }))
);
const TeamManagementView = lazy(() =>
  import('./modules/team/TeamManagementView').then((m) => ({ default: m.TeamManagementView }))
);
const WorkspaceSettingsView = lazy(() =>
  import('./modules/settings/WorkspaceSettingsView').then((m) => ({ default: m.WorkspaceSettingsView }))
);

const VALID_TABS = [
  'overview',
  'composer',
  'approvals',
  'ai',
  'agents',
  'clipper',
  'automation',
  'strategy',
  'calendar',
  'publishing',
  'media',
  'social',
  'analytics',
  'team',
  'billing',
  'helpdesk',
  'admin',
  'settings',
  'workspace-settings',
];

const getInitialTabFromUrl = (): string => {
  const params = new URLSearchParams(window.location.search);
  const tab = params.get('tab');
  return tab && VALID_TABS.includes(tab) ? tab : 'overview';
};

const getInitialPostIdFromUrl = (): string | null => {
  const params = new URLSearchParams(window.location.search);
  return params.get('post_id');
};

export const App: React.FC = () => {
  const { isAuthenticated, user, logout, setUser, setCompanies } = useAuthStore();
  const { activeCompany, setActiveCompany, setQuota, clearWorkspace } = useWorkspaceStore();

  const [currentView, setCurrentView] = useState<'landing' | 'login' | 'register'>('landing');
  const [activeDashboardTab, setActiveDashboardTab] = useState<string>(getInitialTabFromUrl);
  const [composerPostId, setComposerPostId] = useState<string | null>(getInitialPostIdFromUrl);
  const [aiDraftForComposer, setAiDraftForComposer] = useState<ComposerSeedDraft | null>(null);
  const [isHydratingWorkspace, setIsHydratingWorkspace] = useState<boolean>(false);

  // Listen to unauthorized event from API interceptor
  useEffect(() => {
    const handleUnauthorized = () => {
      logout();
      clearWorkspace();
      setCurrentView('login');
    };

    window.addEventListener('auth:unauthorized', handleUnauthorized);
    return () => window.removeEventListener('auth:unauthorized', handleUnauthorized);
  }, []);

  // Refresh quota & AI status immediately when company AI provider is connected/updated
  useEffect(() => {
    const refreshCompanyQuota = () => {
      if (!isAuthenticated) return;
      api.get('/company/profile')
        .then((res) => {
          if (res.data?.success && res.data.data?.quotas) {
            setQuota(res.data.data.quotas);
          }
        })
        .catch(() => {});
    };

    window.addEventListener('ai:provider-updated', refreshCompanyQuota);
    return () => window.removeEventListener('ai:provider-updated', refreshCompanyQuota);
  }, [isAuthenticated]);

  // Fetch user profile & restore active workspace/quota on startup or reload
  useEffect(() => {
    if (!isAuthenticated) return;

    let cancelled = false;
    const hydrateSession = async () => {
      if (!activeCompany) {
        setIsHydratingWorkspace(true);
      }
      try {
        const res = await api.get('/auth/me');
        if (cancelled || !res.data.success) return;

        const userData = res.data.data;
        setUser(userData);

        const companyList = Array.isArray(userData.companies) ? userData.companies : [];
        if (companyList.length > 0) {
          setCompanies(companyList);
        }

        const storedId = localStorage.getItem('active_company_id');
        const targetCompany =
          companyList.find((c: any) => c.id === storedId) ||
          activeCompany ||
          companyList[0] ||
          null;

        if (targetCompany) {
          const [switchRes, profileRes] = await Promise.all([
            api.post('/auth/switch-workspace', { company_id: targetCompany.id }).catch(() => null),
            api.get('/company/profile').catch(() => null),
          ]);

          if (!cancelled && switchRes?.data?.success && switchRes.data.data?.active_company) {
            setActiveCompany(switchRes.data.data.active_company);
          } else if (!cancelled && !activeCompany) {
            setActiveCompany(targetCompany);
          }

          if (!cancelled && profileRes?.data?.success && profileRes.data.data?.quotas) {
            setQuota(profileRes.data.data.quotas);
          }
        } else if (userData.is_super_admin) {
          setActiveDashboardTab('admin');
        }
      } catch {
        if (!cancelled) {
          logout();
          clearWorkspace();
        }
      } finally {
        if (!cancelled) {
          setIsHydratingWorkspace(false);
        }
      }
    };

    hydrateSession();
    return () => {
      cancelled = true;
    };
  }, [isAuthenticated]);

  const handleSelectTab = (tab: string, postId?: string) => {
    if (postId) {
      setComposerPostId(postId);
    }
    setActiveDashboardTab(tab);
  };

  const handleLogout = async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      // Ignore
    } finally {
      logout();
      clearWorkspace();
      setCurrentView('landing');
    }
  };

  if (isAuthenticated && !activeCompany && !user?.is_super_admin && isHydratingWorkspace) {
    return (
      <div className="min-h-screen bg-slate-50 flex items-center justify-center">
        <div className="text-center space-y-2">
          <div className="w-10 h-10 border-4 border-brand-600 border-t-transparent rounded-full animate-spin mx-auto" />
          <p className="text-xs font-semibold text-slate-600">Memulihkan workspace Anda...</p>
        </div>
      </div>
    );
  }

  // If user is authenticated, render Dashboard Layout (allow Super Admin without activeCompany to access admin panel)
  if (isAuthenticated && (activeCompany || user?.is_super_admin)) {
    const resolvedTab = !activeCompany && user?.is_super_admin ? 'admin' : activeDashboardTab;
    return (
      <>
      <DashboardLayout
        activeTab={resolvedTab}
        onSelectTab={handleSelectTab}
        onLogout={handleLogout}
      >
        <Suspense
          fallback={
            <div className="py-20 flex flex-col items-center justify-center text-slate-400">
              <div className="w-8 h-8 border-4 border-brand-500 border-t-transparent rounded-full animate-spin mb-2" />
              <span className="text-xs font-medium">Memuat modul...</span>
            </div>
          }
        >
          {activeDashboardTab === 'overview' && (
            <DashboardOverviewView onNavigateTab={handleSelectTab} />
          )}
          {activeDashboardTab === 'composer' && (
            <ContentComposerView
              initialPostId={composerPostId}
              initialAiDraft={aiDraftForComposer}
              onClearSeed={() => {
                setComposerPostId(null);
                setAiDraftForComposer(null);
              }}
            />
          )}
          {activeDashboardTab === 'approvals' && <ApprovalCenterView />}
          {activeDashboardTab === 'ai' && (
            <AIContentStudioView
              onSendToComposer={(draft) => {
                setAiDraftForComposer(draft);
                setActiveDashboardTab('composer');
              }}
            />
          )}
          {activeDashboardTab === 'agents' && <AIProvidersAndAgentsView />}
          {activeDashboardTab === 'clipper' && <VideoClipperView />}
          {activeDashboardTab === 'automation' && <AutomationView />}
          {activeDashboardTab === 'strategy' && <ContentStrategyView />}
          {activeDashboardTab === 'calendar' && <CalendarView />}
          {activeDashboardTab === 'publishing' && <PublishingMonitorView />}
          {activeDashboardTab === 'media' && <MediaLibraryView />}
          {activeDashboardTab === 'social' && <SocialIntegrationView />}
          {activeDashboardTab === 'analytics' && <AnalyticsDashboardView />}
          {activeDashboardTab === 'team' && <TeamManagementView />}
          {activeDashboardTab === 'billing' && <BillingView />}
          {activeDashboardTab === 'helpdesk' && <SupportTicketView />}
          {activeDashboardTab === 'admin' && <SuperAdminDashboardView />}
          {activeDashboardTab === 'settings' && <BrandManagementView />}
          {activeDashboardTab === 'workspace-settings' && <WorkspaceSettingsView />}
          {!VALID_TABS.includes(activeDashboardTab) && (
            <div className="bg-white rounded-2xl p-8 border border-slate-200 text-center max-w-xl mx-auto my-12">
              <div className="w-12 h-12 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto mb-4">
                <span className="font-bold text-lg">⚡</span>
              </div>
              <h3 className="text-xl font-bold text-navy-900 capitalize">
                Modul {activeDashboardTab}
              </h3>
              <p className="text-sm text-slate-500 mt-2">
                Modul ini siap diimplementasikan pada fase berikutnya sesuai roadmap modular monolith AwakAi.
              </p>
              <button
                onClick={() => setActiveDashboardTab('overview')}
                className="mt-6 px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-colors"
              >
                Kembali ke Ringkasan
              </button>
            </div>
          )}
        </Suspense>
      </DashboardLayout>
      <ToastViewport />
    </>
    );
  }

  // Unauthenticated Views
  if (currentView === 'login') {
    return (
      <AuthLayout
        title="Masuk ke AwakAi"
        subtitle="Kelola seluruh akun media sosial dan AI studio dalam satu tempat."
        onNavigateHome={() => setCurrentView('landing')}
      >
        <LoginView
          onSuccess={() => {}}
          onNavigateRegister={() => setCurrentView('register')}
        />
      </AuthLayout>
    );
  }

  if (currentView === 'register') {
    return (
      <AuthLayout
        title="Buat Akun Perusahaan Baru"
        subtitle="Mulai uji coba gratis 14 hari tanpa perlu kartu kredit."
        onNavigateHome={() => setCurrentView('landing')}
      >
        <RegisterView
          onSuccess={() => {}}
          onNavigateLogin={() => setCurrentView('login')}
        />
      </AuthLayout>
    );
  }

  // Default: Landing Page
  return (
    <PublicLayout
      onNavigateLogin={() => setCurrentView('login')}
      onNavigateRegister={() => setCurrentView('register')}
    >
      <LandingPageView
        onGetStarted={() => setCurrentView('register')}
        onLogin={() => setCurrentView('login')}
      />
    </PublicLayout>
  );
};
export default App;
