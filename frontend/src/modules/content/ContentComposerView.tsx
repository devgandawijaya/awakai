import React, { useState, useEffect } from 'react';
import {
  Sparkles,
  Send,
  Image as ImageIcon,
  CheckCircle2,
  Instagram,
  Facebook,
  Youtube,
  Linkedin,
  MessageSquare,
  Heart,
  Bookmark,
  MoreHorizontal,
  FileText,
  Trash2,
  Wand2,
  Plus,
  History,
  Tag,
  RotateCcw
} from 'lucide-react';
import api from '../../services/api';
import { ConfirmDialog, Modal, notify } from '../../components/ui';
import { ComposerSeedDraft } from '../../types';

interface ContentComposerViewProps {
  initialPostId?: string | null;
  initialAiDraft?: ComposerSeedDraft | null;
  onClearSeed?: () => void;
}

export const ContentComposerView: React.FC<ContentComposerViewProps> = ({
  initialPostId,
  initialAiDraft,
  onClearSeed,
}) => {
  const [brands, setBrands] = useState<any[]>([]);
  const [selectedBrandId, setSelectedBrandId] = useState('');
  const [editingPostId, setEditingPostId] = useState<string | null>(null);
  const [savedPosts, setSavedPosts] = useState<any[]>([]);
  const [title, setTitle] = useState('');
  const [masterCaption, setMasterCaption] = useState('');
  const [masterHashtags, setMasterHashtags] = useState('#AwakAi, #SocialMedia');
  const [selectedPlatforms, setSelectedPlatforms] = useState<string[]>([
    'instagram',
    'facebook',
    'youtube',
    'tiktok',
    'linkedin',
    'telegram',
  ]);
  const [activeVariantTab, setActiveVariantTab] = useState<string>('master');
  const [activePreviewPlatform, setActivePreviewPlatform] = useState<string>('instagram');

  // Platform variants custom captions & hashtags
  const [variantCaptions, setVariantCaptions] = useState<Record<string, string>>({
    instagram: '',
    tiktok: '',
    linkedin: '',
    facebook: '',
    youtube: '',
    telegram: '',
    x: '',
    pinterest: '',
  });
  const [variantHashtags, setVariantHashtags] = useState<Record<string, string>>({
    instagram: '',
    tiktok: '',
    linkedin: '',
    facebook: '',
    youtube: '',
    telegram: '',
    x: '',
    pinterest: '',
  });
  const [firstComment, setFirstComment] = useState('');

  const [scheduledAt, setScheduledAt] = useState('');
  const [availableMedia, setAvailableMedia] = useState<any[]>([]);
  const [selectedMediaIds, setSelectedMediaIds] = useState<string[]>([]);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isGeneratingAi, setIsGeneratingAi] = useState(false);
  const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  // Content metadata: Categories, Tags, Templates, Format, Provenance & Version History
  const [contentFormat, setContentFormat] = useState<string>('post');
  const [categories, setCategories] = useState<Array<{ id: string; name: string }>>([]);
  const [selectedCategoryId, setSelectedCategoryId] = useState<string>('');
  const [newCategoryName, setNewCategoryName] = useState<string>('');
  const [tags, setTags] = useState<Array<{ id: string; name: string }>>([]);
  const [selectedTagIds, setSelectedTagIds] = useState<string[]>([]);
  const [newTagName, setNewTagName] = useState<string>('');
  const [templates, setTemplates] = useState<Array<{ id: string; title: string; template_body: string; default_hashtags?: string[] }>>([]);
  const [provenanceMetadata, setProvenanceMetadata] = useState<Record<string, any> | null>(null);
  const [versionsModalOpen, setVersionsModalOpen] = useState(false);
  const [postVersions, setPostVersions] = useState<any[]>([]);
  const [loadingVersions, setLoadingVersions] = useState(false);

  // Pinterest Board selection
  const [pinterestBoards, setPinterestBoards] = useState<Array<{ id: string; name: string }>>([]);
  const [selectedPinterestBoardId, setSelectedPinterestBoardId] = useState<string>('');

  // Confirm dialogs (replaces window.confirm)
  const [confirmDeletePostId, setConfirmDeletePostId] = useState<string | null>(null);
  const [confirmPublishModalOpen, setConfirmPublishModalOpen] = useState<boolean>(false);

  const toLocalDateTimeInput = (isoString: string) => {
    const d = new Date(isoString);
    if (Number.isNaN(d.getTime())) return isoString.slice(0, 16);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
  };

  const parseHashtagsInput = (raw: string) =>
    raw
      .split(/[\s,]+/)
      .map((h) => h.trim())
      .filter(Boolean)
      .map((h) => (h.startsWith('#') ? h : `#${h}`));

  const loadSavedPosts = async () => {
    try {
      const res = await api.get('/content/posts?per_page=10');
      if (res.data.success) {
        setSavedPosts(res.data.data?.data || res.data.data || []);
      }
    } catch {
      // Ignore
    }
  };

  const loadPostIntoEditor = (post: any) => {
    setEditingPostId(post.id);
    setSelectedBrandId(post.brand_id || selectedBrandId);
    setTitle(post.title || '');
    setMasterCaption(post.master_caption || '');
    setMasterHashtags(Array.isArray(post.master_hashtags) ? post.master_hashtags.join(', ') : '');
    setScheduledAt(post.scheduled_at ? toLocalDateTimeInput(post.scheduled_at) : '');
    setSelectedMediaIds((post.media_assets || []).map((m: any) => m.id));
    setContentFormat(post.content_format || 'post');
    setSelectedCategoryId(post.category_id || '');
    setSelectedTagIds((post.tags || []).map((t: any) => t.id));
    setProvenanceMetadata(post.provenance_metadata && Object.keys(post.provenance_metadata).length > 0 ? post.provenance_metadata : null);

    const nextVariantCaptions: Record<string, string> = {
      instagram: '',
      tiktok: '',
      linkedin: '',
      facebook: '',
      youtube: '',
      telegram: '',
      x: '',
      pinterest: '',
    };
    const nextVariantHashtags: Record<string, string> = {
      instagram: '',
      tiktok: '',
      linkedin: '',
      facebook: '',
      youtube: '',
      telegram: '',
      x: '',
      pinterest: '',
    };
    const nextPlatforms: string[] = [];
    let loadedFirstComment = '';
    (post.variants || []).forEach((v: any) => {
      const code = v.platform?.code;
      if (code) {
        nextPlatforms.push(code);
        nextVariantCaptions[code] = v.platform_caption || '';
        if (Array.isArray(v.platform_hashtags) && v.platform_hashtags.length > 0) {
          nextVariantHashtags[code] = v.platform_hashtags.join(', ');
        }
        if (code === 'instagram' && v.platform_specific_metadata?.first_comment) {
          loadedFirstComment = v.platform_specific_metadata.first_comment;
        }
      }
    });
    if (nextPlatforms.length > 0) {
      setSelectedPlatforms(nextPlatforms);
    }
    setVariantCaptions(nextVariantCaptions);
    setVariantHashtags(nextVariantHashtags);
    setFirstComment(loadedFirstComment);
    setFeedback({ type: 'success', message: `Memuat konten [${post.title || 'Draft'}] untuk diedit (status: ${post.status}).` });
  };

  useEffect(() => {
    api.get('/brands').then((res) => {
      if (res.data.success && res.data.data.length > 0) {
        setBrands(res.data.data);
        setSelectedBrandId((prev) => prev || res.data.data[0].id);
      }
    });

    api.get('/media/assets').then((res) => {
      if (res.data.success) {
        setAvailableMedia(res.data.data?.data || res.data.data || []);
      }
    });

    api.get('/content/categories').then((res) => {
      if (res.data.success) setCategories(res.data.data || []);
    }).catch(() => {});

    api.get('/content/tags').then((res) => {
      if (res.data.success) setTags(res.data.data || []);
    }).catch(() => {});

    api.get('/content/templates').then((res) => {
      if (res.data.success) setTemplates(res.data.data || []);
    }).catch(() => {});

    loadSavedPosts();
  }, []);

  useEffect(() => {
    if (!selectedBrandId || !selectedPlatforms.includes('pinterest')) return;
    api.get(`/social/accounts?brand_id=${selectedBrandId}`).then((res) => {
      const pinAcc = (res.data.data || []).find((a: any) => a.platform_code === 'pinterest' && a.connection_status === 'connected');
      if (pinAcc) {
        api.get(`/social/accounts/${pinAcc.id}/boards`).then((bRes) => {
          if (bRes.data.success && Array.isArray(bRes.data.data)) {
            setPinterestBoards(bRes.data.data);
          }
        }).catch(() => {});
      }
    }).catch(() => {});
  }, [selectedBrandId, selectedPlatforms]);

  useEffect(() => {
    if (initialPostId) {
      api.get(`/content/posts/${initialPostId}`).then((res) => {
        if (res.data.success && res.data.data) {
          loadPostIntoEditor(res.data.data);
          onClearSeed?.();
        }
      }).catch(() => {});
    }
  }, [initialPostId]);

  useEffect(() => {
    if (initialAiDraft) {
      if (initialAiDraft.brandId) setSelectedBrandId(initialAiDraft.brandId);
      if (initialAiDraft.title) setTitle(initialAiDraft.title);
      if (initialAiDraft.masterCaption) setMasterCaption(initialAiDraft.masterCaption);
      if (initialAiDraft.masterHashtags) setMasterHashtags(initialAiDraft.masterHashtags);
      if (initialAiDraft.selectedPlatforms && initialAiDraft.selectedPlatforms.length > 0) {
        setSelectedPlatforms(initialAiDraft.selectedPlatforms);
      }
      if (initialAiDraft.variantCaptions) {
        setVariantCaptions((prev) => ({ ...prev, ...initialAiDraft.variantCaptions }));
      }
      if (initialAiDraft.variantHashtags) {
        setVariantHashtags((prev) => ({ ...prev, ...initialAiDraft.variantHashtags }));
      }
      setEditingPostId(null);
      setFeedback({ type: 'success', message: 'Konten AI multi-platform berhasil dimuat ke editor! Silakan tinjau tiap tab varian atau langsung simpan/terbitkan.' });
      onClearSeed?.();
    }
  }, [initialAiDraft]);

  const handleAutoGenerateAllPlatforms = async () => {
    if (!selectedBrandId) {
      setFeedback({ type: 'error', message: 'Pilih brand terlebih dahulu.' });
      return;
    }
    const sourceText = masterCaption.trim() || title.trim();
    if (!sourceText || sourceText.length < 5) {
      setFeedback({ type: 'error', message: 'Masukkan minimal judul kampanye atau caption singkat (min. 5 karakter) agar AI dapat meracik untuk semua 6 sosmed.' });
      return;
    }

    setIsGeneratingAi(true);
    setFeedback(null);
    try {
      const res = await api.post('/ai/generate/repurpose', {
        brand_id: selectedBrandId,
        source_content: sourceText,
        language: 'id',
      });
      if (res.data.success) {
        const variants = res.data.data.variants || [];
        const nextCaptions: Record<string, string> = { ...variantCaptions };
        const nextHashtags: Record<string, string> = { ...variantHashtags };
        const platformsFound: string[] = [];
        const tagsSet = new Set<string>();

        variants.forEach((v: any) => {
          const code = (v.platform || '').toLowerCase();
          if (code) {
            platformsFound.push(code);
            nextCaptions[code] = v.caption || '';
            const normalized = (v.hashtags || []).map((h: string) => (h.startsWith('#') ? h : `#${h}`));
            if (normalized.length > 0) {
              nextHashtags[code] = normalized.join(', ');
            }
            normalized.forEach((tag: string) => tagsSet.add(tag));
          }
        });

        if (platformsFound.length > 0) {
          setSelectedPlatforms(platformsFound);
        }
        setVariantCaptions(nextCaptions);
        setVariantHashtags(nextHashtags);
        if (!masterCaption.trim() && variants[0]?.caption) {
          setMasterCaption(variants[0].caption);
        }
        if (tagsSet.size > 0) {
          setMasterHashtags(Array.from(tagsSet).join(', '));
        }
        setFeedback({ type: 'success', message: `AI berhasil meracik konten otomatis untuk ${variants.length} platform sosial media sekaligus!` });
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal meracik konten AI otomatis.' });
    } finally {
      setIsGeneratingAi(false);
    }
  };

  const resetEditor = () => {
    setEditingPostId(null);
    setTitle('');
    setMasterCaption('');
    setMasterHashtags('#AwakAi, #SocialMedia');
    setScheduledAt('');
    setSelectedMediaIds([]);
    setFirstComment('');
    setContentFormat('post');
    setSelectedCategoryId('');
    setSelectedTagIds([]);
    setProvenanceMetadata(null);
    setSelectedPinterestBoardId('');
    setVariantCaptions({
      instagram: '',
      tiktok: '',
      linkedin: '',
      facebook: '',
      youtube: '',
      telegram: '',
      x: '',
      pinterest: '',
    });
    setVariantHashtags({
      instagram: '',
      tiktok: '',
      linkedin: '',
      facebook: '',
      youtube: '',
      telegram: '',
      x: '',
      pinterest: '',
    });
    setFeedback(null);
  };

  const handleCreateCategory = async () => {
    if (!newCategoryName.trim()) return;
    try {
      const res = await api.post('/content/categories', { name: newCategoryName.trim() });
      if (res.data.success) {
        setCategories((prev) => [...prev, res.data.data]);
        setSelectedCategoryId(res.data.data.id);
        setNewCategoryName('');
        notify.success('Kategori konten ditambahkan.');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menambah kategori.');
    }
  };

  const handleCreateTag = async () => {
    if (!newTagName.trim()) return;
    try {
      const res = await api.post('/content/tags', { name: newTagName.trim() });
      if (res.data.success) {
        setTags((prev) => [...prev, res.data.data]);
        setSelectedTagIds((prev) => [...prev, res.data.data.id]);
        setNewTagName('');
        notify.success('Tag konten ditambahkan.');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menambah tag.');
    }
  };

  const handleSaveAsTemplate = async () => {
    if (!masterCaption.trim()) {
      notify.warning('Isi Master Caption terlebih dahulu sebelum menyimpan sebagai template.');
      return;
    }
    try {
      const res = await api.post('/content/templates', {
        brand_id: selectedBrandId || null,
        title: title.trim() || 'Template Konten',
        template_body: masterCaption,
        default_hashtags: parseHashtagsInput(masterHashtags),
      });
      if (res.data.success) {
        setTemplates((prev) => [res.data.data, ...prev]);
        notify.success('Template konten disimpan.');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menyimpan template.');
    }
  };

  const handleOpenVersions = async () => {
    if (!editingPostId) return;
    setVersionsModalOpen(true);
    setLoadingVersions(true);
    try {
      const res = await api.get(`/content/posts/${editingPostId}/versions`);
      if (res.data.success) {
        setPostVersions(res.data.data || []);
      }
    } catch {
      notify.error('Gagal memuat riwayat versi konten.');
    } finally {
      setLoadingVersions(false);
    }
  };

  const handleRestoreVersion = async (versionId: string) => {
    if (!editingPostId) return;
    try {
      const res = await api.post(`/content/posts/${editingPostId}/versions/${versionId}/restore`);
      if (res.data.success && res.data.data) {
        loadPostIntoEditor(res.data.data);
        setVersionsModalOpen(false);
        notify.success('Versi konten berhasil dipulihkan.');
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal memulihkan versi konten.');
    }
  };

  const togglePlatform = (code: string) => {
    if (selectedPlatforms.includes(code)) {
      setSelectedPlatforms(selectedPlatforms.filter((p) => p !== code));
    } else {
      setSelectedPlatforms([...selectedPlatforms, code]);
    }
  };

  const buildVariantsPayload = (hashtagsArr: string[]) =>
    selectedPlatforms.map((code) => {
      const customTags = variantHashtags[code]?.trim()
        ? parseHashtagsInput(variantHashtags[code])
        : hashtagsArr;
      const meta: Record<string, any> = {};
      if (code === 'instagram' && firstComment.trim()) {
        meta.first_comment = firstComment.trim();
      }
      if (code === 'pinterest' && selectedPinterestBoardId) {
        meta.board_id = selectedPinterestBoardId;
      }
      if (code === 'pinterest' && title.trim()) {
        meta.title = title.trim();
      }
      return {
        platform_code: code,
        caption: variantCaptions[code] || masterCaption,
        hashtags: customTags,
        specific_metadata: meta,
      };
    });

  const handleSavePost = async (actionStatus: 'draft' | 'pending_approval' | 'scheduled') => {
    if (!selectedBrandId) {
      setFeedback({ type: 'error', message: 'Pilih brand terlebih dahulu.' });
      return;
    }
    if (actionStatus === 'scheduled' && !scheduledAt) {
      setFeedback({ type: 'error', message: 'Pilih tanggal dan waktu penjadwalan terlebih dahulu.' });
      return;
    }

    setIsSubmitting(true);
    setFeedback(null);

    const hashtagsArr = parseHashtagsInput(masterHashtags);
    const variantsPayload = buildVariantsPayload(hashtagsArr);

    const payload = {
      brand_id: selectedBrandId,
      category_id: selectedCategoryId || null,
      tag_ids: selectedTagIds,
      content_format: contentFormat,
      title: title || 'Kampanye Konten Baru',
      master_caption: masterCaption,
      master_hashtags: hashtagsArr,
      status: actionStatus === 'pending_approval' ? 'draft' : actionStatus,
      scheduled_at: actionStatus === 'scheduled' ? new Date(scheduledAt).toISOString() : null,
      media_asset_ids: selectedMediaIds,
      variants: variantsPayload,
    };

    try {
      const res = editingPostId
        ? await api.put(`/content/posts/${editingPostId}`, payload)
        : await api.post('/content/posts', payload);

      if (res.data.success) {
        const savedId = res.data.data?.id || editingPostId;
        if (actionStatus === 'pending_approval' && savedId) {
          await api.post(`/content/posts/${savedId}/submit-approval`);
        }
        setEditingPostId(savedId);
        setFeedback({ type: 'success', message: `Konten berhasil disimpan dengan status: ${actionStatus.toUpperCase()}!` });
        loadSavedPosts();
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menyimpan konten.' });
    } finally {
      setIsSubmitting(false);
    }
  };

  const executeDeleteSavedPost = async (postId: string) => {
    try {
      await api.delete(`/content/posts/${postId}`);
      if (editingPostId === postId) resetEditor();
      loadSavedPosts();
      notify.success('Konten berhasil dihapus.');
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal menghapus konten.' });
    } finally {
      setConfirmDeletePostId(null);
    }
  };

  const handlePublishNow = () => {
    if (!selectedBrandId) {
      setFeedback({ type: 'error', message: 'Pilih brand terlebih dahulu.' });
      return;
    }
    if (selectedPlatforms.length === 0) {
      setFeedback({ type: 'error', message: 'Pilih minimal satu target platform sebelum menerbitkan.' });
      return;
    }
    setConfirmPublishModalOpen(true);
  };

  const executePublishNow = async () => {
    setConfirmPublishModalOpen(false);
    setIsSubmitting(true);
    setFeedback(null);

    try {
      const accRes = await api.get(`/social/accounts?brand_id=${selectedBrandId}`);
      const connectedAccounts = (accRes.data.data || []).filter((a: any) => a.connection_status === 'connected');

      if (connectedAccounts.length === 0) {
        setFeedback({ type: 'error', message: 'Tidak ditemukan akun media sosial terhubung untuk Brand ini. Hubungkan akun di menu Akun Terhubung terlebih dahulu.' });
        setIsSubmitting(false);
        return;
      }

      const matchingAccounts = connectedAccounts.filter((a: any) => selectedPlatforms.includes(a.platform_code));
      if (matchingAccounts.length === 0) {
        setFeedback({
          type: 'error',
          message: `Belum ada akun terhubung untuk platform yang dipilih (${selectedPlatforms.join(', ')}). Hubungkan akun di menu Integrasi Sosmed.`,
        });
        setIsSubmitting(false);
        return;
      }

      const targetAccountIds = matchingAccounts.map((a: any) => a.id);

      const hashtagsArr = parseHashtagsInput(masterHashtags);
      const variantsPayload = buildVariantsPayload(hashtagsArr);

      const postPayload = {
        brand_id: selectedBrandId,
        category_id: selectedCategoryId || null,
        tag_ids: selectedTagIds,
        content_format: contentFormat,
        title: title || 'Publikasi Instan',
        master_caption: masterCaption,
        master_hashtags: hashtagsArr,
        status: 'approved',
        scheduled_at: new Date().toISOString(),
        media_asset_ids: selectedMediaIds,
        variants: variantsPayload,
      };

      const postRes = editingPostId
        ? await api.put(`/content/posts/${editingPostId}`, postPayload)
        : await api.post('/content/posts', postPayload);

      const postId = postRes.data.data.id;

      const pubRes = await api.post('/publishing/publish-now', {
        post_id: postId,
        target_account_ids: targetAccountIds,
      });

      if (pubRes.data.success) {
        setEditingPostId(postId);
        setFeedback({
          type: 'success',
          message: `Konten berhasil dimasukkan ke antrean publikasi (${targetAccountIds.length} saluran)! Cek progres di menu Monitor Antrean.`,
        });
        loadSavedPosts();
      }
    } catch (err: any) {
      setFeedback({ type: 'error', message: err.response?.data?.message || 'Gagal mempublikasikan konten secara instan.' });
    } finally {
      setIsSubmitting(false);
    }
  };

  const selectedMediaAssets = availableMedia.filter((m) => selectedMediaIds.includes(m.id));

  return (
    <div className="space-y-6 pb-12">
      {/* Draft & Revision Quick Switcher */}
      {savedPosts.length > 0 && (
        <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
          <div className="flex items-center justify-between mb-2.5">
            <span className="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
              <FileText className="w-4 h-4 text-brand-600" />
              <span>Konten Tersimpan &amp; Perlu Revisi ({savedPosts.length})</span>
            </span>
            <button
              type="button"
              onClick={resetEditor}
              className="text-[11px] font-bold text-brand-600 hover:underline flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" />
              <span>Buat Konten Baru</span>
            </button>
          </div>
          <div className="flex gap-2 overflow-x-auto pb-1">
            {savedPosts.map((p) => (
              <div
                key={p.id}
                className={`flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs shrink-0 ${
                  editingPostId === p.id ? 'border-brand-600 bg-brand-50 text-brand-800 font-bold' : 'border-slate-200 bg-slate-50 text-slate-700'
                }`}
              >
                <button type="button" onClick={() => loadPostIntoEditor(p)} className="text-left truncate max-w-[160px]">
                  {p.title || 'Draft'} <span className="text-[10px] opacity-75">({p.status})</span>
                </button>
                <button
                  type="button"
                  onClick={() => setConfirmDeletePostId(p.id)}
                  title="Hapus"
                  className="text-slate-400 hover:text-rose-600"
                >
                  <Trash2 className="w-3 h-3" />
                </button>
              </div>
            ))}
          </div>
        </div>
      )}

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Left Column: Composer Controls (7 Cols) */}
        <div className="lg:col-span-7 space-y-6">
          {/* Brand & Campaign Title Card */}
          <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
              <div className="w-full sm:w-1/2">
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Pilih Brand
                </label>
                <select
                  value={selectedBrandId}
                  onChange={(e) => setSelectedBrandId(e.target.value)}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold text-navy-900 focus:outline-none focus:ring-2 focus:ring-brand-500"
                >
                  {brands.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="w-full sm:w-1/2">
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Judul Internal Kampanye
                </label>
                <input
                  type="text"
                  placeholder="Misal: Promo Akhir Pekan 12.12"
                  value={title}
                  onChange={(e) => setTitle(e.target.value)}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                />
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
              <div className="flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  onClick={handleSaveAsTemplate}
                  className="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold flex items-center gap-1"
                >
                  <FileText className="w-3.5 h-3.5 text-brand-600" />
                  <span>Simpan Template</span>
                </button>
                {editingPostId && (
                  <button
                    type="button"
                    onClick={handleOpenVersions}
                    className="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold flex items-center gap-1"
                  >
                    <History className="w-3.5 h-3.5 text-brand-600" />
                    <span>Riwayat Versi</span>
                  </button>
                )}
                {provenanceMetadata && (
                  <span className="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold">
                    AI Provenance: {provenanceMetadata.provider || provenanceMetadata.source || 'AI'} {provenanceMetadata.model ? `(${provenanceMetadata.model})` : ''}
                  </span>
                )}
              </div>
              <button
                type="button"
                onClick={handleAutoGenerateAllPlatforms}
                disabled={isGeneratingAi}
                className="px-3.5 py-1.5 rounded-xl bg-brand-50 border border-brand-200 text-brand-700 hover:bg-brand-100 text-xs font-bold flex items-center gap-1.5 disabled:opacity-50"
              >
                <Wand2 className="w-3.5 h-3.5" />
                <span>{isGeneratingAi ? 'Meracik AI...' : 'Auto-Racik AI Semua Sosmed'}</span>
              </button>
            </div>

            {/* Format, Category, Tags & Templates Row */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-3 border-t border-slate-100">
              <div>
                <label className="block text-[11px] font-bold text-slate-600 uppercase mb-1">Format Konten</label>
                <select
                  value={contentFormat}
                  onChange={(e) => setContentFormat(e.target.value)}
                  className="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs"
                >
                  <option value="post">Post Standar</option>
                  <option value="carousel">Carousel Multi-Slide</option>
                  <option value="article">Artikel / Thread</option>
                  <option value="product_promo">Promosi Produk</option>
                  <option value="short_video">Video Pendek (Reels/Shorts)</option>
                </select>
              </div>

              <div>
                <label className="block text-[11px] font-bold text-slate-600 uppercase mb-1">Kategori</label>
                <div className="flex gap-1">
                  <select
                    value={selectedCategoryId}
                    onChange={(e) => setSelectedCategoryId(e.target.value)}
                    className="flex-1 px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs"
                  >
                    <option value="">-- Tanpa Kategori --</option>
                    {categories.map((c) => (
                      <option key={c.id} value={c.id}>{c.name}</option>
                    ))}
                  </select>
                  <input
                    type="text"
                    value={newCategoryName}
                    onChange={(e) => setNewCategoryName(e.target.value)}
                    onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); handleCreateCategory(); } }}
                    placeholder="+Baru"
                    className="w-16 px-2 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs"
                  />
                </div>
              </div>

              <div>
                <label className="block text-[11px] font-bold text-slate-600 uppercase mb-1">Gunakan Template</label>
                <select
                  value=""
                  onChange={(e) => {
                    const tpl = templates.find((t) => t.id === e.target.value);
                    if (tpl) {
                      setTitle((prev) => prev || tpl.title);
                      setMasterCaption(tpl.template_body);
                      if (Array.isArray(tpl.default_hashtags) && tpl.default_hashtags.length > 0) {
                        setMasterHashtags(tpl.default_hashtags.join(', '));
                      }
                      notify.info(`Template [${tpl.title}] diterapkan.`);
                    }
                  }}
                  className="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs"
                >
                  <option value="">-- Pilih Template ({templates.length}) --</option>
                  {templates.map((tpl) => (
                    <option key={tpl.id} value={tpl.id}>{tpl.title}</option>
                  ))}
                </select>
              </div>
            </div>

            {/* Tags Picker */}
            <div className="flex flex-wrap items-center gap-1.5 pt-2">
              <span className="text-[11px] font-bold text-slate-500 flex items-center gap-1 mr-1">
                <Tag className="w-3 h-3" /> Tags:
              </span>
              {tags.map((tg) => {
                const active = selectedTagIds.includes(tg.id);
                return (
                  <button
                    key={tg.id}
                    type="button"
                    onClick={() =>
                      setSelectedTagIds((prev) =>
                        active ? prev.filter((id) => id !== tg.id) : [...prev, tg.id]
                      )
                    }
                    className={`px-2 py-0.5 rounded-full text-[11px] font-semibold border ${
                      active ? 'bg-brand-600 text-white border-brand-600' : 'bg-slate-50 text-slate-600 border-slate-200'
                    }`}
                  >
                    {tg.name}
                  </button>
                );
              })}
              <div className="flex items-center gap-1 ml-1">
                <input
                  type="text"
                  value={newTagName}
                  onChange={(e) => setNewTagName(e.target.value)}
                  onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); handleCreateTag(); } }}
                  placeholder="Tambah tag..."
                  className="w-24 px-2 py-0.5 bg-slate-50 border border-slate-200 rounded-lg text-[11px]"
                />
                <button
                  type="button"
                  onClick={handleCreateTag}
                  className="px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-bold text-slate-700"
                >
                  +
                </button>
              </div>
            </div>

          {/* Platform Selector Buttons */}
          <div>
            <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">
              Platform Tujuan Publikasi
            </label>
            <div className="flex flex-wrap gap-2">
              {[
                { code: 'instagram', label: 'Instagram', icon: Instagram, color: 'text-pink-600' },
                { code: 'tiktok', label: 'TikTok', icon: Sparkles, color: 'text-black' },
                { code: 'linkedin', label: 'LinkedIn', icon: Linkedin, color: 'text-blue-700' },
                { code: 'youtube', label: 'YouTube', icon: Youtube, color: 'text-red-600' },
                { code: 'facebook', label: 'Facebook', icon: Facebook, color: 'text-blue-600' },
                { code: 'telegram', label: 'Telegram', icon: Send, color: 'text-sky-500' },
                { code: 'x', label: 'X', icon: MessageSquare, color: 'text-slate-900' },
                { code: 'pinterest', label: 'Pinterest', icon: Bookmark, color: 'text-rose-600' },
              ].map((plat) => {
                const Icon = plat.icon;
                const isSelected = selectedPlatforms.includes(plat.code);
                return (
                  <button
                    key={plat.code}
                    type="button"
                    onClick={() => togglePlatform(plat.code)}
                    className={`px-3 py-1.5 rounded-xl text-xs font-bold flex items-center space-x-1.5 border transition-all ${
                      isSelected
                        ? 'bg-brand-50 border-brand-500 text-brand-700 shadow-sm'
                        : 'bg-white border-slate-200 text-slate-500 hover:border-slate-300'
                    }`}
                  >
                    <Icon className={`w-3.5 h-3.5 ${plat.color}`} />
                    <span>{plat.label}</span>
                  </button>
                );
              })}
            </div>
          </div>
        </div>

        {/* Tab Selector: Master Content vs Platform Variants */}
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="flex border-b border-slate-200 bg-slate-50/50 px-4 pt-2 gap-2 overflow-x-auto">
            <button
              onClick={() => setActiveVariantTab('master')}
              className={`px-4 py-2.5 text-xs font-bold border-b-2 transition-all flex items-center space-x-1.5 ${
                activeVariantTab === 'master'
                  ? 'border-brand-600 text-brand-600 bg-white rounded-t-xl'
                  : 'border-transparent text-slate-500 hover:text-slate-800'
              }`}
            >
              <span>Master Caption</span>
            </button>
            {selectedPlatforms.map((code) => (
              <button
                key={code}
                onClick={() => setActiveVariantTab(code)}
                className={`px-4 py-2.5 text-xs font-bold border-b-2 capitalize transition-all flex items-center space-x-1.5 ${
                  activeVariantTab === code
                    ? 'border-brand-600 text-brand-600 bg-white rounded-t-xl'
                    : 'border-transparent text-slate-500 hover:text-slate-800'
                }`}
              >
                <span>Varian {code}</span>
              </button>
            ))}
          </div>

          <div className="p-6 space-y-4">
            {activeVariantTab === 'master' ? (
              <div>
                <div className="flex items-center justify-between mb-2">
                  <label className="text-xs font-bold text-slate-700 uppercase tracking-wider">
                    Pesan Teks / Caption Utama
                  </label>
                  <span className="text-[11px] text-slate-400 font-mono">
                    {masterCaption.length} karakter
                  </span>
                </div>
                <textarea
                  rows={6}
                  value={masterCaption}
                  onChange={(e) => setMasterCaption(e.target.value)}
                  placeholder="Tulis pesan konten Anda di sini..."
                  className="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                />

                <div className="mt-4">
                  <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                    Hashtags
                  </label>
                  <input
                    type="text"
                    value={masterHashtags}
                    onChange={(e) => setMasterHashtags(e.target.value)}
                    placeholder="#AwakAi, #SocialMedia, #Marketing"
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                  />
                </div>
              </div>
            ) : (
              <div>
                <div className="flex items-center justify-between mb-2">
                  <label className="text-xs font-bold text-slate-700 uppercase tracking-wider capitalize">
                    Kustomisasi Khusus {activeVariantTab}
                  </label>
                  <span className="text-[11px] text-brand-600 font-semibold">
                    Override Caption Master
                  </span>
                </div>
                <textarea
                  rows={6}
                  value={variantCaptions[activeVariantTab] || ''}
                  onChange={(e) =>
                    setVariantCaptions({
                      ...variantCaptions,
                      [activeVariantTab]: e.target.value,
                    })
                  }
                  placeholder={`Tulis caption khusus ${activeVariantTab} jika ingin berbeda dari master caption...`}
                  className="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                />

                <div className="mt-3">
                  <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                    Hashtags Khusus {activeVariantTab} (Opsional)
                  </label>
                  <input
                    type="text"
                    value={variantHashtags[activeVariantTab] || ''}
                    onChange={(e) =>
                      setVariantHashtags({
                        ...variantHashtags,
                        [activeVariantTab]: e.target.value,
                      })
                    }
                    placeholder="Kosongkan untuk memakai Hashtags Master"
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                  />
                </div>

                {activeVariantTab === 'instagram' && (
                  <div className="mt-3">
                    <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                      Komentar Pertama Otomatis (First Comment IG, Opsional)
                    </label>
                    <input
                      type="text"
                      value={firstComment}
                      onChange={(e) => setFirstComment(e.target.value)}
                      placeholder="Misal: Cek tautan produk resmi di bio kami!"
                      className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                    />
                  </div>
                )}

                {activeVariantTab === 'pinterest' && (
                  <div className="mt-3">
                    <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                      Target Pinterest Board
                    </label>
                    {pinterestBoards.length > 0 ? (
                      <select
                        value={selectedPinterestBoardId}
                        onChange={(e) => setSelectedPinterestBoardId(e.target.value)}
                        className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                      >
                        <option value="">-- Gunakan Default Board Akun --</option>
                        {pinterestBoards.map((b) => (
                          <option key={b.id} value={b.id}>{b.name}</option>
                        ))}
                      </select>
                    ) : (
                      <input
                        type="text"
                        value={selectedPinterestBoardId}
                        onChange={(e) => setSelectedPinterestBoardId(e.target.value)}
                        placeholder="Masukkan Pinterest Board ID (atau hubungkan akun Pinterest)"
                        className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                      />
                    )}
                  </div>
                )}
              </div>
            )}
          </div>
        </div>

        {/* Media Asset Picker from Library */}
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-3">
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center space-x-1.5">
              <ImageIcon className="w-4 h-4 text-brand-600" />
              <span>Lampiran Media ({selectedMediaIds.length} Terpilih)</span>
            </span>
            <span className="text-[11px] text-slate-400">Pilih dari pustaka aset Anda</span>
          </div>

          <div className="flex gap-3 overflow-x-auto py-2">
            {availableMedia.map((media) => {
              const isSelected = selectedMediaIds.includes(media.id);
              return (
                <div
                  key={media.id}
                  onClick={() => {
                    if (isSelected) {
                      setSelectedMediaIds(selectedMediaIds.filter((id) => id !== media.id));
                    } else {
                      setSelectedMediaIds([...selectedMediaIds, media.id]);
                    }
                  }}
                  className={`w-20 h-20 rounded-xl relative cursor-pointer border-2 overflow-hidden flex-shrink-0 transition-all bg-slate-100 ${
                    isSelected ? 'border-brand-600 ring-2 ring-brand-500/20' : 'border-slate-200 opacity-60 hover:opacity-100'
                  }`}
                >
                  {media.mime_type?.startsWith('video/') && !media.thumbnail_url ? (
                    <video
                      src={media.original_file_url}
                      muted
                      className="w-full h-full object-cover"
                    />
                  ) : (
                    <img
                      src={media.thumbnail_url || media.original_file_url}
                      alt={media.original_filename}
                      className="w-full h-full object-cover"
                    />
                  )}
                  {isSelected && (
                    <div className="absolute top-1 right-1 bg-brand-600 text-white rounded-full p-0.5">
                      <CheckCircle2 className="w-3 h-3" />
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        </div>

        {/* Action Buttons & Feedback */}
        {feedback && (
          <div
            className={`p-3.5 rounded-xl text-xs font-semibold flex items-center space-x-2 border ${
              feedback.type === 'error'
                ? 'bg-rose-50 border-rose-200 text-rose-800'
                : 'bg-emerald-50 border-emerald-200 text-emerald-800'
            }`}
          >
            <CheckCircle2 className={`w-4 h-4 shrink-0 ${feedback.type === 'error' ? 'text-rose-600' : 'text-emerald-600'}`} />
            <span>{feedback.message}</span>
          </div>
        )}

        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row items-center justify-between gap-4">
          <div className="flex items-center space-x-2 w-full sm:w-auto">
            <input
              type="datetime-local"
              value={scheduledAt}
              onChange={(e) => setScheduledAt(e.target.value)}
              className="px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
            />
          </div>

          <div className="flex items-center space-x-2 w-full sm:w-auto">
            <button
              onClick={() => handleSavePost('draft')}
              disabled={isSubmitting}
              className="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 text-xs font-bold hover:bg-slate-50 transition-colors"
            >
              Simpan Draft
            </button>
            <button
              onClick={() => handleSavePost('pending_approval')}
              disabled={isSubmitting}
              className="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl bg-amber-500 text-white text-xs font-bold hover:bg-amber-600 shadow-sm transition-colors"
            >
              Ajukan Approval
            </button>
            <button
              onClick={() => handleSavePost('scheduled')}
              disabled={isSubmitting || !scheduledAt}
              className="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl border border-brand-500 text-brand-600 hover:bg-brand-50 text-xs font-bold transition-colors disabled:opacity-50"
            >
              {isSubmitting ? 'Memproses...' : 'Jadwalkan'}
            </button>
            <button
              onClick={handlePublishNow}
              disabled={isSubmitting}
              className="flex-1 sm:flex-initial px-5 py-2.5 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md shadow-brand-500/20 hover:opacity-95 transition-opacity disabled:opacity-50 flex items-center justify-center gap-1.5"
            >
              <Send className="w-3.5 h-3.5" />
              <span>Terbitkan Sekarang</span>
            </button>
          </div>
        </div>
      </div>

      {/* Right Column: Live Social Media Preview (5 Cols) */}
      <div className="lg:col-span-5 space-y-4">
        <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-2">
          <span className="text-xs font-bold text-slate-600 uppercase tracking-wider block">
            Live Preview Platform (8 Sosmed)
          </span>
          <div className="flex flex-wrap items-center gap-1.5">
            {['instagram', 'facebook', 'youtube', 'tiktok', 'linkedin', 'telegram', 'x', 'pinterest'].map((plat) => (
              <button
                key={plat}
                onClick={() => setActivePreviewPlatform(plat)}
                className={`px-2.5 py-1 rounded-lg text-xs font-bold capitalize transition-colors ${
                  activePreviewPlatform === plat
                    ? 'bg-brand-600 text-white'
                    : 'text-slate-500 hover:bg-slate-100'
                }`}
              >
                {plat}
              </button>
            ))}
          </div>
        </div>

        {/* Simulated Social Preview Box */}
        {(() => {
          const selectedBrand = brands.find((b) => b.id === selectedBrandId);
          const brandName = selectedBrand?.name || 'Brand Terpilih';
          const brandSlug = selectedBrand?.slug || 'brand';
          const brandInitials = brandName.substring(0, 2).toUpperCase();
          const firstAsset = selectedMediaAssets[0];
          const isVideoAsset = Boolean(firstAsset?.mime_type?.startsWith('video/'));
          const activeHashtags = variantHashtags[activePreviewPlatform] || masterHashtags;

          const renderPreviewMedia = (className: string) => {
            if (!firstAsset) return null;
            if (isVideoAsset && !firstAsset.thumbnail_url) {
              return (
                <video
                  src={firstAsset.original_file_url}
                  controls
                  muted
                  className={className}
                />
              );
            }
            return (
              <img
                src={firstAsset.thumbnail_url || firstAsset.original_file_url}
                alt={firstAsset.original_filename || 'Preview'}
                className={className}
              />
            );
          };

          return (
            <div className="bg-white rounded-3xl border border-slate-300/80 shadow-lg overflow-hidden max-w-sm mx-auto">
              {/* Instagram Post Simulator */}
              {activePreviewPlatform === 'instagram' && (
                <div>
                  <div className="p-3 flex items-center justify-between border-b border-slate-100">
                    <div className="flex items-center space-x-2.5">
                      <div className="w-8 h-8 rounded-full bg-gradient-to-tr from-amber-500 to-pink-500 p-0.5">
                        <div className="w-full h-full rounded-full bg-white flex items-center justify-center text-[10px] font-bold">
                          {brandInitials}
                        </div>
                      </div>
                      <div>
                        <div className="text-xs font-bold text-slate-900 leading-tight">{brandSlug}</div>
                        <span className="text-[10px] text-slate-400">{brandName} • Pratinjau Feed</span>
                      </div>
                    </div>
                    <MoreHorizontal className="w-4 h-4 text-slate-500" />
                  </div>

                  <div className="aspect-square bg-slate-100 flex items-center justify-center overflow-hidden">
                    {firstAsset ? (
                      renderPreviewMedia('w-full h-full object-cover')
                    ) : (
                      <div className="text-center p-6 text-slate-400">
                        <ImageIcon className="w-12 h-12 mx-auto mb-2 text-slate-300" />
                        <span className="text-xs font-semibold">Pilih media dari pustaka</span>
                      </div>
                    )}
                  </div>

                  <div className="p-3">
                    <div className="flex items-center justify-between mb-2">
                      <div className="flex items-center space-x-3 text-slate-800">
                        <Heart className="w-5 h-5" />
                        <MessageSquare className="w-5 h-5" />
                        <Send className="w-5 h-5" />
                      </div>
                      <Bookmark className="w-5 h-5 text-slate-800" />
                    </div>
                    <div className="text-xs text-slate-800 leading-relaxed whitespace-pre-line">
                      <span className="font-bold mr-1.5">{brandSlug}</span>
                      {variantCaptions['instagram'] || masterCaption || 'Tulis caption pada editor di sebelah kiri...'}
                    </div>
                    {activeHashtags && (
                      <div className="text-xs text-brand-600 font-semibold mt-1">{activeHashtags}</div>
                    )}
                    {firstComment.trim() && (
                      <div className="text-[11px] text-slate-500 mt-1.5 pt-1.5 border-t border-slate-100">
                        <span className="font-bold text-slate-700 mr-1">{brandSlug}:</span>
                        {firstComment}
                      </div>
                    )}
                    <div className="text-[10px] text-slate-400 uppercase mt-2">
                      {scheduledAt ? `Dijadwalkan: ${new Date(scheduledAt).toLocaleString('id-ID')}` : 'Pratinjau Draf'}
                    </div>
                  </div>
                </div>
              )}

              {/* TikTok Post Simulator */}
              {activePreviewPlatform === 'tiktok' && (
                <div className="bg-black text-white aspect-[9/16] relative flex flex-col justify-between p-4 overflow-hidden rounded-3xl">
                  {firstAsset ? (
                    renderPreviewMedia('absolute inset-0 w-full h-full object-cover opacity-80')
                  ) : (
                    <div className="absolute inset-0 flex items-center justify-center text-slate-500 text-xs">
                      Pratinjau Video 9:16
                    </div>
                  )}
                  <div className="relative z-10 text-xs font-bold">TikTok Feed</div>
                  <div className="relative z-10 space-y-2">
                    <div className="font-bold text-sm">@{brandSlug}</div>
                    <p className="text-xs line-clamp-3 whitespace-pre-line">
                      {variantCaptions['tiktok'] || masterCaption || 'Caption postingan TikTok...'}
                    </p>
                    <div className="text-[11px] text-brand-300 font-semibold">{activeHashtags}</div>
                  </div>
                </div>
              )}

              {/* LinkedIn Post Simulator */}
              {activePreviewPlatform === 'linkedin' && (
                <div className="p-4 space-y-3 text-slate-900 text-xs">
                  <div className="flex items-center space-x-2">
                    <div className="w-10 h-10 rounded-md bg-blue-700 text-white font-bold flex items-center justify-center">
                      {brandInitials}
                    </div>
                    <div>
                      <div className="font-bold text-sm">{brandName}</div>
                      <div className="text-[10px] text-slate-400">Halaman Bisnis Resmi • Pratinjau</div>
                    </div>
                  </div>
                  <p className="leading-relaxed whitespace-pre-line">
                    {variantCaptions['linkedin'] || masterCaption || 'Pratinjau postingan resmi di LinkedIn...'}
                  </p>
                  <div className="text-brand-700 font-semibold">{activeHashtags}</div>
                  {firstAsset && (
                    <div className="rounded-lg overflow-hidden border border-slate-200 aspect-video">
                      {renderPreviewMedia('w-full h-full object-cover')}
                    </div>
                  )}
                </div>
              )}

              {/* Facebook Post Simulator */}
              {activePreviewPlatform === 'facebook' && (
                <div className="p-4 space-y-3 text-slate-900 text-xs">
                  <div className="flex items-center space-x-2">
                    <div className="w-9 h-9 rounded-full bg-blue-600 text-white font-bold flex items-center justify-center">
                      {brandInitials}
                    </div>
                    <div>
                      <div className="font-bold text-sm">{brandName}</div>
                      <div className="text-[10px] text-slate-400">Pratinjau Halaman • Publik</div>
                    </div>
                  </div>
                  <p className="leading-relaxed whitespace-pre-line">
                    {variantCaptions['facebook'] || masterCaption || 'Pratinjau postingan Facebook Page...'}
                  </p>
                  <div className="text-blue-600 font-semibold">{activeHashtags}</div>
                  {firstAsset && (
                    <div className="rounded-lg overflow-hidden border border-slate-200 aspect-video">
                      {renderPreviewMedia('w-full h-full object-cover')}
                    </div>
                  )}
                </div>
              )}

              {/* YouTube Post / Shorts Simulator */}
              {activePreviewPlatform === 'youtube' && (
                <div className="p-4 space-y-3 text-slate-900 text-xs">
                  <div className="rounded-xl overflow-hidden bg-slate-900 aspect-video flex items-center justify-center text-white relative">
                    {firstAsset ? (
                      renderPreviewMedia('w-full h-full object-cover opacity-85')
                    ) : (
                      <Youtube className="w-10 h-10 text-red-500" />
                    )}
                  </div>
                  <div className="font-bold text-sm text-navy-900">{title || 'Judul Video / YouTube Shorts'}</div>
                  <p className="leading-relaxed whitespace-pre-line text-slate-600">
                    {variantCaptions['youtube'] || masterCaption || 'Deskripsi video YouTube...'}
                  </p>
                  <div className="text-red-600 font-semibold">{activeHashtags}</div>
                </div>
              )}

              {/* Telegram Channel Simulator */}
              {activePreviewPlatform === 'telegram' && (
                <div className="p-4 bg-sky-50/70 space-y-2 text-slate-900 text-xs">
                  <div className="bg-white rounded-2xl p-3.5 border border-sky-100 shadow-sm space-y-2">
                    <div className="font-bold text-sky-700 text-[11px]">
                      📢 {brandName}
                    </div>
                    {firstAsset && (
                      <div className="rounded-xl overflow-hidden border border-slate-200 aspect-video">
                        {renderPreviewMedia('w-full h-full object-cover')}
                      </div>
                    )}
                    <p className="leading-relaxed whitespace-pre-line">
                      {variantCaptions['telegram'] || masterCaption || 'Pesan siaran Telegram...'}
                    </p>
                    <div className="text-sky-600 font-semibold">{activeHashtags}</div>
                  </div>
                </div>
              )}

              {/* X (Twitter) Simulator */}
              {activePreviewPlatform === 'x' && (
                <div className="p-4 bg-white space-y-3 text-slate-900 text-xs">
                  <div className="flex items-start gap-2.5">
                    <div className="w-9 h-9 rounded-full bg-slate-900 text-white font-bold flex items-center justify-center shrink-0">
                      {brandInitials}
                    </div>
                    <div className="flex-1 space-y-2">
                      <div className="font-bold text-slate-900">
                        {brandName} <span className="font-normal text-slate-500">@{brandSlug}</span>
                      </div>
                      <p className="leading-relaxed whitespace-pre-line">
                        {variantCaptions['x'] || masterCaption || 'Postingan singkat X (maks. 280 karakter)...'}
                      </p>
                      <div className="text-brand-600 font-semibold">{activeHashtags}</div>
                      {firstAsset && (
                        <div className="rounded-2xl overflow-hidden border border-slate-200 aspect-video">
                          {renderPreviewMedia('w-full h-full object-cover')}
                        </div>
                      )}
                    </div>
                  </div>
                </div>
              )}

              {/* Pinterest Pin Simulator */}
              {activePreviewPlatform === 'pinterest' && (
                <div className="p-4 bg-rose-50/40 space-y-2 text-slate-900 text-xs">
                  <div className="bg-white rounded-2xl overflow-hidden border border-slate-200 shadow-sm">
                    <div className="aspect-[2/3] bg-slate-100 flex items-center justify-center">
                      {firstAsset ? renderPreviewMedia('w-full h-full object-cover') : <span className="text-slate-400">Pin Visual (2:3)</span>}
                    </div>
                    <div className="p-3 space-y-1">
                      <div className="font-bold text-sm text-slate-900">{title || 'Judul Pin Pinterest'}</div>
                      <p className="text-slate-600 line-clamp-3">
                        {variantCaptions['pinterest'] || masterCaption || 'Deskripsi Pin SEO untuk Pinterest...'}
                      </p>
                      <div className="text-brand-700 font-semibold">{activeHashtags}</div>
                    </div>
                  </div>
                </div>
              )}
            </div>
          );
        })()}
      </div>
      </div>

      {/* Confirm Delete Post Dialog */}
      <ConfirmDialog
        open={Boolean(confirmDeletePostId)}
        onClose={() => setConfirmDeletePostId(null)}
        onConfirm={() => confirmDeletePostId && executeDeleteSavedPost(confirmDeletePostId)}
        title="Hapus Konten?"
        message="Draft atau postingan ini akan dihapus permanen dari workspace Anda."
        confirmLabel="Ya, Hapus"
        danger
      />

      {/* Confirm Publish Now Dialog */}
      <ConfirmDialog
        open={confirmPublishModalOpen}
        onClose={() => setConfirmPublishModalOpen(false)}
        onConfirm={executePublishNow}
        title="Terbitkan Konten Sekarang?"
        message="Konten ini akan langsung dikirim ke antrean publikasi pada semua akun media sosial resmi yang dipilih dan terhubung."
        confirmLabel="Ya, Terbitkan"
      />

      {/* Version History & Restore Modal */}
      <Modal
        open={versionsModalOpen}
        onClose={() => setVersionsModalOpen(false)}
        title="Riwayat Versi Konten"
        maxWidthClass="max-w-lg"
      >
        {loadingVersions ? (
          <p className="text-xs text-slate-500 py-6 text-center">Memuat riwayat versi...</p>
        ) : postVersions.length === 0 ? (
          <p className="text-xs text-slate-500 py-6 text-center">Belum ada snapshot versi sebelumnya untuk konten ini.</p>
        ) : (
          <div className="divide-y divide-slate-100 max-h-96 overflow-y-auto">
            {postVersions.map((ver: any) => (
              <div key={ver.id} className="py-3 flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <div className="text-xs font-bold text-navy-900">
                    Versi #{ver.version_number} &bull; {ver.title || 'Tanpa Judul'}
                  </div>
                  <p className="text-[11px] text-slate-600 line-clamp-2 mt-0.5">{ver.master_caption}</p>
                  <div className="text-[10px] text-slate-400 mt-1">
                    {ver.change_reason || 'Update'} &bull; {new Date(ver.created_at).toLocaleString('id-ID')}
                  </div>
                </div>
                <button
                  type="button"
                  onClick={() => handleRestoreVersion(ver.id)}
                  className="shrink-0 px-2.5 py-1 rounded-lg bg-brand-50 hover:bg-brand-100 text-brand-700 text-[11px] font-bold flex items-center gap-1"
                >
                  <RotateCcw className="w-3 h-3" />
                  <span>Pulihkan</span>
                </button>
              </div>
            ))}
          </div>
        )}
      </Modal>
    </div>
  );
};
