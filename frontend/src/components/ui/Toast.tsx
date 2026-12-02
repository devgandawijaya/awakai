import React from 'react';
import { create } from 'zustand';
import { CheckCircle2, AlertTriangle, Info, XCircle, X } from 'lucide-react';

export type ToastKind = 'success' | 'error' | 'warning' | 'info';

export interface ToastItem {
  id: string;
  kind: ToastKind;
  title?: string;
  message: string;
}

interface ToastState {
  toasts: ToastItem[];
  push: (toast: Omit<ToastItem, 'id'>) => void;
  dismiss: (id: string) => void;
}

export const useToastStore = create<ToastState>((set) => ({
  toasts: [],
  push: (toast) => {
    const id = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
    set((state) => ({ toasts: [...state.toasts, { ...toast, id }] }));
    setTimeout(() => {
      set((state) => ({ toasts: state.toasts.filter((t) => t.id !== id) }));
    }, 5000);
  },
  dismiss: (id) => set((state) => ({ toasts: state.toasts.filter((t) => t.id !== id) })),
}));

export const notify = {
  success: (message: string, title?: string) => useToastStore.getState().push({ kind: 'success', message, title }),
  error: (message: string, title?: string) => useToastStore.getState().push({ kind: 'error', message, title }),
  warning: (message: string, title?: string) => useToastStore.getState().push({ kind: 'warning', message, title }),
  info: (message: string, title?: string) => useToastStore.getState().push({ kind: 'info', message, title }),
};

const STYLE_MAP: Record<ToastKind, { border: string; icon: React.ReactNode }> = {
  success: { border: 'border-brand-300 bg-brand-50 text-brand-900', icon: <CheckCircle2 className="w-5 h-5 text-brand-600" /> },
  error: { border: 'border-rose-300 bg-rose-50 text-rose-900', icon: <XCircle className="w-5 h-5 text-rose-600" /> },
  warning: { border: 'border-amber-300 bg-amber-50 text-amber-900', icon: <AlertTriangle className="w-5 h-5 text-amber-600" /> },
  info: { border: 'border-slate-300 bg-white text-slate-900', icon: <Info className="w-5 h-5 text-slate-600" /> },
};

export const ToastViewport: React.FC = () => {
  const { toasts, dismiss } = useToastStore();
  if (toasts.length === 0) return null;

  return (
    <div className="fixed bottom-4 right-4 z-[60] flex flex-col gap-2 max-w-sm w-full" aria-live="polite">
      {toasts.map((t) => {
        const cfg = STYLE_MAP[t.kind];
        return (
          <div
            key={t.id}
            role="status"
            className={`flex items-start gap-3 p-3.5 rounded-xl border shadow-lg ${cfg.border}`}
          >
            <div className="shrink-0 mt-0.5">{cfg.icon}</div>
            <div className="flex-1 text-xs">
              {t.title && <div className="font-bold mb-0.5">{t.title}</div>}
              <p className="leading-relaxed">{t.message}</p>
            </div>
            <button
              type="button"
              onClick={() => dismiss(t.id)}
              aria-label="Tutup notifikasi"
              className="p-0.5 opacity-60 hover:opacity-100"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
        );
      })}
    </div>
  );
};
