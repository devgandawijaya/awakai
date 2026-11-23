import React, { useState, useEffect } from 'react';
import { useAuthStore } from './stores/authStore';
import { useWorkspaceStore } from './stores/workspaceStore';
import { PublicLayout } from './layouts/PublicLayout';
import { AuthLayout } from './layouts/AuthLayout';
import { DashboardLayout } from './layouts/DashboardLayout';
import { LandingPageView } from './modules/landing/LandingPageView';
import { LoginView } from './modules/auth/LoginView';
import { RegisterView } from './modules/auth/RegisterView';
import { DashboardOverviewView } from './modules/dashboard/DashboardOverviewView';
import { BrandManagementView } from './modules/brand/BrandManagementView';
import { MediaLibraryView } from './modules/media/MediaLibraryView';
import { ContentComposerView } from './modules/content/ContentComposerView';
import { ApprovalCenterView } from './modules/approval/ApprovalCenterView';
import { CalendarView } from './modules/calendar/CalendarView';
import { SocialIntegrationView } from './modules/social/SocialIntegrationView';
import { PublishingMonitorView } from './modules/publishing/PublishingMonitorView';
import { AIContentStudioView } from './modules/ai/AIContentStudioView';
import { AnalyticsDashboardView } from './modules/analytics/AnalyticsDashboardView';
import { BillingView } from './modules/billing/BillingView';
import { SuperAdminDashboardView } from './modules/admin/SuperAdminDashboardView';
import { SupportTicketView } from './modules/support/SupportTicketView';
import { TeamManagementView } from './modules/team/TeamManagementView';
import { WorkspaceSettingsView } from './modules/settings/WorkspaceSettingsView';
import api from './services/api';

export const App: React.FC = () => {
  const { isAuthenticated, logout, setUser } = useAuthStore();
  const { activeCompany, clearWorkspace } = useWorkspaceStore();

  const [currentView, setCurrentView] = useState<'landing' | 'login' | 'register'>('landing');
  const [activeDashboardTab, setActiveDashboardTab] = useState<string>('overview');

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

  // Fetch user profile on startup if authenticated
  useEffect(() => {
    if (isAuthenticated) {
      api.get('/auth/me')
        .then((res) => {
          if (res.data.success) {
            setUser(res.data.data);
          }
        })
        .catch(() => {
          // Token expired
          logout();
          clearWorkspace();
        });
    }
  }, [isAuthenticated]);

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

  // If user is authenticated, render Dashboard Layout
  if (isAuthenticated && activeCompany) {
    return (
      <DashboardLayout
        activeTab={activeDashboardTab}
        onSelectTab={setActiveDashboardTab}
        onLogout={handleLogout}
      >
        {activeDashboardTab === 'overview' && (
          <DashboardOverviewView onNavigateTab={setActiveDashboardTab} />
        )}
        {activeDashboardTab === 'composer' && (
          <ContentComposerView />
        )}
        {activeDashboardTab === 'approvals' && (
          <ApprovalCenterView />
        )}
        {activeDashboardTab === 'ai' && (
          <AIContentStudioView />
        )}
        {activeDashboardTab === 'calendar' && (
          <CalendarView />
        )}
        {activeDashboardTab === 'publishing' && (
          <PublishingMonitorView />
        )}
        {activeDashboardTab === 'media' && (
          <MediaLibraryView />
        )}
        {activeDashboardTab === 'social' && (
          <SocialIntegrationView />
        )}
        {activeDashboardTab === 'analytics' && (
          <AnalyticsDashboardView />
        )}
        {activeDashboardTab === 'team' && (
          <TeamManagementView />
        )}
        {activeDashboardTab === 'billing' && (
          <BillingView />
        )}
        {activeDashboardTab === 'helpdesk' && (
          <SupportTicketView />
        )}
        {activeDashboardTab === 'admin' && (
          <SuperAdminDashboardView />
        )}
        {activeDashboardTab === 'settings' && (
          <BrandManagementView />
        )}
        {activeDashboardTab === 'workspace-settings' && (
          <WorkspaceSettingsView />
        )}
        {!['overview', 'composer', 'approvals', 'ai', 'calendar', 'publishing', 'media', 'social', 'analytics', 'team', 'billing', 'helpdesk', 'admin', 'settings', 'workspace-settings'].includes(activeDashboardTab) && (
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
      </DashboardLayout>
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
