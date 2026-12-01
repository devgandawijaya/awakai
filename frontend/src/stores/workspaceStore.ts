import { create } from 'zustand';
import { Company, QuotaStats } from '../types';

interface WorkspaceState {
  activeCompany: Company | null;
  quota: QuotaStats | null;
  setActiveCompany: (company: Company) => void;
  setQuota: (quota: QuotaStats) => void;
  clearWorkspace: () => void;
}

const loadStoredCompany = (): Company | null => {
  try {
    const raw = localStorage.getItem('active_company');
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
};

export const useWorkspaceStore = create<WorkspaceState>((set) => ({
  activeCompany: loadStoredCompany(),
  quota: null,

  setActiveCompany: (company) => {
    localStorage.setItem('active_company_id', company.id);
    localStorage.setItem('active_company', JSON.stringify(company));
    set({ activeCompany: company });
  },

  setQuota: (quota) => set({ quota }),

  clearWorkspace: () => {
    localStorage.removeItem('active_company_id');
    localStorage.removeItem('active_company');
    set({ activeCompany: null, quota: null });
  },
}));
