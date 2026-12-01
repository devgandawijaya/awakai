import { create } from 'zustand';
import { User, Company } from '../types';

interface AuthState {
  user: User | null;
  token: string | null;
  companies: Company[];
  isAuthenticated: boolean;
  setAuth: (user: User, token: string, companies: Company[]) => void;
  setUser: (user: User) => void;
  setCompanies: (companies: Company[]) => void;
  logout: () => void;
}

const loadStoredCompanies = (): Company[] => {
  try {
    const raw = localStorage.getItem('auth_companies');
    return raw ? JSON.parse(raw) : [];
  } catch {
    return [];
  }
};

export const useAuthStore = create<AuthState>((set) => ({
  user: null,
  token: localStorage.getItem('auth_token'),
  companies: loadStoredCompanies(),
  isAuthenticated: !!localStorage.getItem('auth_token'),

  setAuth: (user, token, companies) => {
    localStorage.setItem('auth_token', token);
    localStorage.setItem('auth_companies', JSON.stringify(companies));
    set({ user, token, companies, isAuthenticated: true });
  },

  setUser: (user) => set({ user }),

  setCompanies: (companies) => {
    localStorage.setItem('auth_companies', JSON.stringify(companies));
    set({ companies });
  },

  logout: () => {
    localStorage.removeItem('auth_token');
    localStorage.removeItem('auth_companies');
    localStorage.removeItem('active_company_id');
    localStorage.removeItem('active_company');
    set({ user: null, token: null, companies: [], isAuthenticated: false });
  },
}));
