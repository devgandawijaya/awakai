import React, { useState, useEffect } from 'react';
import {
  RefreshCw,
  Clock,
  CheckCircle2,
  AlertTriangle,
  XCircle,
  RotateCcw,
  ExternalLink,
  ChevronRight,
  X,
  FileText,
  Activity,
  Layers,
  Info
} from 'lucide-react';
import api from '../../services/api';
import { ConfirmDialog, notify } from '../../components/ui';

interface PublishingJob {
  id: string;
  post_id: string;
  social_account_id: string;
  queue_name: string;
  idempotency_key: string;
  attempt_count: number;
  scheduled_at: string;
  started_at?: string;
  completed_at?: string;
  status: 'queued' | 'processing' | 'success' | 'failed' | 'cancelled';
  error_message?: string;
  created_at: string;
  post?: {
    id: string;
    title?: string;
    master_caption?: string;
    caption?: string;
  };
  social_account?: {
    id: string;
    account_name: string;
    username?: string;
    profile_picture_url?: string;
    platform?: {
      code: string;
      name: string;
    };
  };
  result?: {
    platform_post_id: string;
    external_post_url?: string;
    published_at: string;
  };
  logs?: Array<{
    id: string;
    level: 'info' | 'warning' | 'error';
    message: string;
    raw_request_payload?: any;
    raw_response_payload?: any;
    created_at: string;
  }>;
}

interface PublishingStats {
  total: number;
  queued: number;
  processing: number;
  success: number;
  failed: number;
  cancelled: number;
}

export const PublishingMonitorView: React.FC = () => {
  const [jobs, setJobs] = useState<PublishingJob[]>([]);
  const [stats, setStats] = useState<PublishingStats>({
    total: 0,
    queued: 0,
    processing: 0,
    success: 0,
    failed: 0,
    cancelled: 0,
  });
  const [selectedStatus, setSelectedStatus] = useState<string>('all');
  const [isLoading, setIsLoading] = useState<boolean>(true);
  const [selectedJob, setSelectedJob] = useState<PublishingJob | null>(null);
  const [isDetailLoading, setIsDetailLoading] = useState<boolean>(false);
  const [retryingId, setRetryingId] = useState<string | null>(null);
  const [cancellingId, setCancellingId] = useState<string | null>(null);

  useEffect(() => {
    fetchStats();
    fetchJobs(selectedStatus);
  }, [selectedStatus]);

  const fetchStats = async () => {
    try {
      const res = await api.get('/publishing/stats');
      if (res.data.success) {
        setStats(res.data.data);
      }
    } catch (err) {
      console.error('Failed fetching publishing stats', err);
    }
  };

  const fetchJobs = async (status: string) => {
    setIsLoading(true);
    try {
      const url = status === 'all' ? '/publishing/jobs' : `/publishing/jobs?status=${status}`;
      const res = await api.get(url);
      if (res.data.success) {
        setJobs(res.data.data.data || res.data.data || []);
      }
    } catch (err) {
      console.error('Failed fetching publishing jobs', err);
    } finally {
      setIsLoading(false);
    }
  };

  const [confirmCancelJobId, setConfirmCancelJobId] = useState<string | null>(null);

  const handleOpenJobDetails = async (jobId: string) => {
    setIsDetailLoading(true);
    setSelectedJob(null);
    try {
      const res = await api.get(`/publishing/jobs/${jobId}`);
      if (res.data.success) {
        setSelectedJob(res.data.data);
      }
    } catch (err) {
      notify.error('Gagal mengambil detail log pekerjaan.');
    } finally {
      setIsDetailLoading(false);
    }
  };

  const handleRetryJob = async (jobId: string) => {
    setRetryingId(jobId);
    try {
      const res = await api.post(`/publishing/jobs/${jobId}/retry`);
      if (res.data.success) {
        notify.success('Job publikasi dijadwalkan ulang.');
        fetchStats();
        fetchJobs(selectedStatus);
        if (selectedJob && selectedJob.id === jobId) {
          handleOpenJobDetails(jobId);
        }
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menjadwalkan ulang job.');
    } finally {
      setRetryingId(null);
    }
  };

  const handleCancelJob = (jobId: string) => {
    setConfirmCancelJobId(jobId);
  };

  const executeCancelJob = async (jobId: string) => {
    setConfirmCancelJobId(null);
    setCancellingId(jobId);
    try {
      const res = await api.post(`/publishing/jobs/${jobId}/cancel`);
      if (res.data.success) {
        notify.success('Pekerjaan publikasi dibatalkan.');
        fetchStats();
        fetchJobs(selectedStatus);
        if (selectedJob && selectedJob.id === jobId) {
          setSelectedJob(res.data.data);
        }
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal membatalkan job.');
    } finally {
      setCancellingId(null);
    }
  };

  return (
    <div className="space-y-6 max-w-7xl mx-auto pb-12">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200">
        <div>
          <div className="flex items-center gap-2">
            <Activity className="w-6 h-6 text-brand-600" />
            <h1 className="text-2xl font-bold text-navy-900">Monitor Antrean Publikasi</h1>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Pantau status eksekusi antrean Redis per platform resmi, percobaan ulang otomatis, dan log transaksi API.
          </p>
        </div>

        <button
          onClick={() => {
            fetchStats();
            fetchJobs(selectedStatus);
          }}
          className="text-xs font-semibold flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-50 transition"
        >
          <RefreshCw className="w-4 h-4 text-slate-500" />
          Perbarui Data
        </button>
      </div>

      {/* Stats Cards */}
      <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
        <div className="bg-white p-4 rounded-2xl border border-slate-200 flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center font-bold">
            <Layers className="w-5 h-5" />
          </div>
          <div>
            <p className="text-xs text-slate-500">Total Pekerjaan</p>
            <h3 className="text-xl font-bold text-navy-900">{stats.total}</h3>
          </div>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200 flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
            <Clock className="w-5 h-5" />
          </div>
          <div>
            <p className="text-xs text-slate-500">Dalam Antrean</p>
            <h3 className="text-xl font-bold text-amber-700">{stats.queued}</h3>
          </div>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200 flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
            <RefreshCw className="w-5 h-5 animate-spin" />
          </div>
          <div>
            <p className="text-xs text-slate-500">Sedang Diproses</p>
            <h3 className="text-xl font-bold text-blue-700">{stats.processing}</h3>
          </div>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200 flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
            <CheckCircle2 className="w-5 h-5" />
          </div>
          <div>
            <p className="text-xs text-slate-500">Berhasil Terbit</p>
            <h3 className="text-xl font-bold text-emerald-700">{stats.success}</h3>
          </div>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200 flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-red-50 text-red-600 flex items-center justify-center font-bold">
            <AlertTriangle className="w-5 h-5" />
          </div>
          <div>
            <p className="text-xs text-slate-500">Gagal (DLQ)</p>
            <h3 className="text-xl font-bold text-red-700">{stats.failed}</h3>
          </div>
        </div>

        <div className="bg-white p-4 rounded-2xl border border-slate-200 flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center font-bold">
            <XCircle className="w-5 h-5" />
          </div>
          <div>
            <p className="text-xs text-slate-500">Dibatalkan</p>
            <h3 className="text-xl font-bold text-slate-700">{stats.cancelled}</h3>
          </div>
        </div>
      </div>

      {/* Filter Tabs */}
      <div className="flex items-center gap-2 border-b border-slate-200 pb-2 overflow-x-auto">
        {[
          { key: 'all', label: 'Semua Status' },
          { key: 'queued', label: 'Dalam Antrean' },
          { key: 'processing', label: 'Sedang Proses' },
          { key: 'success', label: 'Berhasil' },
          { key: 'failed', label: 'Gagal / Perlu Retry' },
          { key: 'cancelled', label: 'Dibatalkan' },
        ].map((tab) => (
          <button
            key={tab.key}
            onClick={() => setSelectedStatus(tab.key)}
            className={`text-xs font-semibold px-4 py-2 rounded-xl transition shrink-0 ${
              selectedStatus === tab.key
                ? 'bg-navy-900 text-white'
                : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* Jobs List Table */}
      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        {isLoading ? (
          <div className="p-12 text-center">
            <RefreshCw className="w-8 h-8 text-brand-500 animate-spin mx-auto mb-3" />
            <p className="text-sm text-slate-500">Memuat status antrean pekerjaan...</p>
          </div>
        ) : jobs.length === 0 ? (
          <div className="p-12 text-center text-slate-500">
            <FileText className="w-10 h-10 mx-auto mb-3 text-slate-300" />
            <h4 className="text-sm font-bold text-navy-900">Tidak Ada Pekerjaan Publikasi</h4>
            <p className="text-xs mt-1">Belum ada antrean publikasi dengan status yang dipilih.</p>
          </div>
        ) : (
          <div className="divide-y divide-slate-100">
            {jobs.map((job) => {
              const platform = job.social_account?.platform;
              const isRetrying = retryingId === job.id;
              const isCancelling = cancellingId === job.id;

              return (
                <div
                  key={job.id}
                  className="p-4 sm:p-5 hover:bg-slate-50/80 transition flex flex-col md:flex-row md:items-center justify-between gap-4"
                >
                  <div className="flex items-start gap-4">
                    {/* Platform Badge Icon */}
                    <div className="w-11 h-11 rounded-xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-800 font-bold shrink-0 uppercase text-xs">
                      {platform?.code?.slice(0, 2) || 'SM'}
                    </div>

                    <div className="space-y-1">
                      <div className="flex items-center gap-2 flex-wrap">
                        <span className="text-xs font-bold text-navy-900">
                          {job.social_account?.account_name || 'Akun Media Sosial'}
                        </span>
                        <span className="text-[11px] font-mono text-slate-400 bg-slate-100 px-2 py-0.5 rounded">
                          {job.queue_name}
                        </span>
                        <span className="text-[11px] font-semibold text-slate-500">
                          Percobaan: {job.attempt_count}/5
                        </span>
                      </div>

                      <p className="text-xs text-slate-600 line-clamp-1 max-w-xl">
                        {job.post?.title ? `[${job.post.title}] ` : ''}
                        {job.post?.master_caption || job.post?.caption || 'Tanpa teks keterangan'}
                      </p>

                      {job.error_message && (
                        <p className="text-[11px] text-red-600 font-medium line-clamp-1 flex items-center gap-1">
                          <AlertTriangle className="w-3 h-3 shrink-0" />
                          {job.error_message}
                        </p>
                      )}

                      <div className="flex items-center gap-3 text-[11px] text-slate-400 pt-1">
                        <span>Dijadwalkan: {new Date(job.scheduled_at).toLocaleString('id-ID')}</span>
                        {job.completed_at && (
                          <span>Selesai: {new Date(job.completed_at).toLocaleString('id-ID')}</span>
                        )}
                      </div>
                    </div>
                  </div>

                  {/* Status & Actions */}
                  <div className="flex items-center gap-2 self-end md:self-center shrink-0">
                    <span className={`text-xs font-semibold px-2.5 py-1 rounded-full flex items-center gap-1.5 ${
                      job.status === 'success'
                        ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                        : job.status === 'processing'
                        ? 'bg-blue-50 text-blue-700 border border-blue-200'
                        : job.status === 'queued'
                        ? 'bg-amber-50 text-amber-700 border border-amber-200'
                        : job.status === 'failed'
                        ? 'bg-red-50 text-red-700 border border-red-200'
                        : 'bg-slate-100 text-slate-600'
                    }`}>
                      {job.status === 'success' && <CheckCircle2 className="w-3.5 h-3.5" />}
                      {job.status === 'processing' && <RefreshCw className="w-3.5 h-3.5 animate-spin" />}
                      {job.status === 'queued' && <Clock className="w-3.5 h-3.5" />}
                      {job.status === 'failed' && <XCircle className="w-3.5 h-3.5" />}
                      <span className="capitalize">{job.status}</span>
                    </span>

                    {/* Retry button for failed or cancelled jobs */}
                    {(job.status === 'failed' || job.status === 'cancelled') && (
                      <button
                        onClick={() => handleRetryJob(job.id)}
                        disabled={isRetrying}
                        className="text-xs font-semibold px-3 py-1.5 rounded-lg bg-red-50 text-red-700 hover:bg-red-100 border border-red-200 flex items-center gap-1 transition disabled:opacity-50"
                        title="Coba publikasikan ulang sekarang"
                      >
                        <RotateCcw className={`w-3.5 h-3.5 ${isRetrying ? 'animate-spin' : ''}`} />
                        Retry
                      </button>
                    )}

                    {/* Cancel button for queued jobs */}
                    {job.status === 'queued' && (
                      <button
                        onClick={() => handleCancelJob(job.id)}
                        disabled={isCancelling}
                        className="text-xs font-semibold px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition disabled:opacity-50"
                        title="Batalkan pekerjaan antrean"
                      >
                        Batal
                      </button>
                    )}

                    {/* View Details / Logs */}
                    <button
                      onClick={() => handleOpenJobDetails(job.id)}
                      className="p-1.5 rounded-lg text-slate-400 hover:text-navy-900 hover:bg-slate-100 transition"
                      title="Lihat Log Transaksi API"
                    >
                      <ChevronRight className="w-5 h-5" />
                    </button>
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </div>

      {/* Slide-out / Modal for Job Details & Error Logs */}
      {(selectedJob || isDetailLoading) && (
        <div className="fixed inset-0 z-50 bg-navy-900/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl p-6 max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-2xl border border-slate-200">
            {isDetailLoading ? (
              <div className="p-12 text-center">
                <RefreshCw className="w-8 h-8 text-brand-500 animate-spin mx-auto mb-3" />
                <p className="text-sm text-slate-500">Mengambil histori transaksi...</p>
              </div>
            ) : selectedJob ? (
              <div className="space-y-5">
                <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                  <div>
                    <span className="text-[11px] font-mono text-slate-400">
                      ID: {selectedJob.id}
                    </span>
                    <h3 className="text-lg font-bold text-navy-900">
                      Detail Transaksi Publikasi
                    </h3>
                  </div>
                  <button
                    onClick={() => setSelectedJob(null)}
                    className="text-slate-400 hover:text-slate-600 p-1"
                  >
                    <X className="w-5 h-5" />
                  </button>
                </div>

                {/* Job Metadata Cards */}
                <div className="grid grid-cols-2 gap-3 text-xs">
                  <div className="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span className="text-slate-400 block mb-0.5">Platform Target:</span>
                    <span className="font-bold text-navy-900">
                      {selectedJob.social_account?.platform?.name || 'Media Sosial'}
                    </span>
                  </div>
                  <div className="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span className="text-slate-400 block mb-0.5">Antrean Redis:</span>
                    <span className="font-mono font-bold text-navy-900">
                      {selectedJob.queue_name}
                    </span>
                  </div>
                  <div className="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span className="text-slate-400 block mb-0.5">Idempotency Key:</span>
                    <span className="font-mono text-[11px] text-slate-700 truncate block">
                      {selectedJob.idempotency_key}
                    </span>
                  </div>
                  <div className="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <span className="text-slate-400 block mb-0.5">Jumlah Percobaan:</span>
                    <span className="font-bold text-navy-900">
                      {selectedJob.attempt_count} kali (Maks 5)
                    </span>
                  </div>
                </div>

                {/* External Post URL if available */}
                {selectedJob.result?.external_post_url && (
                  <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between">
                    <div className="flex items-center gap-2 text-xs text-emerald-800 font-semibold">
                      <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                      <span>Postingan berhasil diterbitkan secara live!</span>
                    </div>
                    <a
                      href={selectedJob.result.external_post_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="text-xs font-bold text-emerald-700 hover:text-emerald-900 flex items-center gap-1"
                    >
                      Buka Tautan
                      <ExternalLink className="w-3.5 h-3.5" />
                    </a>
                  </div>
                )}

                {/* Audit Logs Stream */}
                <div>
                  <h4 className="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2 flex items-center gap-1.5">
                    <Info className="w-4 h-4" />
                    Histori Eksekusi Worker & Log API
                  </h4>

                  {selectedJob.logs && selectedJob.logs.length > 0 ? (
                    <div className="space-y-2">
                      {selectedJob.logs.map((log) => (
                        <div
                          key={log.id}
                          className={`p-3 rounded-xl border text-xs font-mono ${
                            log.level === 'error'
                              ? 'bg-red-50/60 border-red-200 text-red-900'
                              : log.level === 'warning'
                              ? 'bg-amber-50/60 border-amber-200 text-amber-900'
                              : 'bg-slate-50 border-slate-200 text-slate-800'
                          }`}
                        >
                          <div className="flex items-center justify-between text-[11px] text-slate-400 mb-1">
                            <span className="uppercase font-bold">{log.level}</span>
                            <span>{new Date(log.created_at).toLocaleTimeString('id-ID')}</span>
                          </div>
                          <p className="leading-relaxed font-sans">{log.message}</p>

                          {(log.raw_request_payload || log.raw_response_payload) && (
                            <details className="mt-2 text-[11px]">
                              <summary className="cursor-pointer text-slate-500 hover:text-slate-800">
                                Lihat Raw Request / Response
                              </summary>
                              <div className="space-y-2 mt-1">
                                {log.raw_request_payload && (
                                  <div>
                                    <span className="text-[10px] font-bold text-slate-500 uppercase">Request Payload</span>
                                    <pre className="p-2 mt-0.5 rounded bg-slate-900 text-slate-100 overflow-x-auto text-[10px]">
                                      {JSON.stringify(log.raw_request_payload, null, 2)}
                                    </pre>
                                  </div>
                                )}
                                {log.raw_response_payload && (
                                  <div>
                                    <span className="text-[10px] font-bold text-slate-500 uppercase">Response Payload</span>
                                    <pre className="p-2 mt-0.5 rounded bg-slate-900 text-slate-100 overflow-x-auto text-[10px]">
                                      {JSON.stringify(log.raw_response_payload, null, 2)}
                                    </pre>
                                  </div>
                                )}
                              </div>
                            </details>
                          )}
                        </div>
                      ))}
                    </div>
                  ) : (
                    <p className="text-xs text-slate-400 p-4 text-center bg-slate-50 rounded-xl">
                      Belum ada catatan log aktivitas untuk pekerjaan ini.
                    </p>
                  )}
                </div>

                <div className="pt-3 border-t border-slate-100 flex justify-end gap-2">
                  {(selectedJob.status === 'failed' || selectedJob.status === 'cancelled') && (
                    <button
                      onClick={() => handleRetryJob(selectedJob.id)}
                      disabled={retryingId === selectedJob.id}
                      className="text-xs font-bold px-4 py-2 rounded-xl bg-red-600 text-white hover:bg-red-700 transition flex items-center gap-1.5"
                    >
                      <RotateCcw className="w-3.5 h-3.5" />
                      Retry Sekarang
                    </button>
                  )}
                  <button
                    onClick={() => setSelectedJob(null)}
                    className="text-xs font-bold px-4 py-2 rounded-xl bg-navy-900 text-white hover:bg-brand-600 transition"
                  >
                    Tutup
                  </button>
                </div>
              </div>
            ) : null}
          </div>
        </div>
      )}

      <ConfirmDialog
        open={Boolean(confirmCancelJobId)}
        onClose={() => setConfirmCancelJobId(null)}
        onConfirm={() => confirmCancelJobId && executeCancelJob(confirmCancelJobId)}
        title="Batalkan Antrean Publikasi?"
        message="Apakah Anda yakin ingin membatalkan pekerjaan publikasi ini?"
        confirmLabel="Ya, Batalkan"
        danger
      />
    </div>
  );
};
