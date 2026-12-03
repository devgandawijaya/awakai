import React, { useState, useEffect, useRef } from 'react';
import {
  Upload,
  Image as ImageIcon,
  Video,
  Search,
  FolderPlus,
  Loader2,
  Trash2,
  CheckCircle2,
  Copy
} from 'lucide-react';
import api from '../../services/api';
import { Button, ConfirmDialog, Modal } from '../../components/ui';

export const MediaLibraryView: React.FC = () => {
  const [assets, setAssets] = useState<any[]>([]);
  const [folders, setFolders] = useState<any[]>([]);
  const [activeType, setActiveType] = useState<'all' | 'image' | 'video'>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedFolder, setSelectedFolder] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [isUploading, setIsUploading] = useState(false);
  const [uploadFeedback, setUploadFeedback] = useState<string | null>(null);
  const [confirmDeleteMediaId, setConfirmDeleteMediaId] = useState<string | null>(null);
  const [folderModalOpen, setFolderModalOpen] = useState(false);
  const [newFolderName, setNewFolderName] = useState('');

  const fileInputRef = useRef<HTMLInputElement>(null);

  const fetchAssets = async () => {
    try {
      const params: any = {};
      if (activeType !== 'all') params.type = activeType;
      if (searchQuery) params.search = searchQuery;
      if (selectedFolder) params.folder_id = selectedFolder;

      const res = await api.get('/media/assets', { params });
      if (res.data.success) {
        setAssets(res.data.data);
      }
    } catch (err) {
      console.error('Gagal mengambil aset media:', err);
    } finally {
      setIsLoading(false);
    }
  };

  const fetchFolders = async () => {
    try {
      const res = await api.get('/media/folders');
      if (res.data.success) {
        setFolders(res.data.data);
      }
    } catch (err) {
      console.error('Gagal mengambil folder:', err);
    }
  };

  useEffect(() => {
    const timer = setTimeout(() => {
      fetchAssets();
    }, 300);
    return () => clearTimeout(timer);
  }, [activeType, selectedFolder, searchQuery]);

  useEffect(() => {
    fetchFolders();
  }, []);

  const handleFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    setIsUploading(true);
    setUploadFeedback(null);

    const formData = new FormData();
    formData.append('file', file);
    if (selectedFolder) {
      formData.append('folder_id', selectedFolder);
    }

    try {
      const res = await api.post('/media/upload', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      if (res.data.success) {
        setUploadFeedback(res.data.message);
        fetchAssets();
        fetchFolders();
      }
    } catch (err: any) {
      setUploadFeedback(err.response?.data?.message || 'Gagal mengunggah media.');
    } finally {
      setIsUploading(false);
      if (fileInputRef.current) fileInputRef.current.value = '';
    }
  };

  const handleDelete = (id: string) => {
    setConfirmDeleteMediaId(id);
  };

  const executeDeleteMedia = async (id: string) => {
    setConfirmDeleteMediaId(null);
    try {
      const res = await api.delete(`/media/${id}`);
      if (res.data.success) {
        setUploadFeedback(res.data.message || 'Aset media berhasil dihapus.');
        fetchAssets();
        fetchFolders();
      }
    } catch (err: any) {
      setUploadFeedback(err.response?.data?.message || 'Gagal menghapus aset media.');
    }
  };

  const handleCreateFolder = () => {
    setNewFolderName('');
    setFolderModalOpen(true);
  };

  const submitCreateFolder = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newFolderName.trim()) return;
    try {
      const res = await api.post('/media/folders', { name: newFolderName.trim() });
      if (res.data.success) {
        setUploadFeedback(res.data.message || 'Folder berhasil dibuat.');
        setFolderModalOpen(false);
        fetchFolders();
      }
    } catch (err: any) {
      setUploadFeedback(err.response?.data?.message || 'Gagal membuat folder.');
    }
  };

  const formatBytes = (bytes: number) => {
    if (!bytes) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
  };

  return (
    <div className="space-y-6">
      {/* Header Bar */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
          <h2 className="text-xl font-extrabold text-navy-900 tracking-tight">Pustaka Aset & Media Pipeline</h2>
          <p className="text-xs text-slate-500 mt-1">
            Manajemen file video & gambar dengan kompresi FFmpeg, auto-thumbnail, dan penyimpanan S3/MinIO.
          </p>
        </div>

        <div className="flex items-center space-x-2">
          <button
            onClick={handleCreateFolder}
            className="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 transition-colors flex items-center space-x-1.5"
          >
            <FolderPlus className="w-4 h-4 text-slate-500" />
            <span>Folder Baru</span>
          </button>

          <input
            type="file"
            ref={fileInputRef}
            onChange={handleFileUpload}
            accept="image/*,video/*"
            className="hidden"
          />

          <button
            onClick={() => fileInputRef.current?.click()}
            disabled={isUploading}
            className="px-4 py-2 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md shadow-brand-500/20 hover:opacity-95 transition-all flex items-center space-x-2 disabled:opacity-50"
          >
            {isUploading ? (
              <>
                <Loader2 className="w-4 h-4 animate-spin" />
                <span>Mengunggah...</span>
              </>
            ) : (
              <>
                <Upload className="w-4 h-4" />
                <span>Upload Media</span>
              </>
            )}
          </button>
        </div>
      </div>

      {uploadFeedback && (
        <div className="p-3.5 bg-brand-50 border border-brand-200 text-brand-800 rounded-xl text-xs flex items-center space-x-2">
          <CheckCircle2 className="w-4 h-4 text-brand-600 flex-shrink-0" />
          <span>{uploadFeedback}</span>
        </div>
      )}

      {/* Filter and Search Bar */}
      <div className="flex flex-col sm:flex-row items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200">
        <div className="flex items-center space-x-2 w-full sm:w-auto">
          <button
            onClick={() => setActiveType('all')}
            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition-colors ${
              activeType === 'all' ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            Semua Aset
          </button>
          <button
            onClick={() => setActiveType('image')}
            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition-colors flex items-center space-x-1 ${
              activeType === 'image' ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            <ImageIcon className="w-3.5 h-3.5" />
            <span>Gambar</span>
          </button>
          <button
            onClick={() => setActiveType('video')}
            className={`px-3 py-1.5 rounded-lg text-xs font-bold transition-colors flex items-center space-x-1 ${
              activeType === 'video' ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            <Video className="w-3.5 h-3.5" />
            <span>Video</span>
          </button>

          {folders.length > 0 && (
            <select
              value={selectedFolder || ''}
              onChange={(e) => setSelectedFolder(e.target.value || null)}
              className="px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs text-slate-700"
            >
              <option value="">Semua Folder</option>
              {folders.map((f) => (
                <option key={f.id} value={f.id}>
                  {f.name} ({f.assets_count || 0})
                </option>
              ))}
            </select>
          )}
        </div>

        <div className="relative w-full sm:w-72">
          <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            placeholder="Cari nama file media..."
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && fetchAssets()}
            className="w-full pl-9 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
          />
        </div>
      </div>

      {/* Media Grid */}
      {isLoading ? (
        <div className="py-20 text-center text-slate-400">
          <Loader2 className="w-8 h-8 animate-spin mx-auto mb-2 text-brand-500" />
          <span className="text-xs">Memuat pustaka media...</span>
        </div>
      ) : assets.length === 0 ? (
        <div className="py-20 text-center bg-white rounded-2xl border border-slate-200 p-8">
          <Upload className="w-12 h-12 text-slate-300 mx-auto mb-3" />
          <h4 className="text-sm font-bold text-slate-700">Pustaka Media Masih Kosong</h4>
          <p className="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
            Tarik & lepas file gambar (JPG, PNG) atau video (MP4) ke sini untuk dioptimasi secara otomatis.
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-4">
          {assets.map((asset) => {
            const isVid = asset.mime_type.startsWith('video/');
            return (
              <div
                key={asset.id}
                className="group bg-white rounded-xl border border-slate-200 overflow-hidden shadow-sm hover:shadow-md transition-all flex flex-col justify-between"
              >
                {/* Media Preview Box */}
                <div className="aspect-square bg-slate-100 relative overflow-hidden flex items-center justify-center">
                  {asset.thumbnail_url || (!isVid && asset.original_file_url) ? (
                    <img
                      src={asset.thumbnail_url || asset.original_file_url}
                      alt={asset.original_filename}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    />
                  ) : (
                    <div className="text-slate-400 flex flex-col items-center">
                      {isVid ? <Video className="w-8 h-8" /> : <ImageIcon className="w-8 h-8" />}
                    </div>
                  )}

                  {/* Video Badge */}
                  {isVid && (
                    <span className="absolute bottom-2 left-2 px-1.5 py-0.5 rounded bg-black/70 text-white font-mono text-[9px] flex items-center space-x-1">
                      <Video className="w-2.5 h-2.5 text-rose-400" />
                      <span>{asset.duration_seconds ? `${asset.duration_seconds}s` : 'Video'}</span>
                    </span>
                  )}

                  {/* Processing Status Badge */}
                  {asset.processing_status === 'processing' && (
                    <span className="absolute top-2 right-2 px-1.5 py-0.5 rounded bg-amber-500 text-white font-bold text-[9px] flex items-center space-x-1 animate-pulse">
                      <span>Proses...</span>
                    </span>
                  )}

                  {/* Hover Delete Action */}
                  <div className="absolute inset-0 bg-navy-950/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center space-x-2">
                    <button
                      onClick={() => handleDelete(asset.id)}
                      className="p-1.5 rounded-lg bg-rose-600 text-white hover:bg-rose-700 shadow"
                    >
                      <Trash2 className="w-3.5 h-3.5" />
                    </button>
                    <button
                      onClick={() => {
                        navigator.clipboard.writeText(asset.original_file_url);
                        setUploadFeedback('URL file disalin ke clipboard.');
                      }}
                      className="p-1.5 rounded-lg bg-white text-slate-800 hover:bg-slate-100 shadow"
                    >
                      <Copy className="w-3.5 h-3.5" />
                    </button>
                  </div>
                </div>

                {/* Metadata Footer */}
                <div className="p-2.5 border-t border-slate-100">
                  <div className="text-xs font-bold text-slate-800 truncate" title={asset.original_filename}>
                    {asset.original_filename}
                  </div>
                  <div className="flex items-center justify-between text-[10px] text-slate-400 mt-1">
                    <span>{formatBytes(asset.file_size_bytes)}</span>
                    <span className="uppercase">{asset.mime_type.split('/')[1]}</span>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}

      <ConfirmDialog
        open={Boolean(confirmDeleteMediaId)}
        onClose={() => setConfirmDeleteMediaId(null)}
        onConfirm={() => confirmDeleteMediaId && executeDeleteMedia(confirmDeleteMediaId)}
        title="Hapus Aset Media?"
        message="File media ini akan dihapus secara permanen dari object storage S3/MinIO."
        confirmLabel="Ya, Hapus"
        danger
      />

      <Modal
        open={folderModalOpen}
        onClose={() => setFolderModalOpen(false)}
        title="Buat Folder Media Baru"
        maxWidthClass="max-w-sm"
      >
        <form onSubmit={submitCreateFolder} className="space-y-4">
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Nama Folder</label>
            <input
              type="text"
              required
              autoFocus
              value={newFolderName}
              onChange={(e) => setNewFolderName(e.target.value)}
              placeholder="Misal: Kampanye Q4"
              className="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs"
            />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setFolderModalOpen(false)}>Batal</Button>
            <Button type="submit">Buat Folder</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
};
