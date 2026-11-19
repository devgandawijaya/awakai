import { create } from 'zustand';
import { Company, QuotaStats } from '../types';

interface WorkspaceState {
  activeCompany: Company | null;
  quota: QuotaStats | null;
  setActiveCompany: (company: Company) => void;
  setQuota: (quota: QuotaStats) => void;
  clearWorkspace: () => void;
}

export const useWorkspaceStore = create<WorkspaceState>((set) => ({
  activeCompany: null,
  quota: null,

  setActiveCompany: (company) => {
    localStorage.setItem('active_company_id', company.id);
    set({ activeCompany: company });
  },

  setQuota: (quota) => set({ quota }),

  clearWorkspace: () => {
    localStorage.removeItem('active_company_id');
    set({ activeCompany: null, quota: null });
  },
}));
