import React, { useState, useEffect, useRef } from 'react';
import {
  Bell,
  CheckCheck,
  CheckCircle2,
  AlertTriangle,
  FileText,
  Sparkles
} from 'lucide-react';
import api from '../../services/api';

interface NotificationItem {
  id: string;
  type: string;
  title: string;
  message: string;
  action_data?: {
    post_id?: string;
    url?: string;
  };
  read_at?: string | null;
  created_at: string;
}

export const NotificationDropdown: React.FC<{ onNavigate?: (tab: string, postId?: string) => void }> = ({ onNavigate }) => {
  const [isOpen, setIsOpen] = useState(false);
  const [notifications, setNotifications] = useState<NotificationItem[]>([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [isLoading, setIsLoading] = useState(false);
  const dropdownRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    fetchNotifications();
    const interval = setInterval(fetchNotifications, 30000); // Polling every 30s
    return () => clearInterval(interval);
  }, []);

  useEffect(() => {
    const handleClickOutside = (e: MouseEvent) => {
      if (dropdownRef.current && !dropdownRef.current.contains(e.target as Node)) {
        setIsOpen(false);
      }
    };
    document.addEventListener('mousedown', handleClickOutside);
    return () => document.removeEventListener('mousedown', handleClickOutside);
  }, []);

  const fetchNotifications = async () => {
    try {
      const res = await api.get('/notifications');
      if (res.data.success) {
        setUnreadCount(res.data.data.unread_count || 0);
        setNotifications(res.data.data.notifications?.data || []);
      }
    } catch {
      // Ignore background notification fetch errors
    }
  };

  const handleMarkAsRead = async (id: string, actionUrl?: string, postId?: string) => {
    try {
      await api.post(`/notifications/${id}/read`);
      setNotifications((prev) =>
        prev.map((n) => (n.id === id ? { ...n, read_at: new Date().toISOString() } : n))
      );
      setUnreadCount((c) => Math.max(0, c - 1));

      if (onNavigate) {
        if (actionUrl) {
          setIsOpen(false);
          if (actionUrl.includes('approvals')) onNavigate('approvals');
          else if (actionUrl.includes('composer')) onNavigate('composer', postId);
          else if (actionUrl.includes('publishing')) onNavigate('publishing');
          else if (actionUrl.includes('calendar')) onNavigate('calendar');
          else if (actionUrl.includes('billing')) onNavigate('billing');
          else if (actionUrl.includes('ticket') || actionUrl.includes('helpdesk')) onNavigate('helpdesk');
          else if (actionUrl.includes('social')) onNavigate('social');
        } else if (postId) {
          setIsOpen(false);
          onNavigate('composer', postId);
        }
      }
    } catch {
      // Ignore
    }
  };

  const handleMarkAllAsRead = async () => {
    setIsLoading(true);
    try {
      await api.post('/notifications/read-all');
      setNotifications((prev) =>
        prev.map((n) => ({ ...n, read_at: new Date().toISOString() }))
      );
      setUnreadCount(0);
    } catch {
      // Ignore
    } finally {
      setIsLoading(false);
    }
  };

  const getIconForType = (type: string) => {
    switch (type) {
      case 'post_approved':
        return <CheckCircle2 className="w-4 h-4 text-emerald-500" />;
      case 'revision_requested':
      case 'post_rejected':
        return <AlertTriangle className="w-4 h-4 text-amber-500" />;
      case 'post_submitted':
        return <FileText className="w-4 h-4 text-blue-500" />;
      case 'publishing_success':
        return <CheckCheck className="w-4 h-4 text-emerald-500" />;
      default:
        return <Sparkles className="w-4 h-4 text-brand-500" />;
    }
  };

  return (
    <div className="relative" ref={dropdownRef}>
      <button
        onClick={() => setIsOpen(!isOpen)}
        className="relative p-2 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 transition-colors"
        title="Notifikasi"
      >
        <Bell className="w-5 h-5" />
        {unreadCount > 0 && (
          <span className="absolute top-1.5 right-1.5 flex h-2 w-2">
            <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75" />
            <span className="relative inline-flex rounded-full h-2 w-2 bg-rose-600 ring-2 ring-white" />
          </span>
        )}
      </button>

      {isOpen && (
        <div className="absolute right-0 mt-2 w-80 sm:w-96 bg-white border border-slate-200 rounded-2xl shadow-xl z-50 overflow-hidden animate-in fade-in zoom-in-95 duration-100">
          {/* Header */}
          <div className="p-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
            <div className="flex items-center gap-2">
              <h4 className="text-xs font-bold text-navy-900 uppercase tracking-wider">Notifikasi</h4>
              {unreadCount > 0 && (
                <span className="px-1.5 py-0.5 rounded-full bg-brand-50 text-brand-700 font-bold text-[10px]">
                  {unreadCount} Baru
                </span>
              )}
            </div>
            {unreadCount > 0 && (
              <button
                onClick={handleMarkAllAsRead}
                disabled={isLoading}
                className="text-[11px] font-semibold text-slate-500 hover:text-brand-600 transition"
              >
                Tandai semua dibaca
              </button>
            )}
          </div>

          {/* List */}
          <div className="max-h-80 overflow-y-auto divide-y divide-slate-100">
            {notifications.length === 0 ? (
              <div className="p-8 text-center text-slate-400">
                <Bell className="w-8 h-8 mx-auto mb-2 opacity-40" />
                <p className="text-xs">Belum ada notifikasi baru.</p>
              </div>
            ) : (
              notifications.map((item) => {
                const isUnread = !item.read_at;

                return (
                  <div
                    key={item.id}
                    onClick={() => handleMarkAsRead(item.id, item.action_data?.url, item.action_data?.post_id)}
                    className={`p-3.5 hover:bg-slate-50 cursor-pointer transition flex items-start gap-3 ${
                      isUnread ? 'bg-brand-50/20' : ''
                    }`}
                  >
                    <div className="p-2 rounded-xl bg-slate-100 shrink-0 mt-0.5">
                      {getIconForType(item.type)}
                    </div>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center justify-between gap-2">
                        <h5 className={`text-xs truncate ${isUnread ? 'font-bold text-navy-900' : 'font-medium text-slate-700'}`}>
                          {item.title}
                        </h5>
                        {isUnread && (
                          <span className="w-1.5 h-1.5 rounded-full bg-brand-600 shrink-0" />
                        )}
                      </div>
                      <p className="text-xs text-slate-500 line-clamp-2 mt-0.5 leading-relaxed">
                        {item.message}
                      </p>
                      <span className="text-[10px] text-slate-400 mt-1 block">
                        {new Date(item.created_at).toLocaleString('id-ID', {
                          day: 'numeric',
                          month: 'short',
                          hour: '2-digit',
                          minute: '2-digit',
                        })}
                      </span>
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </div>
      )}
    </div>
  );
};
