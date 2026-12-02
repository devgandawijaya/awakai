import React, { useEffect, useState } from 'react';
import {
  Scissors,
  UploadCloud,
  Link as LinkIcon,
  FolderOpen,
  Play,
  BookmarkPlus,
  RefreshCw,
  Edit3,
  Clock,
  Sparkles,
} from 'lucide-react';
import api from '../../services/api';
import { Button, Badge, Modal, EmptyState, notify } from '../../components/ui';

interface VideoClip {
  id: string;
  title: string;
  summary: string | null;
  hook_text: string | null;
  start_time_sec: number;
  end_time_sec: number;
  duration_sec: number;
  virality_score: number;
  aspect_ratio: string;
  subtitle_srt: string | null;
  file_url: string | null;
  thumbnail_url: string | null;
  saved_media_asset_id: string | null;
  status: string;
}

interface VideoClipJob {
  id: string;
  source_type: string;
  source_filename: string | null;
  source_url: string | null;
  status: string;
  progress_pct: number;
  clip_count_target: number;
  aspect_ratio: string;
  transcript_text: string | null;
  logs: Array<{ at: string; level: string; message: string }>;
  error_message: string | null;
  created_at: string;
  clips: VideoClip[];
}

export const VideoClipperView: React.FC = () => {
  const [jobs, setJobs] = useState<VideoClipJob[]>([]);
  const [brands, setBrands] = useState<Array<{ id: string; name: string }>>([]);
  const [mediaVideos, setMediaVideos] = useState<Array<{ id: string; original_filename: string }>>([]);
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);

  // Form state
  const [sourceType, setSourceType] = useState<'upload' | 'authorized_url' | 'media_library'>('upload');
  const [brandId, setBrandId] = useState('');
  const [videoFile, setVideoFile] = useState<File | null>(null);
  const [sourceUrl, setSourceUrl] = useState('');
  const [sourceMediaId, setSourceMediaId] = useState('');
  const [clipCount, setClipCount] = useState(3);
  const [minDur, setMinDur] = useState(15);
  const [maxDur, setMaxDur] = useState(60);
  const [aspectRatio, setAspectRatio] = useState<'9:16' | '1:1' | '16:9'>('9:16');
  const [subtitlesEnabled, setSubtitlesEnabled] = useState(true);

  // Clip Editor Modal
  const [editingClip, setEditingClip] = useState<VideoClip | null>(null);
  const [editTitle, setEditTitle] = useState('');
  const [editStart, setEditStart] = useState(0);
  const [editEnd, setEditEnd] = useState(30);
  const [editSrt, setEditSrt] = useState('');
  const [savingClip, setSavingClip] = useState(false);

  const loadData = async () => {
    setLoading(true);
    try {
      const [jobsRes, brandsRes, mediaRes] = await Promise.all([
        api.get('/video-clipper/jobs'),
        api.get('/brands'),
        api.get('/media/assets'),
      ]);
      if (jobsRes.data.success) setJobs(jobsRes.data.data || []);
      if (brandsRes.data.success) {
        setBrands(brandsRes.data.data || []);
        if (!brandId && brandsRes.data.data?.[0]?.id) setBrandId(brandsRes.data.data[0].id);
      }
      if (mediaRes.data.success) {
        const assets = Array.isArray(mediaRes.data.data) ? mediaRes.data.data : (mediaRes.data.data?.data || []);
        setMediaVideos(assets.filter((a: any) => a.mime_type?.startsWith('video/')));
      }
    } catch {
      notify.error('Gagal memuat daftar job AI Video Clipper.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadData();
  }, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    try {
      if (sourceType === 'upload') {
        if (!videoFile) {
          notify.warning('Pilih file video MP4/MOV terlebih dahulu.');
          setSubmitting(false);
          return;
        }
        const fd = new FormData();
        fd.append('source_type', 'upload');
        if (brandId) fd.append('brand_id', brandId);
        fd.append('video', videoFile);
        fd.append('clip_count_target', String(clipCount));
        fd.append('min_duration_sec', String(minDur));
        fd.append('max_duration_sec', String(maxDur));
        fd.append('aspect_ratio', aspectRatio);
        fd.append('subtitle_style[enabled]', subtitlesEnabled ? '1' : '0');
        await api.post('/video-clipper/jobs', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
      } else {
        await api.post('/video-clipper/jobs', {
          source_type: sourceType,
          brand_id: brandId || null,
          source_url: sourceType === 'authorized_url' ? sourceUrl : null,
          source_media_id: sourceType === 'media_library' ? sourceMediaId : null,
          clip_count_target: clipCount,
          min_duration_sec: minDur,
          max_duration_sec: maxDur,
          aspect_ratio: aspectRatio,
          subtitle_style: { enabled: subtitlesEnabled, font_size: 22 },
        });
      }
      notify.success('Video masuk antrean pemrosesan asinkron FFmpeg.');
      setVideoFile(null);
      setSourceUrl('');
      await loadData();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal memulai job video clipper.');
    } finally {
      setSubmitting(false);
    }
  };

  const openEditClip = (clip: VideoClip) => {
    setEditingClip(clip);
    setEditTitle(clip.title);
    setEditStart(clip.start_time_sec);
    setEditEnd(clip.end_time_sec);
    setEditSrt(clip.subtitle_srt || '');
  };

  const handleSaveClipEdit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingClip) return;
    setSavingClip(true);
    try {
      await api.put(`/video-clipper/clips/${editingClip.id}`, {
        title: editTitle,
        start_time_sec: editStart,
        end_time_sec: editEnd,
        subtitle_srt: editSrt,
      });
      notify.success('Klip berhasil diperbarui.');
      setEditingClip(null);
      await loadData();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal memperbarui klip.');
    } finally {
      setSavingClip(false);
    }
  };

  const handleSaveToLibrary = async (clipId: string) => {
    try {
      await api.post(`/video-clipper/clips/${clipId}/save-to-library`);
      notify.success('Klip disimpan ke Pustaka Media dan siap dijadwalkan.');
      await loadData();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menyimpan klip ke Pustaka Media.');
    }
  };

  return (
    <div className="space-y-6">
      <div className="bg-white border border-slate-200 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-2xl font-extrabold text-slate-900">AI Video Clipper (FFmpeg Async Pipeline)</h1>
            <Badge tone="green">9:16 + Subtitles</Badge>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Unggah video panjang atau impor URL terizin untuk transkripsi, deteksi highlight AI, reframing vertikal 9:16, dan burn-in subtitle di background worker.
          </p>
        </div>
        <Button variant="outline" onClick={loadData} icon={<RefreshCw className="w-4 h-4" />}>
          Refresh Progres
        </Button>
      </div>

      {/* Job Creation Form */}
      <form onSubmit={handleSubmit} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-5 shadow-sm">
        <div className="flex flex-wrap gap-2">
          {[
            { id: 'upload', label: 'Upload Video Lokal', icon: UploadCloud },
            { id: 'authorized_url', label: 'Import URL Terizin', icon: LinkIcon },
            { id: 'media_library', label: 'Pilih dari Media Library', icon: FolderOpen },
          ].map((opt) => {
            const Icon = opt.icon;
            const active = sourceType === opt.id;
            return (
              <button
                key={opt.id}
                type="button"
                onClick={() => setSourceType(opt.id as any)}
                className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border transition-colors ${
                  active ? 'bg-brand-600 text-white border-brand-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-brand-50'
                }`}
              >
                <Icon className="w-4 h-4" />
                <span>{opt.label}</span>
              </button>
            );
          })}
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {sourceType === 'upload' && (
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">File Video (MP4/MOV/WEBM, maks 200MB)</label>
              <input
                type="file"
                accept="video/*"
                onChange={(e) => setVideoFile(e.target.files?.[0] || null)}
                className="w-full text-xs border border-slate-300 rounded-xl p-2 bg-slate-50"
              />
            </div>
          )}
          {sourceType === 'authorized_url' && (
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">URL Video Publik / Terizin (Direct MP4/MOV)</label>
              <input
                type="url"
                required
                value={sourceUrl}
                onChange={(e) => setSourceUrl(e.target.value)}
                placeholder="https://cdn.perusahaan.com/webinar.mp4"
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          )}
          {sourceType === 'media_library' && (
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Video di Pustaka Media</label>
              <select
                required
                value={sourceMediaId}
                onChange={(e) => setSourceMediaId(e.target.value)}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              >
                <option value="">-- Pilih Video --</option>
                {mediaVideos.map((m) => (
                  <option key={m.id} value={m.id}>{m.original_filename}</option>
                ))}
              </select>
            </div>
          )}
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Brand Terkait</label>
            <select
              value={brandId}
              onChange={(e) => setBrandId(e.target.value)}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            >
              <option value="">Tanpa Brand Spesifik</option>
              {brands.map((b) => (
                <option key={b.id} value={b.id}>{b.name}</option>
              ))}
            </select>
          </div>
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Target Jumlah Klip</label>
            <input type="number" min={1} max={8} value={clipCount} onChange={(e) => setClipCount(Number(e.target.value))} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Durasi Min (detik)</label>
            <input type="number" min={10} max={60} value={minDur} onChange={(e) => setMinDur(Number(e.target.value))} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Durasi Maks (detik)</label>
            <input type="number" min={15} max={120} value={maxDur} onChange={(e) => setMaxDur(Number(e.target.value))} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Rasio Layar</label>
            <select value={aspectRatio} onChange={(e) => setAspectRatio(e.target.value as any)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
              <option value="9:16">9:16 Vertikal (Reels / TikTok / Shorts)</option>
              <option value="1:1">1:1 Square (Feed)</option>
              <option value="16:9">16:9 Landscape</option>
            </select>
          </div>
        </div>

        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2">
          <label className="flex items-center gap-2 text-xs font-semibold text-slate-700">
            <input type="checkbox" checked={subtitlesEnabled} onChange={(e) => setSubtitlesEnabled(e.target.checked)} className="rounded text-brand-600" />
            <span>Buat & burn-in subtitle otomatis pada klip</span>
          </label>
          <Button type="submit" loading={submitting} icon={<Scissors className="w-4 h-4" />}>
            Proses Video Clipper Asinkron
          </Button>
        </div>
      </form>

      {/* Job History & Output Clips */}
      {loading ? (
        <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">Memuat riwayat pemrosesan video...</div>
      ) : jobs.length === 0 ? (
        <EmptyState
          icon={<Scissors className="w-6 h-6" />}
          title="Belum Ada Job Video Clipper"
          description="Unggah video webinar, podcast, atau demo produk untuk dipotong otomatis menjadi beberapa klip vertikal siap tayang."
        />
      ) : (
        <div className="space-y-4">
          {jobs.map((job) => (
            <div key={job.id} className="bg-white border border-slate-200 rounded-2xl p-5 space-y-4 shadow-sm">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                  <div className="flex items-center gap-2">
                    <h3 className="text-base font-bold text-slate-900">{job.source_filename || job.source_url || 'Video Source'}</h3>
                    <Badge tone={job.status === 'completed' ? 'green' : job.status === 'failed' ? 'rose' : 'amber'}>
                      {job.status} ({job.progress_pct}%)
                    </Badge>
                  </div>
                  <p className="text-xs text-slate-500 mt-0.5">
                    Rasio: {job.aspect_ratio} • Target: {job.clip_count_target} klip • Dibuat: {new Date(job.created_at).toLocaleString('id-ID')}
                  </p>
                </div>
                <div className="w-full sm:w-48 bg-slate-100 rounded-full h-2 overflow-hidden">
                  <div className="bg-brand-600 h-2 transition-all" style={{ width: `${job.progress_pct}%` }} />
                </div>
              </div>

              {job.error_message && (
                <div className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-xl p-3">{job.error_message}</div>
              )}

              {job.clips && job.clips.length > 0 && (
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
                  {job.clips.map((clip) => (
                    <div key={clip.id} className="border border-slate-200 rounded-xl p-4 bg-slate-50/70 flex flex-col justify-between space-y-3">
                      <div>
                        <div className="flex items-center justify-between gap-2">
                          <span className="text-xs font-bold text-slate-900 line-clamp-1">{clip.title}</span>
                          <span className="inline-flex items-center gap-1 text-[11px] font-bold text-brand-700 bg-brand-50 px-2 py-0.5 rounded-full border border-brand-200">
                            <Sparkles className="w-3 h-3" /> {Math.round(clip.virality_score)}
                          </span>
                        </div>
                        <div className="flex items-center gap-2 text-[11px] text-slate-500 mt-1">
                          <Clock className="w-3 h-3" />
                          <span>{clip.start_time_sec}s - {clip.end_time_sec}s ({clip.duration_sec}s)</span>
                        </div>
                        {clip.summary && <p className="text-xs text-slate-600 mt-2 line-clamp-2">{clip.summary}</p>}
                        {clip.file_url && (
                          <video src={clip.file_url} controls className="w-full rounded-lg mt-3 max-h-48 bg-black" />
                        )}
                      </div>
                      <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                        <Button size="sm" variant="outline" onClick={() => openEditClip(clip)} icon={<Edit3 className="w-3.5 h-3.5" />}>
                          Edit & Subtitle
                        </Button>
                        <Button
                          size="sm"
                          variant={clip.saved_media_asset_id ? 'secondary' : 'primary'}
                          disabled={!!clip.saved_media_asset_id}
                          onClick={() => handleSaveToLibrary(clip.id)}
                          icon={<BookmarkPlus className="w-3.5 h-3.5" />}
                        >
                          {clip.saved_media_asset_id ? 'Tersimpan' : 'Simpan ke Library'}
                        </Button>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          ))}
        </div>
      )}

      <Modal open={!!editingClip} onClose={() => setEditingClip(null)} title="Edit Klip & Subtitle" maxWidthClass="max-w-xl">
        <form onSubmit={handleSaveClipEdit} className="space-y-4">
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Judul Klip</label>
            <input type="text" required value={editTitle} onChange={(e) => setEditTitle(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Mulai (detik)</label>
              <input type="number" step="0.1" min={0} value={editStart} onChange={(e) => setEditStart(Number(e.target.value))} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Selesai (detik)</label>
              <input type="number" step="0.1" min={1} value={editEnd} onChange={(e) => setEditEnd(Number(e.target.value))} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Subtitle (SRT)</label>
            <textarea rows={5} value={editSrt} onChange={(e) => setEditSrt(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono" />
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button variant="outline" onClick={() => setEditingClip(null)}>Batal</Button>
            <Button type="submit" loading={savingClip} icon={<Play className="w-4 h-4" />}>Simpan Perubahan</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
};
