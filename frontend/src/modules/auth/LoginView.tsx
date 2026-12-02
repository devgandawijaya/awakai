import React, { useState } from 'react';
import { Mail, Lock, Loader2, AlertCircle } from 'lucide-react';
import api from '../../services/api';
import { useAuthStore } from '../../stores/authStore';
import { useWorkspaceStore } from '../../stores/workspaceStore';
import { ForgotPasswordModal } from './ForgotPasswordModal';

interface LoginViewProps {
  onSuccess: () => void;
  onNavigateRegister: () => void;
}

export const LoginView: React.FC<LoginViewProps> = ({
  onSuccess,
  onNavigateRegister,
}) => {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [isForgotModalOpen, setIsForgotModalOpen] = useState(false);

  const { setAuth } = useAuthStore();
  const { setActiveCompany } = useWorkspaceStore();

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsLoading(true);
    setErrorMessage(null);

    try {
      const response = await api.post('/auth/login', {
        email,
        password,
        device_name: 'Web Browser Client',
      });

      if (response.data.success) {
        const { user, token, companies } = response.data.data;
        setAuth(user, token, companies);

        // Auto-select first company
        if (companies && companies.length > 0) {
          setActiveCompany(companies[0]);
        }

        onSuccess();
      }
    } catch (err: any) {
      if (err.response?.data?.message) {
        setErrorMessage(err.response.data.message);
      } else {
        setErrorMessage('Terjadi kesalahan koneksi ke server. Pastikan API backend berjalan.');
      }
    } finally {
      setIsLoading(false);
    }
  };

  // Quick Demo Fill
  const handleQuickDemo = (demoEmail: string) => {
    setEmail(demoEmail);
    setPassword('Password123!');
  };

  return (
    <>
    <form onSubmit={handleSubmit} className="space-y-6">
      {errorMessage && (
        <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-start space-x-2.5">
          <AlertCircle className="w-4 h-4 flex-shrink-0 mt-0.5" />
          <span>{errorMessage}</span>
        </div>
      )}

      <div>
        <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
          Alamat Email
        </label>
        <div className="relative">
          <div className="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
            <Mail className="w-4 h-4" />
          </div>
          <input
            type="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="nama@perusahaan.com"
            className="block w-full pl-10 pr-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition-all"
          />
        </div>
      </div>

      <div>
        <div className="flex items-center justify-between mb-2">
          <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider">
            Kata Sandi
          </label>
          <button
            type="button"
            onClick={() => setIsForgotModalOpen(true)}
            className="text-xs font-semibold text-brand-600 hover:text-brand-500"
          >
            Lupa kata sandi?
          </button>
        </div>
        <div className="relative">
          <div className="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
            <Lock className="w-4 h-4" />
          </div>
          <input
            type="password"
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="••••••••"
            className="block w-full pl-10 pr-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-sm placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition-all"
          />
        </div>
      </div>

      <button
        type="submit"
        disabled={isLoading}
        className="w-full py-3 px-4 rounded-xl gradient-ai-bg text-white font-bold text-sm shadow-md shadow-brand-500/20 hover:opacity-95 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-500 transition-all flex items-center justify-center space-x-2 disabled:opacity-50"
      >
        {isLoading ? (
          <>
            <Loader2 className="w-4 h-4 animate-spin" />
            <span>Memverifikasi...</span>
          </>
        ) : (
          <span>Masuk ke Dashboard</span>
        )}
      </button>

      {/* Quick Admin Credentials for Fast Testing (DEV only — Admin accounts only) */}
      {import.meta.env.DEV && (
        <div className="pt-4 border-t border-slate-100">
          <span className="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-2 text-center">
            Login Cepat Admin (Mode Dev)
          </span>
          <div className="grid grid-cols-2 gap-2 text-xs">
            <button
              type="button"
              onClick={() => handleQuickDemo('admin@awakai.com')}
              className="py-1.5 px-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-[11px] truncate transition-colors text-center"
            >
              Admin Workspace
            </button>
            <button
              type="button"
              onClick={() => handleQuickDemo('superadmin@awakai.com')}
              className="py-1.5 px-2 rounded-lg bg-brand-50 hover:bg-brand-100 text-brand-700 font-medium text-[11px] truncate transition-colors text-center"
            >
              Super Admin
            </button>
          </div>
        </div>
      )}

      <div className="text-center pt-2">
        <p className="text-xs text-slate-500">
          Belum memiliki akun?{' '}
          <button
            type="button"
            onClick={onNavigateRegister}
            className="font-bold text-brand-600 hover:text-brand-500"
          >
            Daftar Uji Coba Gratis
          </button>
        </p>
      </div>
    </form>

    <ForgotPasswordModal
      isOpen={isForgotModalOpen}
      onClose={() => setIsForgotModalOpen(false)}
      initialEmail={email}
    />
    </>
  );
};
