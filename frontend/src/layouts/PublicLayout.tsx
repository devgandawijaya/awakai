import React from 'react';
import { Sparkles, ArrowRight, ShieldCheck, Zap } from 'lucide-react';

interface PublicLayoutProps {
  children: React.ReactNode;
  onNavigateLogin: () => void;
  onNavigateRegister: () => void;
}

export const PublicLayout: React.FC<PublicLayoutProps> = ({
  children,
  onNavigateLogin,
  onNavigateRegister,
}) => {
  return (
    <div className="min-h-screen flex flex-col bg-slate-50 text-slate-900">
      {/* Top Navbar */}
      <header className="sticky top-0 z-50 glass-panel border-b border-slate-200">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
          <div className="flex items-center space-x-3 cursor-pointer">
            <div className="w-10 h-10 rounded-xl gradient-ai-bg flex items-center justify-center text-white shadow-md shadow-brand-500/20">
              <Sparkles className="w-5 h-5" />
            </div>
            <div>
              <span className="text-xl font-extrabold tracking-tight text-navy-900">
                Awak<span className="text-brand-600">Ai</span>
              </span>
              <span className="hidden sm:inline-block ml-2 text-xs font-semibold px-2 py-0.5 rounded-full bg-brand-50 text-brand-700 border border-brand-200">
                Multi-Tenant SaaS
              </span>
            </div>
          </div>

          <nav className="hidden md:flex items-center space-x-8 text-sm font-medium text-slate-600">
            <a href="#features" className="hover:text-brand-600 transition-colors">Fitur Unggulan</a>
            <a href="#integrations" className="hover:text-brand-600 transition-colors">Platform</a>
            <a href="#pricing" className="hover:text-brand-600 transition-colors">Harga Paket</a>
            <a href="#faq" className="hover:text-brand-600 transition-colors">FAQ</a>
          </nav>

          <div className="flex items-center space-x-3">
            <button
              onClick={onNavigateLogin}
              className="text-sm font-semibold text-slate-700 hover:text-brand-600 px-4 py-2 transition-colors"
            >
              Masuk
            </button>
            <button
              onClick={onNavigateRegister}
              className="text-sm font-semibold text-white gradient-ai-bg hover:opacity-95 px-4 py-2 rounded-lg shadow-sm shadow-brand-600/20 transition-all flex items-center space-x-1.5"
            >
              <span>Coba Gratis</span>
              <ArrowRight className="w-4 h-4" />
            </button>
          </div>
        </div>
      </header>

      {/* Main Content Area */}
      <main className="flex-1">
        {children}
      </main>

      {/* Footer */}
      <footer className="bg-navy-900 text-slate-400 py-12 border-t border-slate-800">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="grid grid-cols-1 md:grid-cols-4 gap-8 mb-8">
            <div className="space-y-3">
              <div className="flex items-center space-x-2 text-white font-bold text-lg">
                <Sparkles className="w-5 h-5 text-brand-400" />
                <span>AwakAi</span>
              </div>
              <p className="text-sm text-slate-400">
                Platform SaaS Multi-Tenant manajemen dan publikasi media sosial bertenaga AI untuk brand, agensi, dan kreator konten.
              </p>
            </div>
            <div>
              <h4 className="text-sm font-semibold text-white uppercase tracking-wider mb-3">Produk</h4>
              <ul className="space-y-2 text-sm">
                <li><a href="#features" className="hover:text-white">AI Content Studio</a></li>
                <li><a href="#features" className="hover:text-white">Transcoding & Media Library</a></li>
                <li><a href="#features" className="hover:text-white">Workflow Approval</a></li>
                <li><a href="#features" className="hover:text-white">Multi-Platform Publishing</a></li>
              </ul>
            </div>
            <div>
              <h4 className="text-sm font-semibold text-white uppercase tracking-wider mb-3">Integrasi</h4>
              <ul className="space-y-2 text-sm">
                <li>Meta Graph API (Instagram & FB)</li>
                <li>YouTube Data API v3</li>
                <li>TikTok Content Posting API</li>
                <li>LinkedIn Posts & Company API</li>
                <li>Telegram Bot API</li>
              </ul>
            </div>
            <div>
              <h4 className="text-sm font-semibold text-white uppercase tracking-wider mb-3">Keamanan & Kepatuhan</h4>
              <div className="flex items-center space-x-2 text-sm text-slate-300 mb-2">
                <ShieldCheck className="w-4 h-4 text-emerald-400" />
                <span>Zero Data Leakage Multi-Tenancy</span>
              </div>
              <div className="flex items-center space-x-2 text-sm text-slate-300">
                <Zap className="w-4 h-4 text-amber-400" />
                <span>Enkripsi Token AES-256-CBC</span>
              </div>
            </div>
          </div>
          <div className="pt-8 border-t border-slate-800 text-xs text-slate-500 text-center">
            &copy; {new Date().getFullYear()} AwakAi Platform. Seluruh Hak Cipta Dilindungi Undang-Undang.
          </div>
        </div>
      </footer>
    </div>
  );
};
