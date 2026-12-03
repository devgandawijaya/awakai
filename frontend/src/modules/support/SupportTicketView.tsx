import React, { useState, useEffect } from 'react';
import {
  LifeBuoy,
  Plus,
  Send,
  RefreshCw,
  CheckCircle2,
  Clock,
  BookOpen,
  ChevronRight,
  X,
  ExternalLink,
  Video
} from 'lucide-react';
import api from '../../services/api';
import { notify } from '../../components/ui';

interface TicketReply {
  id: string;
  is_staff_reply: boolean;
  message: string;
  created_at: string;
  user?: {
    name: string;
  };
}

interface TicketItem {
  id: string;
  ticket_number: string;
  subject: string;
  category: string;
  priority: string;
  status: string;
  created_at: string;
  updated_at: string;
  replies?: TicketReply[];
}

export const SupportTicketView: React.FC = () => {
  const [activeMainTab, setActiveMainTab] = useState<'knowledge' | 'tickets'>('knowledge');
  const [tickets, setTickets] = useState<TicketItem[]>([]);
  const [articles, setArticles] = useState<any[]>([]);
  const [selectedCategory, setSelectedCategory] = useState<string>('all');
  const [selectedArticle, setSelectedArticle] = useState<any | null>(null);
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [loading, setLoading] = useState<boolean>(true);
  const [actionLoading, setActionLoading] = useState<boolean>(false);
  const [feedback, setFeedback] = useState<string | null>(null);

  // Create Ticket Modal
  const [isCreateModalOpen, setIsCreateModalOpen] = useState<boolean>(false);
  const [subject, setSubject] = useState<string>('');
  const [category, setCategory] = useState<string>('general');
  const [priority, setPriority] = useState<string>('medium');
  const [message, setMessage] = useState<string>('');

  // Selected Ticket Conversation
  const [selectedTicket, setSelectedTicket] = useState<TicketItem | null>(null);
  const [replyMessage, setReplyMessage] = useState<string>('');

  useEffect(() => {
    fetchTickets();
  }, []);

  useEffect(() => {
    if (activeMainTab === 'tickets') {
      fetchTickets();
    } else {
      fetchArticles();
    }
  }, [activeMainTab, selectedCategory]);

  const fetchArticles = async () => {
    setLoading(true);
    try {
      const res = await api.get(`/knowledge/articles?category=${selectedCategory}`);
      if (res.data.success) {
        setArticles(res.data.data || []);
      }
    } catch {
      // Ignore
    } finally {
      setLoading(false);
    }
  };

  const fetchTickets = async () => {
    setLoading(true);
    try {
      const res = await api.get('/tickets');
      if (res.data.success) {
        setTickets(res.data.data?.data || res.data.data || []);
      }
    } catch (err) {
      console.error('Failed to load tickets', err);
    } finally {
      setLoading(false);
    }
  };

  const handleCreateTicket = async (e: React.FormEvent) => {
    e.preventDefault();
    setActionLoading(true);
    try {
      const res = await api.post('/tickets', {
        subject,
        category,
        priority,
        message,
      });

      if (res.data.success) {
        setFeedback(`Tiket ${res.data.data.ticket_number} berhasil dibuat.`);
        setIsCreateModalOpen(false);
        setSubject('');
        setMessage('');
        fetchTickets();
      }
    } catch {
      notify.error('Gagal membuat tiket bantuan.');
    } finally {
      setActionLoading(false);
      setTimeout(() => setFeedback(null), 4000);
    }
  };

  const handleOpenTicket = async (ticket: TicketItem) => {
    setSelectedTicket(ticket);
    try {
      const res = await api.get(`/tickets/${ticket.id}`);
      if (res.data.success) {
        setSelectedTicket(res.data.data);
      }
    } catch {
      // Keep existing
    }
  };

  const handleSendReply = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedTicket || !replyMessage.trim()) return;

    setActionLoading(true);
    try {
      const res = await api.post(`/tickets/${selectedTicket.id}/reply`, {
        message: replyMessage,
      });

      if (res.data.success) {
        setReplyMessage('');
        const refresh = await api.get(`/tickets/${selectedTicket.id}`);
        if (refresh.data.success) {
          setSelectedTicket(refresh.data.data);
        }
        fetchTickets();
      }
    } catch {
      notify.error('Gagal mengirim balasan.');
    } finally {
      setActionLoading(false);
    }
  };

  const getStatusBadge = (status: string) => {
    switch (status) {
      case 'open':
        return <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Menunggu Staf</span>;
      case 'waiting_customer':
        return <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200">Ada Balasan Baru</span>;
      case 'in_progress':
        return <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-brand-50 text-brand-700 border border-brand-200">Diproses</span>;
      case 'resolved':
      case 'closed':
        return <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Selesai</span>;
      default:
        return <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">{status}</span>;
    }
  };

  return (
    <div className="space-y-6 max-w-7xl mx-auto pb-16">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-2xl font-black text-navy-900 tracking-tight">Pusat Bantuan & Tiket Dukungan</h1>
            <span className="px-2.5 py-0.5 rounded-full text-xs font-bold bg-brand-50 text-brand-700 border border-brand-200">
              Pusat Dukungan
            </span>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Ajukan pertanyaan, laporkan kendala integrasi atau kuota, dan berkomunikasi langsung dengan tim dukungan resmi AwakAi.
          </p>
        </div>

        <div className="flex items-center gap-2">
          {activeMainTab === 'tickets' && (
            <>
              <button
                onClick={fetchTickets}
                disabled={loading}
                className="flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold shadow-sm"
              >
                <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-brand-600' : ''}`} />
                <span>Segarkan</span>
              </button>
              <button
                onClick={() => setIsCreateModalOpen(true)}
                className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-md shadow-brand-500/20"
              >
                <Plus className="w-3.5 h-3.5" />
                <span>Buat Tiket Baru</span>
              </button>
            </>
          )}
          {activeMainTab === 'knowledge' && (
            <button
              onClick={() => { setActiveMainTab('tickets'); setIsCreateModalOpen(true); }}
              className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-md shadow-brand-500/20"
            >
              <LifeBuoy className="w-3.5 h-3.5" />
              <span>Butuh Bantuan Personal?</span>
            </button>
          )}
        </div>
      </div>

      {/* Main Tabs */}
      <div className="flex space-x-2 border-b border-slate-200 pb-1 text-xs font-bold">
        <button
          onClick={() => setActiveMainTab('knowledge')}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors ${
            activeMainTab === 'knowledge' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <BookOpen className="w-4 h-4" />
          <span>Pusat Bantuan & Panduan</span>
        </button>

        <button
          onClick={() => setActiveMainTab('tickets')}
          className={`flex items-center space-x-2 px-4 py-2.5 rounded-xl transition-colors ${
            activeMainTab === 'tickets' ? 'bg-white text-brand-700 shadow-sm border border-slate-200' : 'text-slate-600 hover:text-navy-900'
          }`}
        >
          <LifeBuoy className="w-4 h-4" />
          <span>Tiket Bantuan Saya ({tickets.length})</span>
        </button>
      </div>

      {feedback && (
        <div className="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs font-semibold flex items-center justify-between animate-fade-in shadow-sm">
          <div className="flex items-center gap-2">
            <CheckCircle2 className="w-4 h-4 text-emerald-600" />
            <span>{feedback}</span>
          </div>
          <button onClick={() => setFeedback(null)} className="font-bold text-emerald-700">×</button>
        </div>
      )}

      {/* Tab 1: Knowledge Base */}
      {activeMainTab === 'knowledge' && (
        <div className="space-y-6">
          {/* Categories Filter & Search */}
          <div className="flex flex-col sm:flex-row items-center justify-between gap-4 bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
            <div className="flex flex-wrap items-center gap-2">
              {[
                { key: 'all', label: 'Semua Kategori' },
                { key: 'integration', label: 'Integrasi Media Sosial' },
                { key: 'guide', label: 'Panduan Alur Kerja' },
                { key: 'faq', label: 'FAQ Kuota & Billing' },
                { key: 'release_notes', label: 'Catatan Rilis' },
              ].map(c => (
                <button
                  key={c.key}
                  onClick={() => setSelectedCategory(c.key)}
                  className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition ${
                    selectedCategory === c.key
                      ? 'bg-navy-900 text-white'
                      : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                  }`}
                >
                  {c.label}
                </button>
              ))}
            </div>

            <div className="w-full sm:w-64">
              <input
                type="text"
                placeholder="Cari artikel / topik..."
                value={searchQuery}
                onChange={e => setSearchQuery(e.target.value)}
                className="w-full px-3.5 py-1.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>
          </div>

          {/* Articles Grid */}
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            {articles
              .filter(a => !searchQuery || a.title.toLowerCase().includes(searchQuery.toLowerCase()) || a.content.toLowerCase().includes(searchQuery.toLowerCase()))
              .map(article => (
                <div
                  key={article.id}
                  onClick={() => setSelectedArticle(article)}
                  className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm hover:shadow-md hover:border-brand-300 transition-all cursor-pointer flex flex-col justify-between"
                >
                  <div>
                    <div className="flex items-center justify-between mb-3">
                      <span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md bg-brand-50 text-brand-700 border border-brand-100">
                        {article.category}
                      </span>
                      {article.video_url && (
                        <span className="flex items-center gap-1 text-[10px] text-amber-600 font-bold bg-amber-50 px-2 py-0.5 rounded-md">
                          <Video className="w-3 h-3" />
                          <span>Video</span>
                        </span>
                      )}
                    </div>
                    <h3 className="text-sm font-bold text-navy-900 mb-2 line-clamp-2">
                      {article.title}
                    </h3>
                    <p className="text-xs text-slate-500 line-clamp-3 leading-relaxed">
                      {article.content}
                    </p>
                  </div>

                  <div className="pt-4 mt-4 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-brand-600">
                    <span>Baca Panduan Lengkap</span>
                    <ChevronRight className="w-4 h-4" />
                  </div>
                </div>
              ))}
          </div>

          {/* Full Article Modal */}
          {selectedArticle && (
            <div className="fixed inset-0 z-50 bg-navy-950/40 backdrop-blur-sm flex items-center justify-center p-4">
              <div className="bg-white rounded-2xl max-w-2xl w-full shadow-2xl border border-slate-100 overflow-hidden max-h-[85vh] flex flex-col">
                <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                  <span className="text-xs font-bold uppercase tracking-wider px-2.5 py-1 rounded-md bg-brand-50 text-brand-700">
                    {selectedArticle.category}
                  </span>
                  <button onClick={() => setSelectedArticle(null)} className="text-slate-400 hover:text-slate-600 p-1">
                    <X className="w-4 h-4" />
                  </button>
                </div>

                <div className="p-6 overflow-y-auto space-y-4">
                  <h2 className="text-lg font-bold text-navy-900">
                    {selectedArticle.title}
                  </h2>

                  {selectedArticle.video_url && (
                    <div className="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs flex items-center justify-between">
                      <div className="flex items-center gap-2 text-amber-900 font-medium">
                        <Video className="w-4 h-4 text-amber-600" />
                        <span>Tersedia tutorial video pendukung untuk materi ini</span>
                      </div>
                      <a
                        href={selectedArticle.video_url}
                        target="_blank"
                        rel="noreferrer"
                        className="text-xs font-bold text-amber-800 hover:underline flex items-center gap-1"
                      >
                        <span>Tonton</span>
                        <ExternalLink className="w-3 h-3" />
                      </a>
                    </div>
                  )}

                  <div className="text-xs text-slate-700 leading-relaxed whitespace-pre-line p-4 rounded-xl bg-slate-50 border border-slate-100 font-sans">
                    {selectedArticle.content}
                  </div>
                </div>

                <div className="px-6 py-3 border-t border-slate-100 bg-slate-50 flex justify-end">
                  <button
                    onClick={() => setSelectedArticle(null)}
                    className="px-4 py-2 rounded-xl bg-navy-900 text-white text-xs font-bold hover:bg-navy-800"
                  >
                    Tutup
                  </button>
                </div>
              </div>
            </div>
          )}
        </div>
      )}

      {/* Tab 2: Tickets System */}
      {activeMainTab === 'tickets' && (
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Ticket List (5 cols) */}
        <div className="lg:col-span-5 bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100">
            <h3 className="text-sm font-bold text-navy-900">Tiket Saya ({tickets.length})</h3>
            <span className="text-[11px] text-slate-400">Terbaru di atas</span>
          </div>

          {tickets.length === 0 ? (
            <div className="py-12 text-center text-slate-400 text-xs">
              Belum ada tiket bantuan. Klik tombol di atas untuk mengajukan pertanyaan.
            </div>
          ) : (
            <div className="space-y-2">
              {tickets.map(t => (
                <div
                  key={t.id}
                  onClick={() => handleOpenTicket(t)}
                  className={`p-3.5 rounded-xl border transition-all cursor-pointer text-left ${
                    selectedTicket?.id === t.id
                      ? 'border-brand-500 bg-brand-50/40 ring-2 ring-brand-500/10'
                      : 'border-slate-100 hover:border-slate-200 bg-slate-50/50'
                  }`}
                >
                  <div className="flex items-center justify-between">
                    <span className="font-mono text-[11px] font-bold text-brand-600">{t.ticket_number}</span>
                    {getStatusBadge(t.status)}
                  </div>
                  <h4 className="text-xs font-bold text-navy-900 mt-1 line-clamp-1">{t.subject}</h4>
                  <div className="flex items-center justify-between text-[10px] text-slate-400 mt-2">
                    <span className="capitalize">{t.category.replace('_', ' ')}</span>
                    <span className="flex items-center gap-1">
                      <Clock className="w-3 h-3" />
                      {new Date(t.created_at).toLocaleDateString('id-ID')}
                    </span>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>

        {/* Conversation Thread (7 cols) */}
        <div className="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between min-h-[460px]">
          {selectedTicket ? (
            <>
              <div>
                <div className="flex items-center justify-between pb-4 border-b border-slate-100">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-mono font-bold text-xs text-brand-600">{selectedTicket.ticket_number}</span>
                      {getStatusBadge(selectedTicket.status)}
                    </div>
                    <h3 className="text-base font-bold text-navy-900 mt-1">{selectedTicket.subject}</h3>
                  </div>
                  <div className="text-right text-[11px] text-slate-400">
                    <div>Prioritas: <strong className="capitalize text-slate-700">{selectedTicket.priority}</strong></div>
                    <div>Kategori: <strong className="capitalize text-slate-700">{selectedTicket.category}</strong></div>
                  </div>
                </div>

                {/* Messages List */}
                <div className="py-4 space-y-3 max-h-[360px] overflow-y-auto">
                  {selectedTicket.replies?.map(r => (
                    <div
                      key={r.id}
                      className={`p-3.5 rounded-2xl text-xs max-w-[85%] ${
                        r.is_staff_reply
                          ? 'bg-brand-50 border border-brand-100 text-brand-950 ml-0'
                          : 'bg-slate-100 text-slate-800 ml-auto'
                      }`}
                    >
                      <div className="font-bold text-[10px] mb-1 flex items-center justify-between">
                        <span>{r.is_staff_reply ? '🛡️ Tim Support AwakAi' : (r.user?.name || 'Anda')}</span>
                        <span className="text-slate-400 font-normal">{new Date(r.created_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}</span>
                      </div>
                      <div className="whitespace-pre-line leading-relaxed">{r.message}</div>
                    </div>
                  ))}
                </div>
              </div>

              {/* Reply Box */}
              {selectedTicket.status !== 'resolved' && selectedTicket.status !== 'closed' ? (
                <form onSubmit={handleSendReply} className="pt-3 border-t border-slate-100 flex gap-2">
                  <input
                    type="text"
                    required
                    placeholder="Tulis balasan Anda..."
                    value={replyMessage}
                    onChange={e => setReplyMessage(e.target.value)}
                    className="flex-1 px-4 py-2 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                  />
                  <button
                    type="submit"
                    disabled={actionLoading}
                    className="px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold text-xs flex items-center gap-1.5 shadow-sm disabled:opacity-60"
                  >
                    <Send className="w-3.5 h-3.5" />
                    <span>Kirim</span>
                  </button>
                </form>
              ) : (
                <div className="pt-3 border-t border-slate-100 text-center text-xs text-slate-400 font-medium">
                  Tiket ini telah ditandai selesai. Buat tiket baru jika ada kendala lanjutan.
                </div>
              )}
            </>
          ) : (
            <div className="h-full flex flex-col items-center justify-center text-center text-slate-400 py-16">
              <LifeBuoy className="w-10 h-10 text-slate-300 mb-2" />
              <div className="text-sm font-bold text-slate-600">Pilih Tiket untuk Melihat Utas</div>
              <div className="text-xs text-slate-400 mt-1 max-w-xs">
                Klik salah satu tiket di sebelah kiri untuk membaca balasan dan merespons tim teknis.
              </div>
            </div>
          )}
        </div>
      </div>
      )}

      {/* Create Ticket Modal */}
      {isCreateModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 backdrop-blur-sm p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-fade-in">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <LifeBuoy className="w-5 h-5 text-brand-600" />
                <h3 className="text-base font-bold text-navy-900">Buat Tiket Dukungan Baru</h3>
              </div>
              <button
                onClick={() => setIsCreateModalOpen(false)}
                className="w-7 h-7 rounded-full bg-slate-100 text-slate-500 font-bold flex items-center justify-center"
              >
                ×
              </button>
            </div>

            <form onSubmit={handleCreateTicket} className="space-y-3.5 my-4">
              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Subjek Masalah</label>
                <input
                  type="text"
                  required
                  placeholder="Contoh: Akun Instagram terputus mendadak..."
                  value={subject}
                  onChange={e => setSubject(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-xs font-bold text-slate-700 block mb-1">Kategori</label>
                  <select
                    value={category}
                    onChange={e => setCategory(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
                  >
                    <option value="general">Umum</option>
                    <option value="social_integration">Integrasi Akun Media Sosial</option>
                    <option value="ai_studio">AI Content Studio</option>
                    <option value="billing">Langganan & Pembayaran</option>
                    <option value="technical">Kendala Teknis & Antrean</option>
                  </select>
                </div>

                <div>
                  <label className="text-xs font-bold text-slate-700 block mb-1">Tingkat Prioritas</label>
                  <select
                    value={priority}
                    onChange={e => setPriority(e.target.value)}
                    className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs"
                  >
                    <option value="low">Rendah (Pertanyaan umum)</option>
                    <option value="medium">Sedang (Kendala operasional)</option>
                    <option value="high">Tinggi (Gagal menerbitkan konten)</option>
                    <option value="urgent">Mendesak (Akun terkunci/Sistem terhenti)</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="text-xs font-bold text-slate-700 block mb-1">Deskripsi Lengkap Kendala</label>
                <textarea
                  required
                  rows={4}
                  placeholder="Jelaskan secara detail langkah yang dilakukan dan pesan error yang muncul..."
                  value={message}
                  onChange={e => setMessage(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
              </div>

              <div className="flex gap-2 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setIsCreateModalOpen(false)}
                  className="flex-1 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={actionLoading}
                  className="flex-1 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold text-xs shadow-md shadow-brand-500/20 disabled:opacity-60"
                >
                  {actionLoading ? 'Mengirimkan...' : 'Kirim Tiket'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
