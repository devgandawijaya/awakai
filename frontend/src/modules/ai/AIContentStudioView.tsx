import React, { useState, useEffect } from 'react';
import {
  Sparkles,
  Copy,
  Check,
  RefreshCw,
  Coins,
  Video,
  Hash,
  Lightbulb,
  FileText,
  Share2,
  Wand2,
  Image as ImageIcon,
  Globe,
  UploadCloud,
  Link as LinkIcon,
  Clock,
  Flame,
  FileVideo
} from 'lucide-react';
import api from '../../services/api';
import { useWorkspaceStore } from '../../stores/workspaceStore';
import { ComposerSeedDraft } from '../../types';

interface Brand {
  id: string;
  name: string;
  brand_voice?: string;
}

interface AIModel {
  id: string;
  model_code: string;
  display_name: string;
  token_credit_ratio: number;
}

interface AIContentStudioViewProps {
  onSendToComposer?: (draft: ComposerSeedDraft) => void;
}

export const AIContentStudioView: React.FC<AIContentStudioViewProps> = ({ onSendToComposer }) => {
  const { quota, setQuota } = useWorkspaceStore();
  const [activeTab, setActiveTab] = useState<'caption' | 'hashtags' | 'ideas' | 'script' | 'repurpose' | 'rewrite' | 'image_prompt' | 'url_video'>('url_video');
  const [brands, setBrands] = useState<Brand[]>([]);
  const [selectedBrandId, setSelectedBrandId] = useState<string>('');
  const [models, setModels] = useState<AIModel[]>([]);
  const [selectedModel, setSelectedModel] = useState<string>('');
  const [creditBalance, setCreditBalance] = useState<number>(0);
  const [hasConnectedAi, setHasConnectedAi] = useState<boolean>(false);
  const [activeAiProvider, setActiveAiProvider] = useState<{ provider_name: string; label: string; default_model_code?: string } | null>(null);
  const [totalEstimatedCostUsd, setTotalEstimatedCostUsd] = useState<number>(0);
  const [isGenerating, setIsGenerating] = useState<boolean>(false);
  const [copiedIndex, setCopiedIndex] = useState<number | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  // URL & Video Auto Generator form state
  const [sourceMode, setSourceMode] = useState<'url' | 'video'>('url');
  const [sourceUrl, setSourceUrl] = useState('');
  const [videoFile, setVideoFile] = useState<File | null>(null);
  const [autoGenResult, setAutoGenResult] = useState<any>(null);

  // Caption Generator form state
  const [captionTopic, setCaptionTopic] = useState('');
  const [captionTone, setCaptionTone] = useState('Antusias, persuasif, dan bersahabat');
  const [captionPlatform, setCaptionPlatform] = useState('instagram');
  const [captionResults, setCaptionResults] = useState<any[]>([]);

  // Hashtag Generator form state
  const [hashtagTopic, setHashtagTopic] = useState('');
  const [hashtagPlatform, setHashtagPlatform] = useState('instagram');
  const [hashtagResults, setHashtagResults] = useState<any>(null);

  // Content Idea form state
  const [ideaTheme, setIdeaTheme] = useState('');
  const [ideaCount, setIdeaCount] = useState(5);
  const [ideaResults, setIdeaResults] = useState<any[]>([]);

  // Script Generator form state
  const [scriptCoreMessage, setScriptCoreMessage] = useState('');
  const [scriptDuration, setScriptDuration] = useState(30);
  const [scriptPlatform, setScriptPlatform] = useState('tiktok');
  const [scriptResult, setScriptResult] = useState<any>(null);

  // Repurpose form state
  const [repurposeSource, setRepurposeSource] = useState('');
  const [repurposeResults, setRepurposeResults] = useState<any[]>([]);

  // Rewrite / Tone & Translator form state
  const [rewriteSourceText, setRewriteSourceText] = useState('');
  const [rewriteTone, setRewriteTone] = useState('Profesional dan berwibawa');
  const [rewriteLanguage, setRewriteLanguage] = useState('id');
  const [rewriteResults, setRewriteResults] = useState<any[]>([]);

  // Image & Thumbnail prompt + real image generator state
  const [imageTopic, setImageTopic] = useState('');
  const [imagePlatform, setImagePlatform] = useState('instagram');
  const [imageStyle, setImageStyle] = useState('Modern 3D Minimalist');
  const [imageAspectRatio, setImageAspectRatio] = useState('1:1');
  const [imagePromptResults, setImagePromptResults] = useState<any[]>([]);
  const [generatedImages, setGeneratedImages] = useState<Record<number, { url: string; model: string; savedToMedia?: boolean }>>({});
  const [generatingImageIdx, setGeneratingImageIdx] = useState<number | null>(null);
  const [videoJobProgress, setVideoJobProgress] = useState<string | null>(null);

  useEffect(() => {
    fetchInitialData();
  }, []);

  const fetchInitialData = async () => {
    try {
      const [brandRes, modelRes, creditRes] = await Promise.all([
        api.get('/brands'),
        api.get('/ai/models'),
        api.get('/ai/credits'),
      ]);

      if (brandRes.data.success && brandRes.data.data.length > 0) {
        setBrands(brandRes.data.data);
        setSelectedBrandId(brandRes.data.data[0].id);
      }

      if (modelRes.data.success && modelRes.data.data.length > 0) {
        setModels(modelRes.data.data);
        const companyDefaultModel = modelRes.data.meta?.company_default_model;
        setSelectedModel(companyDefaultModel || modelRes.data.data[0].model_code);
      }

      if (creditRes.data.success) {
        const c = creditRes.data.data;
        setCreditBalance(c.credit_balance ?? 0);
        setHasConnectedAi(Boolean(c.has_connected_ai));
        setActiveAiProvider(c.active_provider || null);
        setTotalEstimatedCostUsd(Number(c.total_estimated_cost_usd ?? 0));
      }
    } catch (err) {
      console.error('Failed fetching AI initial data', err);
    }
  };

  const handleCopyText = (text: string, index: number) => {
    navigator.clipboard.writeText(text);
    setCopiedIndex(index);
    setTimeout(() => setCopiedIndex(null), 2000);
  };

  const handleSendPostsToComposer = (
    posts: Array<{ platform: string; hook?: string; caption: string; hashtags?: string[] }>,
    title?: string,
    fallbackSummary?: string,
    extraHashtags?: string[]
  ) => {
    if (!onSendToComposer) return;
    const variantCaptions: Record<string, string> = {};
    const variantHashtags: Record<string, string> = {};
    const selectedPlatforms: string[] = [];
    const collectedTags = new Set<string>(
      (extraHashtags || []).map((h) => (h.startsWith('#') ? h : `#${h}`))
    );

    posts.forEach((p) => {
      const code = (p.platform || '').toLowerCase();
      if (!code) return;
      if (!selectedPlatforms.includes(code)) {
        selectedPlatforms.push(code);
      }
      const text = [p.hook, p.caption].filter(Boolean).join('\n\n');
      variantCaptions[code] = text;
      const normalizedTags = (p.hashtags || []).map((h) => (h.startsWith('#') ? h : `#${h}`));
      if (normalizedTags.length > 0) {
        variantHashtags[code] = normalizedTags.join(', ');
      }
      normalizedTags.forEach((tag) => collectedTags.add(tag));
    });

    const firstCaption = posts[0]
      ? [posts[0].hook, posts[0].caption].filter(Boolean).join('\n\n')
      : (fallbackSummary || '');

    onSendToComposer({
      brandId: selectedBrandId,
      title: title || 'Kampanye AI Multi-Platform',
      masterCaption: fallbackSummary || firstCaption,
      masterHashtags: Array.from(collectedTags).join(', '),
      selectedPlatforms: selectedPlatforms.length > 0 ? selectedPlatforms : ['instagram', 'facebook', 'youtube', 'tiktok', 'linkedin', 'telegram', 'x', 'pinterest'],
      variantCaptions,
      variantHashtags,
    });
  };

  const syncCreditState = (remaining?: number, _unused?: boolean) => {
    if (typeof remaining === 'number') {
      setCreditBalance(remaining);
      if (quota) {
        setQuota({ ...quota, ai_credit_balance: remaining });
      }
    }
    api.get('/ai/credits').then((res) => {
      if (res.data?.success) {
        const c = res.data.data;
        setCreditBalance(c.credit_balance ?? 0);
        setHasConnectedAi(Boolean(c.has_connected_ai));
        setActiveAiProvider(c.active_provider || null);
        setTotalEstimatedCostUsd(Number(c.total_estimated_cost_usd ?? 0));
      }
    }).catch(() => {});
  };

  const requireBrandSelected = (): boolean => {
    if (!selectedBrandId) {
      setErrorMsg('Belum ada Brand aktif. Silakan buat Brand terlebih dahulu di menu Pengaturan Brand.');
      return false;
    }
    return true;
  };

  const handleGenerateCaption = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!requireBrandSelected() || !captionTopic) return;

    setIsGenerating(true);
    setErrorMsg(null);

    try {
      const res = await api.post('/ai/generate/caption', {
        brand_id: selectedBrandId,
        topic: captionTopic,
        tone: captionTone,
        platform: captionPlatform,
        model: selectedModel,
        language: 'id',
      });

      if (res.data.success) {
        setCaptionResults(res.data.data.captions || []);
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal menghasilkan caption.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateHashtags = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!requireBrandSelected() || !hashtagTopic) return;

    setIsGenerating(true);
    setErrorMsg(null);

    try {
      const res = await api.post('/ai/generate/hashtags', {
        brand_id: selectedBrandId,
        topic: hashtagTopic,
        platform: hashtagPlatform,
        model: selectedModel,
      });

      if (res.data.success) {
        setHashtagResults(res.data.data);
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal menghasilkan tagar.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateIdeas = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!requireBrandSelected() || !ideaTheme) return;

    setIsGenerating(true);
    setErrorMsg(null);

    try {
      const res = await api.post('/ai/generate/ideas', {
        brand_id: selectedBrandId,
        theme: ideaTheme,
        count: ideaCount,
        model: selectedModel,
      });

      if (res.data.success) {
        setIdeaResults(res.data.data.ideas || []);
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal menghasilkan ide konten.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateScript = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!requireBrandSelected() || !scriptCoreMessage) return;

    setIsGenerating(true);
    setErrorMsg(null);

    try {
      const res = await api.post('/ai/generate/script', {
        brand_id: selectedBrandId,
        core_message: scriptCoreMessage,
        target_duration_seconds: scriptDuration,
        platform: scriptPlatform,
        model: selectedModel,
      });

      if (res.data.success) {
        setScriptResult(res.data.data.script);
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal menghasilkan naskah video.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleRepurpose = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!requireBrandSelected() || !repurposeSource) return;

    setIsGenerating(true);
    setErrorMsg(null);

    try {
      const res = await api.post('/ai/generate/repurpose', {
        brand_id: selectedBrandId,
        source_content: repurposeSource,
        model: selectedModel,
      });

      if (res.data.success) {
        setRepurposeResults(res.data.data.variants || []);
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal mendaur ulang konten.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateRewrite = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!rewriteSourceText) return;

    setIsGenerating(true);
    setErrorMsg(null);

    try {
      const res = await api.post('/ai/generate/rewrite', {
        brand_id: selectedBrandId || undefined,
        text: rewriteSourceText,
        target_tone: rewriteTone,
        target_language: rewriteLanguage,
        model: selectedModel,
      });

      if (res.data.success) {
        setRewriteResults(res.data.data.rewrites || []);
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal menulis ulang konten.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateImagePrompt = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!imageTopic) return;

    setIsGenerating(true);
    setErrorMsg(null);

    try {
      const res = await api.post('/ai/generate/image-prompt', {
        brand_id: selectedBrandId || undefined,
        topic: imageTopic,
        platform: imagePlatform,
        visual_style: imageStyle,
        aspect_ratio: imageAspectRatio,
        model: selectedModel,
      });

      if (res.data.success) {
        setImagePromptResults(res.data.data.image_prompts || []);
        setGeneratedImages({});
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal menghasilkan prompt visual.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateActualImage = async (promptText: string, idx: number) => {
    setGeneratingImageIdx(idx);
    setErrorMsg(null);
    try {
      const res = await api.post('/ai/generate/image', {
        prompt: promptText,
        aspect_ratio: imageAspectRatio,
        save_to_media_library: true,
      });
      if (res.data.success && res.data.data?.image_url) {
        setGeneratedImages((prev) => ({
          ...prev,
          [idx]: {
            url: res.data.data.image_url,
            model: res.data.data.model_used || 'AI Image',
            savedToMedia: Boolean(res.data.data.media_asset),
          },
        }));
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal membuat gambar AI langsung. Pastikan OpenAI/Gemini BYOK Anda aktif.');
    } finally {
      setGeneratingImageIdx(null);
    }
  };

  const handleGenerateFromUrl = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!requireBrandSelected() || !sourceUrl) return;

    setIsGenerating(true);
    setErrorMsg(null);
    setAutoGenResult(null);

    try {
      const res = await api.post('/ai/generate/from-url', {
        brand_id: selectedBrandId,
        url: sourceUrl,
        model: selectedModel,
      });

      if (res.data.success) {
        setAutoGenResult(res.data.data);
        syncCreditState(res.data.data.remaining_credits, res.data.data.is_simulated);
      }
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || 'Gagal menghasilkan konten dari tautan URL.');
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateFromVideo = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!requireBrandSelected() || !videoFile) return;

    setIsGenerating(true);
    setErrorMsg(null);
    setAutoGenResult(null);
    setVideoJobProgress('Mengunggah video ke antrean asinkron...');

    try {
      const formData = new FormData();
      formData.append('brand_id', selectedBrandId);
      formData.append('video', videoFile);
      formData.append('model', selectedModel);

      const res = await api.post('/ai/generate/from-video', formData, {
        headers: {
          'Content-Type': 'multipart/form-data',
        },
      });

      const jobId = res.data?.data?.job_id;
      if (!jobId) {
        if (res.data?.success && res.data?.data) {
          setAutoGenResult(res.data.data);
        }
        return;
      }

      setVideoJobProgress('Video masuk antrean Horizon. Memproses audio & AI...');
      for (let attempt = 0; attempt < 60; attempt++) {
        await new Promise((r) => setTimeout(r, 2000));
        const poll = await api.get(`/ai/video-jobs/${jobId}`);
        const jobData = poll.data?.data;
        if (!jobData) continue;

        if (jobData.status === 'processing') {
          setVideoJobProgress(`Memproses video asinkron (${jobData.progress_pct ?? 50}%)...`);
        } else if (jobData.status === 'completed' && jobData.result) {
          setAutoGenResult(jobData.result);
          syncCreditState(jobData.result.remaining_credits, jobData.result.is_byok);
          setVideoJobProgress(null);
          return;
        } else if (jobData.status === 'failed') {
          throw new Error(jobData.error_message || 'Analisis video di background worker gagal.');
        }
      }
      throw new Error('Waktu tunggu analisis video habis. Silakan periksa kembali beberapa saat lagi.');
    } catch (err: any) {
      setErrorMsg(err.response?.data?.message || err.message || 'Gagal menganalisis video dan menghasilkan konten.');
      setVideoJobProgress(null);
    } finally {
      setIsGenerating(false);
    }
  };

  return (
    <div className="space-y-6 max-w-7xl mx-auto pb-12">
      {/* Header & Controls */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200">
        <div>
          <div className="flex items-center gap-2">
            <div className="w-9 h-9 rounded-xl gradient-ai-bg flex items-center justify-center text-white">
              <Sparkles className="w-5 h-5" />
            </div>
            <h1 className="text-2xl font-bold text-navy-900">AI Content Studio</h1>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Asisten cerdas multi-provider dengan injeksi identitas &amp; panduan brand (*Brand Voice Context Engine*).
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-3">
          {/* AI Credit / Active Company Provider Badge */}
          <div className="flex items-center gap-2 px-3.5 py-2 rounded-xl bg-green-50 border border-green-200 text-green-900">
            <Coins className="w-4 h-4 text-green-600" />
            <div className="text-xs">
              {hasConnectedAi && activeAiProvider ? (
                <>
                  <span className="text-green-700 block text-[10px] font-bold uppercase">
                    Kredit AI ({activeAiProvider.label || activeAiProvider.provider_name}):
                  </span>
                  <span className="font-extrabold text-sm">
                    {creditBalance.toLocaleString('id-ID')} • ${totalEstimatedCostUsd.toFixed(4)}
                  </span>
                </>
              ) : (
                <>
                  <span className="text-amber-700 block text-[10px] font-bold uppercase">Kredit AI (Belum Terkoneksi):</span>
                  <span className="font-extrabold text-sm">{creditBalance.toLocaleString('id-ID')}</span>
                </>
              )}
            </div>
          </div>

          {/* Brand Selector */}
          {brands.length > 0 && (
            <select
              value={selectedBrandId}
              onChange={(e) => setSelectedBrandId(e.target.value)}
              className="text-xs font-bold border border-slate-300 rounded-xl px-3 py-2.5 bg-slate-50 text-navy-900 focus:outline-none focus:ring-2 focus:ring-brand-500"
            >
              {brands.map((b) => (
                <option key={b.id} value={b.id}>Brand: {b.name}</option>
              ))}
            </select>
          )}

          {/* Model Selector */}
          <select
            value={selectedModel}
            onChange={(e) => setSelectedModel(e.target.value)}
            className="text-xs font-semibold border border-slate-300 rounded-xl px-3 py-2.5 bg-slate-50 text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
          >
            {models.map((m) => (
              <option key={m.model_code} value={m.model_code}>{m.display_name}</option>
            ))}
          </select>
        </div>
      </div>

      {errorMsg && (
        <div className="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs flex items-center justify-between">
          <span>{errorMsg}</span>
          <button onClick={() => setErrorMsg(null)} className="font-bold underline ml-2">Tutup</button>
        </div>
      )}

      {/* Studio Navigation Tabs */}
      <div className="flex items-center gap-2 border-b border-slate-200 pb-2 overflow-x-auto">
        {[
          { key: 'url_video', label: 'Auto Viral (URL / Video)', icon: Globe },
          { key: 'caption', label: 'Caption Generator', icon: FileText },
          { key: 'hashtags', label: 'Strategi Hashtag', icon: Hash },
          { key: 'ideas', label: 'Ide & Pilar Konten', icon: Lightbulb },
          { key: 'script', label: 'Naskah Video (Shorts/Reels)', icon: Video },
          { key: 'repurpose', label: 'Daur Ulang (Repurpose)', icon: Share2 },
          { key: 'rewrite', label: 'Rewriter & Tone Changer', icon: Wand2 },
          { key: 'image_prompt', label: 'Prompt Visual & Thumbnail', icon: ImageIcon },
        ].map((tab) => {
          const Icon = tab.icon;
          const isActive = activeTab === tab.key;
          return (
            <button
              key={tab.key}
              onClick={() => setActiveTab(tab.key as any)}
              className={`text-xs font-bold px-4 py-2.5 rounded-xl flex items-center gap-2 transition shrink-0 ${
                isActive
                  ? 'bg-navy-900 text-white shadow-sm'
                  : 'text-slate-600 hover:bg-slate-100'
              }`}
            >
              <Icon className="w-4 h-4" />
              <span>{tab.label}</span>
            </button>
          );
        })}
      </div>

      {/* Tab 1: AI Caption Generator */}
      {activeTab === 'caption' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <form onSubmit={handleGenerateCaption} className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900 flex items-center gap-2">
              <FileText className="w-5 h-5 text-brand-600" />
              Parameter Pembuatan Caption
            </h3>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Topik / Pesan Inti Konten *
              </label>
              <textarea
                required
                rows={3}
                placeholder="Misal: Peluncuran promo awal bulan diskon 40% untuk produk skincare organik..."
                value={captionTopic}
                onChange={(e) => setCaptionTopic(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Target Platform
                </label>
                <select
                  value={captionPlatform}
                  onChange={(e) => setCaptionPlatform(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 font-medium"
                >
                  <option value="instagram">Instagram</option>
                  <option value="facebook">Facebook</option>
                  <option value="youtube">YouTube</option>
                  <option value="tiktok">TikTok</option>
                  <option value="linkedin">LinkedIn</option>
                  <option value="telegram">Telegram</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Tone Gaya Bahasa
                </label>
                <input
                  type="text"
                  value={captionTone}
                  onChange={(e) => setCaptionTone(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 font-medium"
                />
              </div>
            </div>

            <div className="pt-2">
              <button
                type="submit"
                disabled={isGenerating}
                className="w-full text-xs font-bold py-3 rounded-xl gradient-ai-bg text-white hover:opacity-95 shadow-md shadow-brand-500/20 transition flex items-center justify-center gap-2 disabled:opacity-50"
              >
                {isGenerating ? (
                  <>
                    <RefreshCw className="w-4 h-4 animate-spin" />
                    Menyusun Caption AI...
                  </>
                ) : (
                  <>
                    <Sparkles className="w-4 h-4" />
                    Generate Caption Sekarang
                  </>
                )}
              </button>
            </div>
          </form>

          {/* Results Area */}
          <div className="lg:col-span-7 space-y-4">
            <h3 className="text-sm font-bold text-navy-900 uppercase tracking-wider text-slate-500">
              Hasil Variasi Caption ({captionResults.length})
            </h3>

            {captionResults.length === 0 ? (
              <div className="p-12 text-center bg-white rounded-2xl border border-dashed border-slate-300">
                <Sparkles className="w-10 h-10 text-slate-300 mx-auto mb-3" />
                <h4 className="text-sm font-bold text-navy-900">Belum Ada Caption</h4>
                <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                  Isi topik konten di sebelah kiri dan klik tombol generate untuk membuat variasi caption instan.
                </p>
              </div>
            ) : (
              captionResults.map((c, idx) => {
                const fullText = `${c.hook}\n\n${c.body}\n\n${c.call_to_action}\n\n${(c.hashtags || []).join(' ')}`;
                const isCopied = copiedIndex === idx;

                return (
                  <div key={idx} className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-bold uppercase tracking-wider text-brand-600 bg-brand-50 px-2.5 py-1 rounded-md">
                        Opsi #{idx + 1}
                      </span>
                      <div className="flex items-center gap-2">
                        {onSendToComposer && (
                          <button
                            onClick={() => {
                              const captionBody = [c.hook, c.body, c.call_to_action].filter(Boolean).join('\n\n');
                              handleSendPostsToComposer(
                                [{ platform: captionPlatform, hook: c.hook, caption: `${c.body}\n\n${c.call_to_action || ''}`.trim(), hashtags: c.hashtags }],
                                captionTopic,
                                captionBody,
                                c.hashtags
                              );
                            }}
                            className="text-xs font-bold flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-brand-600 text-white hover:bg-brand-700 transition"
                          >
                            <Share2 className="w-3.5 h-3.5" />
                            Kirim ke Composer
                          </button>
                        )}
                        <button
                          onClick={() => handleCopyText(fullText, idx)}
                          className="text-xs font-semibold flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-700 transition"
                        >
                          {isCopied ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                          {isCopied ? 'Tersalin!' : 'Salin Caption'}
                        </button>
                      </div>
                    </div>

                    <div className="space-y-2 text-xs text-navy-900">
                      <p className="font-bold text-slate-800 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                        {c.hook}
                      </p>
                      <p className="text-slate-600 leading-relaxed whitespace-pre-line">
                        {c.body}
                      </p>
                      <p className="font-semibold text-brand-700 italic">
                        {c.call_to_action}
                      </p>
                      {c.hashtags && c.hashtags.length > 0 && (
                        <p className="text-brand-600 font-mono text-[11px]">
                          {c.hashtags.join(' ')}
                        </p>
                      )}
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </div>
      )}

      {/* Tab 2: Hashtag Strategy Generator */}
      {activeTab === 'hashtags' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <form onSubmit={handleGenerateHashtags} className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900 flex items-center gap-2">
              <Hash className="w-5 h-5 text-brand-600" />
              Generator Strategi Hashtag
            </h3>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Topik Konten / Niche *
              </label>
              <textarea
                required
                rows={3}
                placeholder="Contoh: Tips investasi saham pemula, financial literacy gen Z..."
                value={hashtagTopic}
                onChange={(e) => setHashtagTopic(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Target Platform
              </label>
              <select
                value={hashtagPlatform}
                onChange={(e) => setHashtagPlatform(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 font-medium"
              >
                <option value="instagram">Instagram (Maks 30)</option>
                <option value="facebook">Facebook</option>
                <option value="youtube">YouTube Tags</option>
                <option value="tiktok">TikTok</option>
                <option value="linkedin">LinkedIn (Maks 5)</option>
                <option value="telegram">Telegram</option>
              </select>
            </div>

            <button
              type="submit"
              disabled={isGenerating}
              className="w-full text-xs font-bold py-3 rounded-xl gradient-ai-bg text-white hover:opacity-95 shadow-md shadow-brand-500/20 transition flex items-center justify-center gap-2 disabled:opacity-50"
            >
              {isGenerating ? (
                <>
                  <RefreshCw className="w-4 h-4 animate-spin" />
                  Meriset Hashtag Relevan...
                </>
              ) : (
                <>
                  <Hash className="w-4 h-4" />
                  Riset Hashtag AI
                </>
              )}
            </button>
          </form>

          {/* Hashtag Output */}
          <div className="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900">Rekomendasi Strategi Hashtag</h3>

            {!hashtagResults ? (
              <div className="p-10 text-center text-slate-400">
                <Hash className="w-8 h-8 mx-auto mb-2 opacity-50" />
                <p className="text-xs">Hasil strategi hashtag terorganisir akan ditampilkan di sini.</p>
              </div>
            ) : (
              <div className="space-y-4">
                <div className="p-4 rounded-xl bg-slate-50 border border-slate-200">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-bold text-navy-900">Semua Tagar Gabungan</span>
                    <button
                      onClick={() => handleCopyText((hashtagResults.all_hashtags || []).join(' '), 99)}
                      className="text-xs text-brand-600 font-bold hover:underline flex items-center gap-1"
                    >
                      <Copy className="w-3.5 h-3.5" />
                      Salin Semua
                    </button>
                  </div>
                  <p className="text-xs font-mono text-brand-700 leading-relaxed">
                    {(hashtagResults.all_hashtags || []).join(' ')}
                  </p>
                </div>

                {hashtagResults.categories && (
                  <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div className="p-3 rounded-xl bg-blue-50/60 border border-blue-200">
                      <span className="font-bold text-blue-900 block mb-1">Niche / Spesifik</span>
                      <p className="font-mono text-[11px] text-blue-800">
                        {(hashtagResults.categories.niche || []).join(' ')}
                      </p>
                    </div>

                    <div className="p-3 rounded-xl bg-emerald-50/60 border border-emerald-200">
                      <span className="font-bold text-emerald-900 block mb-1">High Volume</span>
                      <p className="font-mono text-[11px] text-emerald-800">
                        {(hashtagResults.categories.popular || []).join(' ')}
                      </p>
                    </div>

                    <div className="p-3 rounded-xl bg-emerald-50/60 border border-emerald-200">
                      <span className="font-bold text-emerald-900 block mb-1">Brand &amp; Komunitas</span>
                      <p className="font-mono text-[11px] text-emerald-800">
                        {(hashtagResults.categories.brand_community || []).join(' ')}
                      </p>
                    </div>
                  </div>
                )}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Tab 3: Content Idea Generator */}
      {activeTab === 'ideas' && (
        <div className="space-y-6">
          <form onSubmit={handleGenerateIdeas} className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row items-end gap-4">
            <div className="flex-1 w-full">
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Tema / Industri / Kampanye Bulanan *
              </label>
              <input
                type="text"
                required
                placeholder="Contoh: Digital agency, tips copywriting, software SaaS, fashion muslim..."
                value={ideaTheme}
                onChange={(e) => setIdeaTheme(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
            </div>

            <div className="w-full sm:w-40">
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Jumlah Ide
              </label>
              <select
                value={ideaCount}
                onChange={(e) => setIdeaCount(Number(e.target.value))}
                className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-slate-50 font-medium"
              >
                <option value={3}>3 Ide</option>
                <option value={5}>5 Ide</option>
                <option value={10}>10 Ide</option>
              </select>
            </div>

            <button
              type="submit"
              disabled={isGenerating}
              className="w-full sm:w-auto text-xs font-bold px-6 py-2.5 rounded-xl gradient-ai-bg text-white hover:opacity-95 shadow-md shadow-brand-500/20 transition flex items-center justify-center gap-2 shrink-0 disabled:opacity-50"
            >
              <Sparkles className="w-4 h-4" />
              {isGenerating ? 'Menghasilkan Ide...' : 'Generate Ide'}
            </button>
          </form>

          {/* Ideas Grid */}
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {ideaResults.map((idea, idx) => (
              <div key={idx} className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition">
                <div>
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md bg-brand-50 text-brand-700">
                      {idea.pillar || 'Konten'}
                    </span>
                    <span className="text-[11px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded">
                      {idea.format || 'Feed'}
                    </span>
                  </div>
                  <h4 className="text-sm font-bold text-navy-900 mt-2 mb-1">
                    {idea.title}
                  </h4>
                  <p className="text-xs text-slate-600 leading-relaxed mb-3">
                    {idea.concept}
                  </p>
                </div>

                <div className="pt-3 border-t border-slate-100">
                  <span className="text-[10px] uppercase font-bold text-slate-400 block mb-1">
                    Rekomendasi Hook:
                  </span>
                  <p className="text-xs font-medium text-slate-800 italic bg-slate-50 p-2 rounded-lg border border-slate-100">
                    "{idea.suggested_hook}"
                  </p>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Tab 4: Video Script Generator */}
      {activeTab === 'script' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <form onSubmit={handleGenerateScript} className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900 flex items-center gap-2">
              <Video className="w-5 h-5 text-brand-600" />
              Generator Naskah Video Pendek
            </h3>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Pesan Utama / Topik Naskah *
              </label>
              <textarea
                required
                rows={3}
                placeholder="Misal: 3 Alasan kenapa bisnismu wajib punya media social presence di tahun 2026..."
                value={scriptCoreMessage}
                onChange={(e) => setScriptCoreMessage(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Durasi Target
                </label>
                <select
                  value={scriptDuration}
                  onChange={(e) => setScriptDuration(Number(e.target.value))}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 font-medium"
                >
                  <option value={15}>15 Detik (Quick)</option>
                  <option value={30}>30 Detik (Standar)</option>
                  <option value={60}>60 Detik (Story)</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Platform
                </label>
                <select
                  value={scriptPlatform}
                  onChange={(e) => setScriptPlatform(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 font-medium"
                >
                  <option value="tiktok">TikTok</option>
                  <option value="instagram">Instagram Reels</option>
                  <option value="youtube">YouTube Shorts</option>
                  <option value="facebook">Facebook Reels</option>
                  <option value="linkedin">LinkedIn Video</option>
                  <option value="telegram">Telegram Video Note</option>
                </select>
              </div>
            </div>

            <button
              type="submit"
              disabled={isGenerating}
              className="w-full text-xs font-bold py-3 rounded-xl gradient-ai-bg text-white hover:opacity-95 shadow-md shadow-brand-500/20 transition flex items-center justify-center gap-2 disabled:opacity-50"
            >
              {isGenerating ? (
                <>
                  <RefreshCw className="w-4 h-4 animate-spin" />
                  Menulis Naskah Video...
                </>
              ) : (
                <>
                  <Video className="w-4 h-4" />
                  Generate Naskah Video
                </>
              )}
            </button>
          </form>

          {/* Script Output */}
          <div className="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900">Naskah Video Terstruktur</h3>

            {!scriptResult ? (
              <div className="p-10 text-center text-slate-400">
                <Video className="w-8 h-8 mx-auto mb-2 opacity-50" />
                <p className="text-xs">Naskah adegan demi adegan akan ditampilkan di sini.</p>
              </div>
            ) : (
              <div className="space-y-4">
                <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                  <h4 className="text-sm font-bold text-navy-900">{scriptResult.title}</h4>
                  <span className="text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-600">
                    Durasi: {scriptResult.target_duration_seconds}s
                  </span>
                </div>

                <div className="space-y-3">
                  {(scriptResult.scenes || []).map((scene: any, idx: number) => (
                    <div key={idx} className="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1.5">
                      <div className="flex items-center justify-between font-mono font-bold text-brand-700 text-[11px]">
                        <span>Adegan {idx + 1}</span>
                        <span>{scene.timestamp_range}</span>
                      </div>
                      <p className="text-slate-700">
                        <strong className="text-slate-900">Visual:</strong> {scene.visual_action}
                      </p>
                      <p className="text-slate-800 bg-white p-2 rounded-lg border border-slate-100">
                        <strong className="text-slate-900">Narasi:</strong> "{scene.audio_narration}"
                      </p>
                      {scene.text_on_screen && (
                        <p className="text-amber-800 text-[11px]">
                          <strong>Teks Layar:</strong> {scene.text_on_screen}
                        </p>
                      )}
                    </div>
                  ))}
                </div>

                {scriptResult.call_to_action && (
                  <div className="p-3 rounded-xl bg-brand-50 border border-brand-200 text-xs text-brand-900">
                    <strong>Call To Action:</strong> {scriptResult.call_to_action}
                  </div>
                )}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Tab 5: Repurpose Content */}
      {activeTab === 'repurpose' && (
        <div className="space-y-6">
          <form onSubmit={handleRepurpose} className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900 flex items-center gap-2">
              <Share2 className="w-5 h-5 text-brand-600" />
              Daur Ulang Teks Panjang / Artikel ke Multi-Platform
            </h3>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Tempel Teks Sumber (Artikel Blog, Ringkasan Rapat, atau Catatan Konten) *
              </label>
              <textarea
                required
                rows={5}
                placeholder="Tempel teks lengkap Anda di sini untuk otomatis dipecah menjadi postingan Instagram, Facebook, YouTube, TikTok, LinkedIn, dan Telegram..."
                value={repurposeSource}
                onChange={(e) => setRepurposeSource(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
            </div>

            <div className="flex justify-end gap-2">
              {onSendToComposer && repurposeResults.length > 0 && (
                <button
                  type="button"
                  onClick={() => handleSendPostsToComposer(repurposeResults, 'Repurpose AI 6 Sosmed')}
                  className="text-xs font-bold px-4 py-2.5 rounded-xl border border-brand-600 text-brand-700 hover:bg-brand-50 transition flex items-center gap-1.5"
                >
                  <Share2 className="w-4 h-4" />
                  Kirim Semua ({repurposeResults.length} Sosmed) ke Composer
                </button>
              )}
              <button
                type="submit"
                disabled={isGenerating}
                className="text-xs font-bold px-6 py-2.5 rounded-xl gradient-ai-bg text-white hover:opacity-95 shadow-md shadow-brand-500/20 transition flex items-center gap-2 disabled:opacity-50"
              >
                <Sparkles className="w-4 h-4" />
                {isGenerating ? 'Mendaur Ulang Konten...' : 'Daur Ulang ke 6 Platform'}
              </button>
            </div>
          </form>

          {/* Repurposed Variants */}
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {repurposeResults.map((variant, idx) => (
              <div key={idx} className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between">
                <div>
                  <div className="flex items-center justify-between mb-3">
                    <span className="text-xs font-bold uppercase tracking-wider px-2.5 py-1 rounded-md bg-navy-900 text-white">
                      {variant.platform}
                    </span>
                    <button
                      onClick={() => handleCopyText(variant.caption, idx)}
                      className="text-xs text-brand-600 font-semibold hover:underline flex items-center gap-1"
                    >
                      <Copy className="w-3.5 h-3.5" />
                      Salin
                    </button>
                  </div>
                  <p className="text-xs text-slate-700 leading-relaxed whitespace-pre-line mb-3">
                    {variant.caption}
                  </p>
                </div>
                {variant.hashtags && (
                  <p className="text-[11px] font-mono text-brand-600 pt-3 border-t border-slate-100">
                    {variant.hashtags.join(' ')}
                  </p>
                )}
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Tab 6: AI Rewriter, Tone Changer & Translator */}
      {activeTab === 'rewrite' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <form onSubmit={handleGenerateRewrite} className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900 flex items-center gap-2">
              <Wand2 className="w-5 h-5 text-brand-600" />
              Tulis Ulang &amp; Ubah Nada Bicara
            </h3>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Teks Sumber Konten *
              </label>
              <textarea
                required
                rows={5}
                placeholder="Tempelkan draf teks postingan, paragraf caption lama, atau materi tulisan yang ingin dipoles ulang..."
                value={rewriteSourceText}
                onChange={(e) => setRewriteSourceText(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Target Nada Bicara (Tone)
                </label>
                <select
                  value={rewriteTone}
                  onChange={(e) => setRewriteTone(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl p-2.5 bg-slate-50 text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
                >
                  <option value="Profesional dan berwibawa">Profesional &amp; Berwibawa</option>
                  <option value="Santai, akrab, dan bersahabat">Santai &amp; Bersahabat</option>
                  <option value="Antusias, persuasif, dan mendesak (FOMO)">Persuasif &amp; FOMO</option>
                  <option value="Informatif, edukatif, dan to the point">Edukatif &amp; Padat</option>
                  <option value="Lucu, menghibur, dan witty">Humoris &amp; Menghibur</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Bahasa Target
                </label>
                <select
                  value={rewriteLanguage}
                  onChange={(e) => setRewriteLanguage(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl p-2.5 bg-slate-50 text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
                >
                  <option value="id">Bahasa Indonesia</option>
                  <option value="en">English (US)</option>
                  <option value="ms">Bahasa Melayu</option>
                </select>
              </div>
            </div>

            <button
              type="submit"
              disabled={isGenerating}
              className="w-full py-3 rounded-xl gradient-ai-bg text-white font-bold text-xs shadow-md shadow-brand-500/20 hover:opacity-95 transition flex items-center justify-center gap-2 disabled:opacity-50"
            >
              <Wand2 className="w-4 h-4" />
              {isGenerating ? 'Menulis Ulang Teks...' : 'Tulis Ulang Konten'}
            </button>
          </form>

          <div className="lg:col-span-7 space-y-4">
            {rewriteResults.length === 0 ? (
              <div className="h-full min-h-[300px] flex flex-col items-center justify-center text-center p-8 bg-white rounded-2xl border border-dashed border-slate-300 text-slate-400">
                <Wand2 className="w-10 h-10 mb-2 opacity-30 text-brand-600" />
                <p className="text-xs">Masukkan teks draf di samping dan klik "Tulis Ulang Konten" untuk melihat variasi gaya bahasa.</p>
              </div>
            ) : (
              rewriteResults.map((item, idx) => (
                <div key={idx} className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-bold text-navy-900">{item.headline || `Variasi #${idx + 1}`}</span>
                    <button
                      onClick={() => handleCopyText(item.rewritten_text, idx)}
                      className="text-xs text-brand-600 font-semibold hover:underline flex items-center gap-1"
                    >
                      <Copy className="w-3.5 h-3.5" />
                      {copiedIndex === idx ? 'Tersalin!' : 'Salin Teks'}
                    </button>
                  </div>
                  <p className="text-xs text-slate-700 leading-relaxed whitespace-pre-line p-3 rounded-xl bg-slate-50 border border-slate-100">
                    {item.rewritten_text}
                  </p>
                  <span className="inline-block mt-2 text-[10px] font-semibold text-slate-400">
                    Tone: {item.tone_applied}
                  </span>
                </div>
              ))
            )}
          </div>
        </div>
      )}

      {/* Tab 7: AI Image & Thumbnail Prompt Generator */}
      {activeTab === 'image_prompt' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <form onSubmit={handleGenerateImagePrompt} className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <h3 className="text-base font-bold text-navy-900 flex items-center gap-2">
              <ImageIcon className="w-5 h-5 text-brand-600" />
              Generator Prompt Visual &amp; Thumbnail
            </h3>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Konsep / Topik Visual *
              </label>
              <textarea
                required
                rows={3}
                placeholder="Misal: Robot AI futuristik melayang di atas kota Jakarta dengan pencahayaan neon ungu..."
                value={imageTopic}
                onChange={(e) => setImageTopic(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl p-3 focus:outline-none focus:ring-2 focus:ring-brand-500"
              />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Platform Target
                </label>
                <select
                  value={imagePlatform}
                  onChange={(e) => setImagePlatform(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl p-2.5 bg-slate-50 text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
                >
                  <option value="instagram">Instagram Feed</option>
                  <option value="facebook">Facebook Post Banner</option>
                  <option value="youtube">YouTube Thumbnail</option>
                  <option value="tiktok">TikTok Cover</option>
                  <option value="linkedin">LinkedIn Banner</option>
                  <option value="telegram">Telegram Channel Cover</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                  Aspek Rasio
                </label>
                <select
                  value={imageAspectRatio}
                  onChange={(e) => setImageAspectRatio(e.target.value)}
                  className="w-full text-xs border border-slate-300 rounded-xl p-2.5 bg-slate-50 text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
                >
                  <option value="1:1">1:1 (Persegi - Feed)</option>
                  <option value="9:16">9:16 (Vertikal - Reels/Shorts)</option>
                  <option value="16:9">16:9 (Horizontal - Thumbnail YT)</option>
                  <option value="4:5">4:5 (Potret Instagram)</option>
                </select>
              </div>
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                Gaya Seni Visual
              </label>
              <select
                value={imageStyle}
                onChange={(e) => setImageStyle(e.target.value)}
                className="w-full text-xs border border-slate-300 rounded-xl p-2.5 bg-slate-50 text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
              >
                <option value="Modern 3D Minimalist">Modern 3D Minimalist (Blender style)</option>
                <option value="Photorealistic Cinematic">Photorealistic Cinematic (8K HDR)</option>
                <option value="Vibrant Vector Illustration">Vibrant Vector Illustration</option>
                <option value="Cyberpunk Neon Aesthetic">Cyberpunk Neon Aesthetic</option>
                <option value="Studio Product Photography">Studio Product Photography</option>
              </select>
            </div>

            <button
              type="submit"
              disabled={isGenerating}
              className="w-full py-3 rounded-xl gradient-ai-bg text-white font-bold text-xs shadow-md shadow-brand-500/20 hover:opacity-95 transition flex items-center justify-center gap-2 disabled:opacity-50"
            >
              <Sparkles className="w-4 h-4" />
              {isGenerating ? 'Menyusun Prompt Visual...' : 'Buat Prompt Gambar AI'}
            </button>
          </form>

          <div className="lg:col-span-7 space-y-4">
            {imagePromptResults.length === 0 ? (
              <div className="h-full min-h-[300px] flex flex-col items-center justify-center text-center p-8 bg-white rounded-2xl border border-dashed border-slate-300 text-slate-400">
                <ImageIcon className="w-10 h-10 mb-2 opacity-30 text-brand-600" />
                <p className="text-xs">Formula prompt Midjourney &amp; DALL-E 3 akan muncul di sini.</p>
              </div>
            ) : (
              imagePromptResults.map((promptItem, idx) => (
                <div key={idx} className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-bold text-navy-900">{promptItem.concept_title}</span>
                    <button
                      onClick={() => handleCopyText(promptItem.prompt_english, idx + 100)}
                      className="text-xs text-brand-600 font-semibold hover:underline flex items-center gap-1"
                    >
                      <Copy className="w-3.5 h-3.5" />
                      {copiedIndex === idx + 100 ? 'Tersalin!' : 'Salin Prompt'}
                    </button>
                  </div>

                  <div>
                    <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 block mb-1">
                      Prompt Bahasa Inggris (Siap Paste ke Midjourney / DALL-E):
                    </span>
                    <p className="text-xs font-mono bg-slate-900 text-emerald-400 p-3 rounded-xl whitespace-pre-line leading-relaxed">
                      {promptItem.prompt_english}
                    </p>
                  </div>

                  {promptItem.negative_prompt && (
                    <div>
                      <span className="text-[10px] font-bold uppercase tracking-wider text-rose-500 block mb-1">
                        Negative Prompt:
                      </span>
                      <p className="text-xs font-mono bg-rose-50 text-rose-800 p-2.5 rounded-lg border border-rose-200">
                        {promptItem.negative_prompt}
                      </p>
                    </div>
                  )}

                  {promptItem.creative_notes && (
                    <p className="text-[11px] text-slate-500 italic pt-2 border-t border-slate-100">
                      Catatan Kreatif: {promptItem.creative_notes}
                    </p>
                  )}

                  <div className="pt-2 border-t border-slate-100 space-y-2">
                    <button
                      type="button"
                      disabled={generatingImageIdx === idx}
                      onClick={() => handleGenerateActualImage(promptItem.prompt_english, idx)}
                      className="px-3 py-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold flex items-center gap-1.5 disabled:opacity-50"
                    >
                      <ImageIcon className="w-3.5 h-3.5" />
                      <span>
                        {generatingImageIdx === idx
                          ? 'Membuat Gambar AI...'
                          : 'Generate Gambar Nyata (DALL-E / Imagen)'}
                      </span>
                    </button>

                    {generatedImages[idx] && (
                      <div className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                        <img
                          src={generatedImages[idx].url}
                          alt={promptItem.concept_title}
                          className="w-full max-h-72 object-contain rounded-lg bg-white"
                        />
                        <div className="flex items-center justify-between text-[11px] text-slate-500">
                          <span>Model: <strong>{generatedImages[idx].model}</strong></span>
                          {generatedImages[idx].savedToMedia && (
                            <span className="text-emerald-700 font-semibold">Tersimpan ke Pustaka Media</span>
                          )}
                        </div>
                      </div>
                    )}
                  </div>
                </div>
              ))
            )}
          </div>
        </div>
      )}
      {/* Tab 8: Auto Viral Content Generator (URL & Video) */}
      {activeTab === 'url_video' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          {/* Left Form: Input URL or Video */}
          <div className="lg:col-span-5 space-y-4">
            <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
              <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                <h3 className="text-base font-bold text-navy-900 flex items-center gap-2">
                  <Globe className="w-5 h-5 text-brand-600" />
                  Sumber Konten Otomatis
                </h3>
                <span className="text-[10px] font-bold uppercase tracking-wider text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                  Multimodal AI
                </span>
              </div>

              {/* Mode Switcher */}
              <div className="grid grid-cols-2 gap-2 p-1 bg-slate-100 rounded-xl">
                <button
                  type="button"
                  onClick={() => setSourceMode('url')}
                  className={`py-2 px-3 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5 ${
                    sourceMode === 'url'
                      ? 'bg-white text-navy-900 shadow-sm'
                      : 'text-slate-500 hover:text-navy-900'
                  }`}
                >
                  <Globe className="w-3.5 h-3.5" />
                  <span>Tautan Web (URL)</span>
                </button>
                <button
                  type="button"
                  onClick={() => setSourceMode('video')}
                  className={`py-2 px-3 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5 ${
                    sourceMode === 'video'
                      ? 'bg-white text-navy-900 shadow-sm'
                      : 'text-slate-500 hover:text-navy-900'
                  }`}
                >
                  <FileVideo className="w-3.5 h-3.5" />
                  <span>Video Lokal</span>
                </button>
              </div>

              {/* Form URL */}
              {sourceMode === 'url' ? (
                <form onSubmit={handleGenerateFromUrl} className="space-y-4">
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                      URL Artikel / Berita / Blog *
                    </label>
                    <div className="relative">
                      <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <LinkIcon className="w-4 h-4" />
                      </div>
                      <input
                        type="url"
                        required
                        placeholder="https://kompas.com/... atau https://medium.com/..."
                        value={sourceUrl}
                        onChange={(e) => setSourceUrl(e.target.value)}
                        className="w-full text-xs pl-9 pr-3 py-2.5 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-brand-500 bg-slate-50 font-mono"
                      />
                    </div>
                    <p className="text-[11px] text-slate-400 mt-1.5">
                      Sistem akan mengambil isi teks artikel secara aman (SSRF protected) lalu mengolahnya menjadi paket konten multi-platform.
                    </p>
                  </div>

                  <button
                    type="submit"
                    disabled={isGenerating || !sourceUrl}
                    className="w-full text-xs font-bold py-3 rounded-xl gradient-ai-bg text-white hover:opacity-95 shadow-md shadow-brand-500/20 transition flex items-center justify-center gap-2 disabled:opacity-50"
                  >
                    <Sparkles className="w-4 h-4" />
                    <span>{isGenerating ? 'Mengekstrak & Meracik Konten...' : 'Buat Konten dari URL'}</span>
                  </button>
                </form>
              ) : (
                /* Form Video */
                <form onSubmit={handleGenerateFromVideo} className="space-y-4">
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1.5 uppercase">
                      Upload File Video Lokal *
                    </label>
                    <div className="border-2 border-dashed border-slate-200 rounded-2xl p-6 text-center hover:border-brand-400 transition bg-slate-50/50">
                      <input
                        type="file"
                        id="video-upload-input"
                        accept="video/mp4,video/quicktime,video/webm,video/x-matroska,video/x-msvideo"
                        className="hidden"
                        onChange={(e) => {
                          if (e.target.files && e.target.files[0]) {
                            setVideoFile(e.target.files[0]);
                          }
                        }}
                      />
                      <label htmlFor="video-upload-input" className="cursor-pointer block">
                        <div className="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mx-auto mb-2">
                          <UploadCloud className="w-6 h-6" />
                        </div>
                        {videoFile ? (
                          <div className="space-y-1">
                            <p className="text-xs font-bold text-navy-900 truncate max-w-xs mx-auto">
                              {videoFile.name}
                            </p>
                            <p className="text-[10px] text-slate-500">
                              {(videoFile.size / (1024 * 1024)).toFixed(2)} MB • Klik untuk ganti
                            </p>
                          </div>
                        ) : (
                          <div className="space-y-1">
                            <p className="text-xs font-bold text-navy-900">
                              Pilih file video atau seret ke sini
                            </p>
                            <p className="text-[10px] text-slate-400">
                              Mendukung MP4, MOV, WebM, MKV (Maks. 100MB)
                            </p>
                          </div>
                        )}
                      </label>
                    </div>
                    <p className="text-[11px] text-slate-400 mt-1.5">
                      Audio video diproses secara asinkron via worker queue menggunakan FFmpeg &amp; Whisper/Gemini untuk menghasilkan hook viral, timestamps, dan postingan.
                    </p>
                    {videoJobProgress && (
                      <div className="mt-2 p-2.5 rounded-xl bg-brand-50 border border-brand-200 text-brand-800 text-xs font-semibold flex items-center gap-2">
                        <RefreshCw className="w-3.5 h-3.5 animate-spin shrink-0" />
                        <span>{videoJobProgress}</span>
                      </div>
                    )}
                  </div>

                  <button
                    type="submit"
                    disabled={isGenerating || !videoFile}
                    className="w-full text-xs font-bold py-3 rounded-xl gradient-ai-bg text-white hover:opacity-95 shadow-md shadow-brand-500/20 transition flex items-center justify-center gap-2 disabled:opacity-50"
                  >
                    <Sparkles className="w-4 h-4" />
                    <span>{isGenerating ? 'Menganalisis Audio Video...' : 'Analisis Video & Buat Konten'}</span>
                  </button>
                </form>
              )}
            </div>

            {/* Explanatory banner */}
            <div className="p-4 rounded-2xl bg-emerald-50/50 border border-emerald-100 text-[11px] text-emerald-900 space-y-1.5">
              <div className="font-bold flex items-center gap-1.5 text-emerald-800">
                <Sparkles className="w-3.5 h-3.5" />
                <span>Otomatisasi Multi-Format 1-Klik</span>
              </div>
              <p className="text-emerald-700 leading-relaxed">
                Anda hanya perlu memasukkan link atau mengunggah video. AI akan menyusun sekaligus postingan untuk <strong>seluruh 6 platform</strong>: <strong>Instagram</strong>, <strong>Facebook</strong>, <strong>YouTube</strong>, <strong>TikTok</strong>, <strong>LinkedIn</strong>, dan <strong>Telegram</strong> lengkap dengan hook dan tagar.
              </p>
            </div>
          </div>

          {/* Right Panel: Auto-Generated Multi-Platform Results */}
          <div className="lg:col-span-7 space-y-4">
            {!autoGenResult ? (
              <div className="h-full min-h-[420px] flex flex-col items-center justify-center text-center p-8 bg-white rounded-2xl border border-dashed border-slate-300 text-slate-400">
                <div className="w-14 h-14 rounded-2xl bg-slate-100 flex items-center justify-center mb-3 text-slate-300">
                  <Globe className="w-7 h-7" />
                </div>
                <h4 className="text-sm font-bold text-navy-900 mb-1">Siap Membuat Konten Otomatis</h4>
                <p className="text-xs max-w-sm text-slate-500 leading-relaxed">
                  Masukkan tautan URL web atau unggah video di samping untuk menghasilkan hook viral, intisari materi, dan paket postingan untuk 6 platform sosial media.
                </p>
              </div>
            ) : (
              <div className="space-y-4">
                {/* Meta summary card */}
                <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                  <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                    <div className="flex items-center gap-2">
                      <span className="text-xs font-bold text-navy-900">
                        {autoGenResult.filename ? '🎬 Analisis Video' : '🌐 Ringkasan Artikel'}
                      </span>
                      {autoGenResult.duration_seconds ? (
                        <span className="text-[10px] bg-slate-100 text-slate-600 px-2 py-0.5 rounded-full font-mono">
                          {autoGenResult.duration_seconds}s
                        </span>
                      ) : null}
                    </div>

                    <div className="flex items-center gap-2">
                      {autoGenResult.is_byok ? (
                        <span className="text-[10px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                          BYOK (0 Kredit Terpotong)
                        </span>
                      ) : (
                        <span className="text-[10px] font-bold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600">
                          Biaya: {autoGenResult.credits_used || 0} Kredit
                        </span>
                      )}
                      {onSendToComposer && Array.isArray(autoGenResult.social_posts) && autoGenResult.social_posts.length > 0 && (
                        <button
                          type="button"
                          onClick={() =>
                            handleSendPostsToComposer(
                              autoGenResult.social_posts,
                              autoGenResult.page_title || autoGenResult.filename || 'Konten Auto AI',
                              autoGenResult.summary || autoGenResult.video_summary,
                              autoGenResult.trending_hashtags
                            )
                          }
                          className="text-[11px] font-bold px-3 py-1.5 rounded-xl gradient-ai-bg text-white hover:opacity-95 transition flex items-center gap-1.5"
                        >
                          <Share2 className="w-3.5 h-3.5" />
                          Kirim Semua ({autoGenResult.social_posts.length} Sosmed) ke Composer
                        </button>
                      )}
                    </div>
                  </div>

                  {(autoGenResult.page_title || autoGenResult.filename) && (
                    <h4 className="text-sm font-extrabold text-navy-900">
                      {autoGenResult.page_title || autoGenResult.filename}
                    </h4>
                  )}

                  <p className="text-xs text-slate-600 leading-relaxed bg-slate-50 p-3 rounded-xl border border-slate-100">
                    {autoGenResult.summary || autoGenResult.video_summary}
                  </p>

                  {Array.isArray(autoGenResult.key_takeaways) && autoGenResult.key_takeaways.length > 0 && (
                    <ul className="space-y-1 text-xs text-slate-700 list-disc pl-5">
                      {autoGenResult.key_takeaways.map((pt: string, idx: number) => (
                        <li key={idx}>{pt}</li>
                      ))}
                    </ul>
                  )}
                </div>

                {/* Viral Hook */}
                {autoGenResult.viral_hook && (
                  <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-2">
                    <div className="flex items-center gap-2 text-rose-600 font-bold text-xs uppercase tracking-wider">
                      <Flame className="w-4 h-4" />
                      <span>3-Second Viral Hook</span>
                    </div>
                    <div className="flex items-center justify-between gap-3 p-3 rounded-xl bg-rose-50/50 border border-rose-100 text-xs font-semibold text-rose-950">
                      <span className="leading-snug">"{autoGenResult.viral_hook}"</span>
                      <button
                        onClick={() => handleCopyText(autoGenResult.viral_hook, 200)}
                        className="shrink-0 text-[11px] font-bold text-rose-700 hover:text-rose-900 flex items-center gap-1"
                      >
                        <Copy className="w-3.5 h-3.5" />
                        <span>{copiedIndex === 200 ? 'Tersalin' : 'Salin'}</span>
                      </button>
                    </div>
                  </div>
                )}

                {/* Video Timestamps */}
                {Array.isArray(autoGenResult.key_timestamps) && autoGenResult.key_timestamps.length > 0 && (
                  <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                    <div className="flex items-center gap-2 text-brand-600 font-bold text-xs uppercase tracking-wider">
                      <Clock className="w-4 h-4" />
                      <span>Penanda Waktu &amp; Poin Penting (Timestamps)</span>
                    </div>
                    <div className="divide-y divide-slate-100">
                      {autoGenResult.key_timestamps.map((ts: any, tIdx: number) => (
                        <div key={tIdx} className="py-2 flex items-center gap-3 text-xs">
                          <span className="font-mono font-bold text-brand-600 bg-brand-50 px-2 py-0.5 rounded text-[11px]">
                            {ts.timestamp}
                          </span>
                          <span className="text-slate-700">{ts.topic}</span>
                        </div>
                      ))}
                    </div>
                  </div>
                )}

                {/* Multi-Platform Posts (All 6 Social Media Platforms) */}
                {Array.isArray(autoGenResult.social_posts) && autoGenResult.social_posts.length > 0 && (
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {autoGenResult.social_posts.map((post: any, pIdx: number) => {
                      const tagsText = (post.hashtags || []).map((h: string) => h.startsWith('#') ? h : `#${h}`).join(' ');
                      const fullText = [post.hook, post.caption, tagsText].filter(Boolean).join('\n\n');
                      return (
                        <div key={pIdx} className="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between space-y-3">
                          <div className="space-y-2">
                            <div className="flex items-center justify-between">
                              <span className="text-xs font-bold uppercase tracking-wider px-2.5 py-1 rounded-md bg-navy-900 text-white">
                                {post.platform}
                              </span>
                            </div>
                            {post.hook && (
                              <p className="text-xs font-bold text-slate-900 bg-slate-50 px-2.5 py-1.5 rounded-lg border border-slate-100">
                                {post.hook}
                              </p>
                            )}
                            <p className="text-xs text-slate-700 whitespace-pre-line leading-relaxed max-h-48 overflow-y-auto p-2 bg-slate-50 rounded-xl">
                              {post.caption}
                            </p>
                            {tagsText && (
                              <p className="text-[11px] text-brand-600 font-medium">
                                {tagsText}
                              </p>
                            )}
                          </div>
                          <button
                            onClick={() => handleCopyText(fullText, 300 + pIdx)}
                            className="w-full py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-800 hover:bg-slate-50 transition flex items-center justify-center gap-1.5"
                          >
                            <Copy className="w-3.5 h-3.5" />
                            <span>{copiedIndex === 300 + pIdx ? 'Tersalin!' : `Salin Post ${post.platform}`}</span>
                          </button>
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
