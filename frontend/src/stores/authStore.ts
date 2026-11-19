import { create } from 'zustand';
import { User, Company } from '../types';

interface AuthState {
  user: User | null;
  token: string | null;
  companies: Company[];
  isAuthenticated: boolean;
  setAuth: (user: User, token: string, companies: Company[]) => void;
  setUser: (user: User) => void;
  logout: () => void;
}

export const useAuthStore = create<AuthState>((set) => ({
  user: null,
  token: localStorage.getItem('auth_token'),
  companies: [],
  isAuthenticated: !!localStorage.getItem('auth_token'),

  setAuth: (user, token, companies) => {
    localStorage.setItem('auth_token', token);
    set({ user, token, companies, isAuthenticated: true });
  },

  setUser: (user) => set({ user }),

  logout: () => {
    localStorage.removeItem('auth_token');
    localStorage.removeItem('active_company_id');
    set({ user: null, token: null, companies: [], isAuthenticated: false });
  },
}));
