import React, { useState, useEffect } from 'react';
import {
  CheckSquare,
  CheckCircle2,
  AlertTriangle,
  Clock,
  Send,
  X,
  User,
  Eye,
  RefreshCw
} from 'lucide-react';
import api from '../../services/api';
import { notify } from '../../components/ui';

interface ContentApproval {
  id: string;
  post_id: string;
  approval_status: 'pending' | 'approved' | 'revision_requested' | 'rejected';
  revision_notes?: string;
  reviewed_at?: string;
  created_at: string;
  current_step?: {
    step_name: string;
    required_role: string;
  };
  post?: {
    id: string;
    title?: string;
    master_caption?: string;
    caption?: string;
    master_hashtags?: string[];
    hashtags?: string[];
    scheduled_at?: string;
    created_at: string;
    brand?: {
      id: string;
      name: string;
    };
    author?: {
      id: string;
      name: string;
      email: string;
    };
    creator?: {
      id: string;
      name: string;
      email: string;
    };
    variants?: Array<{
      id: string;
      platform_caption?: string;
      custom_caption?: string;
      platform?: {
        code: string;
        name: string;
      };
    }>;
    media_assets?: Array<{
      id: string;
      original_filename?: string;
      original_file_url?: string;
      processed_file_url?: string;
      thumbnail_url?: string;
      mime_type: string;
    }>;
  };
  histories?: Array<{
    id: string;
    action: string;
    comments?: string;
    created_at: string;
    actor?: {
      name: string;
    };
  }>;
}

interface PostComment {
  id: string;
  comment: string;
  created_at: string;
  user: {
    id: string;
    name: string;
  };
}

export const ApprovalCenterView: React.FC = () => {
  const [approvals, setApprovals] = useState<ContentApproval[]>([]);
  const [selectedStatus, setSelectedStatus] = useState<string>('all');
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [selectedApproval, setSelectedApproval] = useState<ContentApproval | null>(null);

  // Review decision state
  const [isReviewing, setIsReviewing] = useState<boolean>(false);
  const [reviewNotes, setReviewNotes] = useState<string>('');
  const [activeModalTab, setActiveModalTab] = useState<'content' | 'timeline' | 'comments'>('content');

  // Comments state
  const [comments, setComments] = useState<PostComment[]>([]);
  const [newComment, setNewComment] = useState<string>('');
  const [isPostingComment, setIsPostingComment] = useState<boolean>(false);

  useEffect(() => {
    fetchApprovals();
  }, []);

  const fetchApprovals = async () => {
    setIsLoading(true);
    try {
      const res = await api.get('/approvals/pending');
      if (res.data.success) {
        setApprovals(res.data.data);
      }
    } catch (err) {
      console.error('Failed fetching pending approvals', err);
    } finally {
      setIsLoading(false);
    }
  };

  const handleOpenReview = async (item: ContentApproval) => {
    setSelectedApproval(item);
    setReviewNotes('');
    setActiveModalTab('content');

    // Fetch comments
    if (item.post_id) {
      try {
        const res = await api.get(`/content/posts/${item.post_id}/comments`);
        if (res.data.success) {
          setComments(res.data.data);
        }
      } catch {
        setComments([]);
      }
    }
  };

  const handleReviewAction = async (action: 'approved' | 'revision_requested' | 'rejected') => {
    if (!selectedApproval || !selectedApproval.post_id) return;

    if (action === 'revision_requested' && !reviewNotes.trim()) {
      notify.warning('Harap masukkan catatan revisi yang spesifik agar kreator tahu apa yang perlu diperbaiki.');
      return;
    }

    setIsReviewing(true);
    try {
      const res = await api.post(`/content/posts/${selectedApproval.post_id}/review`, {
        action,
        notes: reviewNotes.trim() || undefined,
      });

      if (res.data.success) {
        notify.success('Keputusan approval berhasil disimpan.');
        setSelectedApproval(null);
        fetchApprovals();
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal memproses keputusan approval.');
    } finally {
      setIsReviewing(false);
    }
  };

  const handleAddComment = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedApproval || !selectedApproval.post_id || !newComment.trim()) return;

    setIsPostingComment(true);
    try {
      const res = await api.post(`/content/posts/${selectedApproval.post_id}/comments`, {
        comment: newComment.trim(),
      });

      if (res.data.success) {
        setComments((prev) => [...prev, res.data.data]);
        setNewComment('');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal mengirim komentar.');
    } finally {
      setIsPostingComment(false);
    }
  };

  const filteredApprovals = approvals.filter((item) => {
    if (selectedStatus === 'all') return true;
    return item.approval_status === selectedStatus;
  });

  return (
    <div className="space-y-6 max-w-7xl mx-auto pb-12">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200">
        <div>
          <div className="flex items-center gap-2">
            <CheckSquare className="w-6 h-6 text-brand-600" />
            <h1 className="text-2xl font-bold text-navy-900">Pusat Persetujuan Konten</h1>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Tinjau draf konten kreator, berikan catatan revisi, dan berikan otorisasi final sebelum jadwal publikasi.
          </p>
        </div>

        <button
          onClick={fetchApprovals}
          className="text-xs font-semibold flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 transition"
        >
          <RefreshCw className="w-4 h-4 text-slate-500" />
          Muat Ulang
        </button>
      </div>

      {/* Filter Tabs */}
      <div className="flex items-center gap-2 border-b border-slate-200 pb-2 overflow-x-auto">
        {[
          { key: 'all', label: `Semua (${approvals.length})` },
          { key: 'pending', label: `Menunggu Review (${approvals.filter((a) => a.approval_status === 'pending').length})` },
          { key: 'revision_requested', label: `Perlu Revisi (${approvals.filter((a) => a.approval_status === 'revision_requested').length})` },
          { key: 'approved', label: `Disetujui (${approvals.filter((a) => a.approval_status === 'approved').length})` },
          { key: 'rejected', label: `Ditolak (${approvals.filter((a) => a.approval_status === 'rejected').length})` },
        ].map((tab) => (
          <button
            key={tab.key}
            onClick={() => setSelectedStatus(tab.key)}
            className={`text-xs font-bold px-4 py-2 rounded-xl transition shrink-0 ${
              selectedStatus === tab.key
                ? 'bg-navy-900 text-white'
                : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* Approval Queue Cards */}
      {isLoading ? (
        <div className="p-12 text-center bg-white rounded-2xl border border-slate-200">
          <RefreshCw className="w-8 h-8 text-brand-500 animate-spin mx-auto mb-3" />
          <p className="text-sm text-slate-500">Memeriksa antrean approval konten...</p>
        </div>
      ) : filteredApprovals.length === 0 ? (
        <div className="p-12 text-center bg-white rounded-2xl border border-dashed border-slate-300">
          <CheckSquare className="w-10 h-10 text-slate-300 mx-auto mb-3" />
          <h4 className="text-sm font-bold text-navy-900">Tidak Ada Antrean Approval</h4>
          <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
            Semua draf konten telah ditinjau atau belum ada pengajuan approval dari kreator.
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
          {filteredApprovals.map((item) => {
            const post = item.post;
            const status = item.approval_status;

            return (
              <div
                key={item.id}
                className="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition"
              >
                <div>
                  <div className="flex items-center justify-between mb-3">
                    <span className="text-[11px] font-bold uppercase tracking-wider text-brand-700 bg-brand-50 px-2.5 py-1 rounded-md">
                      {post?.brand?.name || 'Brand'}
                    </span>
                    <span className={`text-[11px] font-bold px-2 py-0.5 rounded-full capitalize flex items-center gap-1 ${
                      status === 'approved'
                        ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                        : status === 'revision_requested'
                        ? 'bg-amber-50 text-amber-700 border border-amber-200'
                        : status === 'rejected'
                        ? 'bg-red-50 text-red-700 border border-red-200'
                        : 'bg-blue-50 text-blue-700 border border-blue-200'
                    }`}>
                      {status === 'approved' && <CheckCircle2 className="w-3 h-3" />}
                      {status === 'revision_requested' && <AlertTriangle className="w-3 h-3" />}
                      {status === 'pending' && <Clock className="w-3 h-3" />}
                      {status.replace('_', ' ')}
                    </span>
                  </div>

                  <h3 className="text-sm font-bold text-navy-900 line-clamp-1 mb-1">
                    {post?.title || 'Draf Konten Tanpa Judul'}
                  </h3>

                  <p className="text-xs text-slate-600 line-clamp-3 leading-relaxed mb-3">
                    {post?.master_caption || post?.caption || 'Tanpa caption'}
                  </p>

                  <div className="pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
                    <div className="flex items-center gap-1.5">
                      <User className="w-3.5 h-3.5 text-slate-400" />
                      <span>{post?.author?.name || post?.creator?.name || 'Kreator'}</span>
                    </div>
                    {post?.scheduled_at && (
                      <div className="flex items-center gap-1 text-brand-700 font-semibold">
                        <Clock className="w-3 h-3" />
                        <span>{new Date(post.scheduled_at).toLocaleDateString('id-ID')}</span>
                      </div>
                    )}
                  </div>
                </div>

                <div className="mt-4 pt-3 border-t border-slate-100">
                  <button
                    onClick={() => handleOpenReview(item)}
                    className="w-full text-xs font-bold py-2 px-3 rounded-xl bg-navy-900 text-white hover:bg-brand-600 transition flex items-center justify-center gap-1.5"
                  >
                    <Eye className="w-3.5 h-3.5" />
                    Tinjau &amp; Putuskan
                  </button>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {/* Review Drawer / Modal */}
      {selectedApproval && (
        <div className="fixed inset-0 z-50 bg-navy-900/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-3xl w-full max-h-[90vh] overflow-y-auto shadow-2xl border border-slate-200 flex flex-col">
            {/* Modal Header */}
            <div className="p-6 border-b border-slate-100 flex items-center justify-between">
              <div>
                <span className="text-[11px] font-bold text-brand-600 uppercase tracking-wider">
                  Review Persetujuan Konten
                </span>
                <h3 className="text-lg font-bold text-navy-900 mt-0.5">
                  {selectedApproval.post?.title || 'Detail Konten'}
                </h3>
              </div>
              <button
                onClick={() => setSelectedApproval(null)}
                className="text-slate-400 hover:text-slate-600 p-1"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {/* Modal Navigation Tabs */}
            <div className="flex items-center gap-4 px-6 border-b border-slate-100 bg-slate-50/50 text-xs font-bold">
              <button
                onClick={() => setActiveModalTab('content')}
                className={`py-3 border-b-2 transition ${
                  activeModalTab === 'content'
                    ? 'border-brand-600 text-brand-600'
                    : 'border-transparent text-slate-500 hover:text-slate-800'
                }`}
              >
                Konten &amp; Pratinjau
              </button>
              <button
                onClick={() => setActiveModalTab('timeline')}
                className={`py-3 border-b-2 transition ${
                  activeModalTab === 'timeline'
                    ? 'border-brand-600 text-brand-600'
                    : 'border-transparent text-slate-500 hover:text-slate-800'
                }`}
              >
                Jejak Alur ({selectedApproval.histories?.length || 0})
              </button>
              <button
                onClick={() => setActiveModalTab('comments')}
                className={`py-3 border-b-2 transition ${
                  activeModalTab === 'comments'
                    ? 'border-brand-600 text-brand-600'
                    : 'border-transparent text-slate-500 hover:text-slate-800'
                }`}
              >
                Diskusi Revisi ({comments.length})
              </button>
            </div>

            {/* Modal Body */}
            <div className="p-6 space-y-6 flex-1 overflow-y-auto">
              {activeModalTab === 'content' && (
                <div className="space-y-4">
                  {/* Master Caption */}
                  <div>
                    <label className="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">
                      Caption Utama
                    </label>
                    <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-navy-900 whitespace-pre-line leading-relaxed">
                      {selectedApproval.post?.master_caption || selectedApproval.post?.caption || 'Tanpa caption'}
                    </div>
                  </div>

                  {/* Hashtags */}
                  {((selectedApproval.post?.master_hashtags || selectedApproval.post?.hashtags || []).length > 0) && (
                    <div>
                      <label className="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">
                        Hashtags
                      </label>
                      <p className="text-xs font-mono text-brand-600">
                        {(selectedApproval.post?.master_hashtags || selectedApproval.post?.hashtags || []).join(' ')}
                      </p>
                    </div>
                  )}

                  {/* Platform Variants */}
                  {selectedApproval.post?.variants && selectedApproval.post.variants.length > 0 && (
                    <div>
                      <label className="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">
                        Varian Platform ({selectedApproval.post.variants.length})
                      </label>
                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        {selectedApproval.post.variants.map((v) => (
                          <div key={v.id} className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                            <span className="font-bold uppercase text-[10px] text-brand-700 bg-brand-50 px-2 py-0.5 rounded">
                              {v.platform?.name || v.platform?.code || 'Platform'}
                            </span>
                            <p className="text-slate-700 line-clamp-3 whitespace-pre-line">
                              {v.platform_caption || v.custom_caption || selectedApproval.post?.master_caption}
                            </p>
                          </div>
                        ))}
                      </div>
                    </div>
                  )}

                  {/* Media Assets */}
                  {selectedApproval.post?.media_assets && selectedApproval.post.media_assets.length > 0 && (
                    <div>
                      <label className="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">
                        Lampiran Media ({selectedApproval.post.media_assets.length})
                      </label>
                      <div className="flex flex-wrap gap-2">
                        {selectedApproval.post.media_assets.map((asset) => (
                          <div key={asset.id} className="w-20 h-20 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 flex items-center justify-center text-[10px] text-slate-500">
                            {asset.mime_type?.startsWith('image/') || asset.thumbnail_url ? (
                              <img
                                src={asset.thumbnail_url || asset.processed_file_url || asset.original_file_url}
                                alt={asset.original_filename || 'media'}
                                className="w-full h-full object-cover"
                              />
                            ) : (
                              <span className="px-1 text-center truncate">{asset.original_filename || 'Video'}</span>
                            )}
                          </div>
                        ))}
                      </div>
                    </div>
                  )}

                  {/* Review Decision Notes Input */}
                  {!['approved', 'rejected'].includes(selectedApproval.approval_status) && (
                    <div className="pt-4 border-t border-slate-100">
                      <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Catatan Evaluasi / Catatan Revisi untuk Kreator
                      </label>
                      <textarea
                        rows={3}
                        placeholder="Masukkan catatan spesifik jika meminta revisi atau memberikan instruksi tambahan..."
                        value={reviewNotes}
                        onChange={(e) => setReviewNotes(e.target.value)}
                        className="w-full text-xs border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-brand-500"
                      />
                    </div>
                  )}
                </div>
              )}

              {activeModalTab === 'timeline' && (
                <div className="space-y-4">
                  {[...(selectedApproval.histories || [])]
                    .sort((a, b) => new Date(a.created_at).getTime() - new Date(b.created_at).getTime())
                    .map((h, idx) => (
                    <div key={idx} className="flex items-start gap-3 text-xs">
                      <div className="w-7 h-7 rounded-full bg-brand-50 text-brand-600 flex items-center justify-center shrink-0 font-bold text-[11px] mt-0.5">
                        {idx + 1}
                      </div>
                      <div className="flex-1 bg-slate-50 p-3 rounded-xl border border-slate-200">
                        <div className="flex items-center justify-between mb-1">
                          <span className="font-bold text-navy-900 capitalize">{h.action.replace('_', ' ')}</span>
                          <span className="text-[10px] text-slate-400">{new Date(h.created_at).toLocaleString('id-ID')}</span>
                        </div>
                        <p className="text-slate-600 text-xs">{h.comments || 'Tanpa catatan'}</p>
                        <span className="text-[10px] text-brand-600 font-semibold block mt-1">Oleh: {h.actor?.name || 'Sistem'}</span>
                      </div>
                    </div>
                  ))}
                </div>
              )}

              {activeModalTab === 'comments' && (
                <div className="space-y-4">
                  <div className="space-y-3 max-h-60 overflow-y-auto">
                    {comments.length === 0 ? (
                      <p className="text-xs text-slate-400 p-4 text-center bg-slate-50 rounded-xl">
                        Belum ada komentar diskusi. Tinggalkan catatan untuk kreator di bawah.
                      </p>
                    ) : (
                      comments.map((cm) => (
                        <div key={cm.id} className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                          <div className="flex items-center justify-between text-[11px]">
                            <span className="font-bold text-navy-900">{cm.user?.name}</span>
                            <span className="text-slate-400">{new Date(cm.created_at).toLocaleTimeString('id-ID')}</span>
                          </div>
                          <p className="text-slate-700">{cm.comment}</p>
                        </div>
                      ))
                    )}
                  </div>

                  <form onSubmit={handleAddComment} className="flex gap-2">
                    <input
                      type="text"
                      required
                      placeholder="Tulis pesan revisi atau komentar..."
                      value={newComment}
                      onChange={(e) => setNewComment(e.target.value)}
                      className="flex-1 text-xs border border-slate-300 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-brand-500"
                    />
                    <button
                      type="submit"
                      disabled={isPostingComment}
                      className="text-xs font-bold px-4 py-2.5 rounded-xl bg-navy-900 text-white hover:bg-brand-600 transition flex items-center gap-1.5 disabled:opacity-50"
                    >
                      <Send className="w-3.5 h-3.5" />
                      Kirim
                    </button>
                  </form>
                </div>
              )}
            </div>

            {/* Modal Actions Footer */}
            <div className="p-6 border-t border-slate-100 bg-slate-50 flex flex-wrap items-center justify-end gap-2.5">
              {['approved', 'rejected'].includes(selectedApproval.approval_status) && (
                <span className="mr-auto text-xs font-semibold text-slate-500">
                  Keputusan final sudah tercatat ({selectedApproval.approval_status}).
                </span>
              )}

              <button
                type="button"
                onClick={() => setSelectedApproval(null)}
                className="text-xs font-bold px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-100 transition"
              >
                Tutup
              </button>

              {!['approved', 'rejected'].includes(selectedApproval.approval_status) && (
                <>
                  <button
                    type="button"
                    onClick={() => handleReviewAction('rejected')}
                    disabled={isReviewing}
                    className="text-xs font-bold px-4 py-2.5 rounded-xl border border-red-300 text-red-700 hover:bg-red-50 transition disabled:opacity-50"
                  >
                    Tolak
                  </button>

                  <button
                    type="button"
                    onClick={() => handleReviewAction('revision_requested')}
                    disabled={isReviewing}
                    className="text-xs font-bold px-4 py-2.5 rounded-xl bg-amber-500 text-white hover:bg-amber-600 transition shadow-sm flex items-center gap-1.5 disabled:opacity-50"
                  >
                    <AlertTriangle className="w-3.5 h-3.5" />
                    Minta Revisi
                  </button>

                  <button
                    type="button"
                    onClick={() => handleReviewAction('approved')}
                    disabled={isReviewing}
                    className="text-xs font-bold px-5 py-2.5 rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 transition shadow-md shadow-emerald-600/20 flex items-center gap-1.5 disabled:opacity-50"
                  >
                    <CheckCircle2 className="w-3.5 h-3.5" />
                    Setujui Konten
                  </button>
                </>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
