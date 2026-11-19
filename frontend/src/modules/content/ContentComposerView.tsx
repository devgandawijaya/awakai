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
  MoreHorizontal
} from 'lucide-react';
import api from '../../services/api';

export const ContentComposerView: React.FC = () => {
  const [brands, setBrands] = useState<any[]>([]);
  const [selectedBrandId, setSelectedBrandId] = useState('');
  const [title, setTitle] = useState('');
  const [masterCaption, setMasterCaption] = useState('');
  const [masterHashtags, setMasterHashtags] = useState('#AwakAi, #SocialMedia');
  const [selectedPlatforms, setSelectedPlatforms] = useState<string[]>(['instagram', 'tiktok', 'linkedin']);
  const [activeVariantTab, setActiveVariantTab] = useState<string>('master');
  const [activePreviewPlatform, setActivePreviewPlatform] = useState<string>('instagram');

  // Platform variants custom captions
  const [variantCaptions, setVariantCaptions] = useState<Record<string, string>>({
    instagram: '',
    tiktok: '',
    linkedin: '',
    facebook: '',
    youtube: '',
    telegram: '',
  });

  const [scheduledAt, setScheduledAt] = useState('');
  const [availableMedia, setAvailableMedia] = useState<any[]>([]);
  const [selectedMediaIds, setSelectedMediaIds] = useState<string[]>([]);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [feedback, setFeedback] = useState<string | null>(null);

  useEffect(() => {
    // Fetch brands
    api.get('/brands').then((res) => {
      if (res.data.success && res.data.data.length > 0) {
        setBrands(res.data.data);
        setSelectedBrandId(res.data.data[0].id);
      }
    });

    // Fetch media library assets
    api.get('/media/assets').then((res) => {
      if (res.data.success) {
        setAvailableMedia(res.data.data);
      }
    });
  }, []);

  const togglePlatform = (code: string) => {
    if (selectedPlatforms.includes(code)) {
      setSelectedPlatforms(selectedPlatforms.filter((p) => p !== code));
    } else {
      setSelectedPlatforms([...selectedPlatforms, code]);
    }
  };

  const handleSavePost = async (actionStatus: 'draft' | 'pending_approval' | 'scheduled') => {
    if (!selectedBrandId) {
      alert('Pilih brand terlebih dahulu.');
      return;
    }

    setIsSubmitting(true);
    setFeedback(null);

    const hashtagsArr = masterHashtags.split(',').map((h) => h.trim()).filter(Boolean);

    // Prepare platform variants payload
    const variantsPayload = selectedPlatforms.map((code) => ({
      platform_code: code,
      caption: variantCaptions[code] || masterCaption,
      hashtags: hashtagsArr,
      specific_metadata: code === 'instagram' ? { first_comment: 'Link di bio!' } : {},
    }));

    const payload = {
      brand_id: selectedBrandId,
      title: title || 'Kampanye Konten Baru',
      master_caption: masterCaption,
      master_hashtags: hashtagsArr,
      status: actionStatus,
      scheduled_at: actionStatus === 'scheduled' ? scheduledAt : null,
      media_asset_ids: selectedMediaIds,
      variants: variantsPayload,
    };

    try {
      const res = await api.post('/content/posts', payload);
      if (res.data.success) {
        setFeedback(`Konten berhasil disimpan dengan status: ${actionStatus.toUpperCase()}!`);
      }
    } catch (err: any) {
      setFeedback(err.response?.data?.message || 'Gagal menyimpan konten.');
    } finally {
      setIsSubmitting(false);
    }
  };

  const handlePublishNow = async () => {
    if (!selectedBrandId) {
      alert('Pilih brand terlebih dahulu.');
      return;
    }

    if (!confirm('Apakah Anda yakin ingin mempublikasikan konten ini sekarang ke semua saluran resmi terhubung?')) {
      return;
    }

    setIsSubmitting(true);
    setFeedback(null);

    try {
      // 1. Fetch connected accounts for this brand
      const accRes = await api.get(`/social/accounts?brand_id=${selectedBrandId}`);
      const connectedAccounts = accRes.data.data || [];

      if (connectedAccounts.length === 0) {
        setFeedback('Tidak ditemukan akun media sosial terhubung untuk Brand ini. Hubungkan akun di menu Akun Terhubung terlebih dahulu.');
        setIsSubmitting(false);
        return;
      }

      // Filter accounts matching selected platforms if any
      const matchingAccounts = selectedPlatforms.length > 0
        ? connectedAccounts.filter((a: any) => selectedPlatforms.includes(a.platform_code))
        : connectedAccounts;

      const targetAccountIds = (matchingAccounts.length > 0 ? matchingAccounts : connectedAccounts).map((a: any) => a.id);

      // 2. Save post with approved status
      const hashtagsArr = masterHashtags.split(',').map((h) => h.trim()).filter(Boolean);
      const variantsPayload = selectedPlatforms.map((code) => ({
        platform_code: code,
        caption: variantCaptions[code] || masterCaption,
        hashtags: hashtagsArr,
        specific_metadata: code === 'instagram' ? { first_comment: 'Link di bio!' } : {},
      }));

      const postRes = await api.post('/content/posts', {
        brand_id: selectedBrandId,
        title: title || 'Publikasi Instan',
        master_caption: masterCaption,
        master_hashtags: hashtagsArr,
        status: 'approved',
        scheduled_at: new Date().toISOString(),
        media_asset_ids: selectedMediaIds,
        variants: variantsPayload,
      });

      const postId = postRes.data.data.id;

      // 3. Trigger Publish Now
      const pubRes = await api.post('/publishing/publish-now', {
        post_id: postId,
        target_account_ids: targetAccountIds,
      });

      if (pubRes.data.success) {
        setFeedback(`Konten berhasil dimasukkan ke antrean publikasi (${targetAccountIds.length} saluran)! Cek progres di menu Monitor Antrean.`);
      }
    } catch (err: any) {
      setFeedback(err.response?.data?.message || 'Gagal mempublikasikan konten secara instan.');
    } finally {
      setIsSubmitting(false);
    }
  };

  const selectedMediaAssets = availableMedia.filter((m) => selectedMediaIds.includes(m.id));

  return (
    <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 pb-12">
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
                  className={`w-20 h-20 rounded-xl relative cursor-pointer border-2 overflow-hidden flex-shrink-0 transition-all ${
                    isSelected ? 'border-brand-600 ring-2 ring-brand-500/20' : 'border-slate-200 opacity-60 hover:opacity-100'
                  }`}
                >
                  <img
                    src={media.thumbnail_url || media.original_file_url}
                    alt={media.original_filename}
                    className="w-full h-full object-cover"
                  />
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
          <div className="p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-semibold flex items-center space-x-2">
            <CheckCircle2 className="w-4 h-4 text-emerald-600" />
            <span>{feedback}</span>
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
        <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
          <span className="text-xs font-bold text-slate-600 uppercase tracking-wider">
            Live Preview Platform
          </span>
          <div className="flex items-center space-x-1.5">
            {['instagram', 'tiktok', 'linkedin'].map((plat) => (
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
        <div className="bg-white rounded-3xl border border-slate-300/80 shadow-lg overflow-hidden max-w-sm mx-auto">
          {/* Instagram Post Simulator */}
          {activePreviewPlatform === 'instagram' && (
            <div>
              {/* Header */}
              <div className="p-3 flex items-center justify-between border-b border-slate-100">
                <div className="flex items-center space-x-2.5">
                  <div className="w-8 h-8 rounded-full bg-gradient-to-tr from-amber-500 to-pink-500 p-0.5">
                    <div className="w-full h-full rounded-full bg-white flex items-center justify-center text-[10px] font-bold">
                      {brands.find((b) => b.id === selectedBrandId)?.name?.substring(0, 2) || 'AW'}
                    </div>
                  </div>
                  <div>
                    <div className="text-xs font-bold text-slate-900 leading-tight">
                      {brands.find((b) => b.id === selectedBrandId)?.slug || 'awak.brand'}
                    </div>
                    <span className="text-[10px] text-slate-400">Sponsored • AwakAi Engine</span>
                  </div>
                </div>
                <MoreHorizontal className="w-4 h-4 text-slate-500" />
              </div>

              {/* Media Asset Preview */}
              <div className="aspect-square bg-slate-100 flex items-center justify-center overflow-hidden">
                {selectedMediaAssets.length > 0 ? (
                  <img
                    src={selectedMediaAssets[0].original_file_url}
                    alt="Preview"
                    className="w-full h-full object-cover"
                  />
                ) : (
                  <div className="text-center p-6 text-slate-400">
                    <ImageIcon className="w-12 h-12 mx-auto mb-2 text-slate-300" />
                    <span className="text-xs font-semibold">Pilih media dari pustaka</span>
                  </div>
                )}
              </div>

              {/* Action Bar */}
              <div className="p-3">
                <div className="flex items-center justify-between mb-2">
                  <div className="flex items-center space-x-3 text-slate-800">
                    <Heart className="w-5 h-5 hover:text-red-500 cursor-pointer" />
                    <MessageSquare className="w-5 h-5 cursor-pointer" />
                    <Send className="w-5 h-5 cursor-pointer" />
                  </div>
                  <Bookmark className="w-5 h-5 text-slate-800 cursor-pointer" />
                </div>
                <div className="text-xs font-bold text-slate-900 mb-1">1,248 likes</div>
                <div className="text-xs text-slate-800 leading-relaxed">
                  <span className="font-bold mr-1.5">
                    {brands.find((b) => b.id === selectedBrandId)?.slug || 'awak.brand'}
                  </span>
                  {variantCaptions['instagram'] || masterCaption || 'Tulis caption pada editor di sebelah kiri...'}
                </div>
                <div className="text-xs text-brand-600 font-semibold mt-1">
                  {masterHashtags}
                </div>
                <div className="text-[10px] text-slate-400 uppercase mt-2">2 hours ago</div>
              </div>
            </div>
          )}

          {/* TikTok Post Simulator */}
          {activePreviewPlatform === 'tiktok' && (
            <div className="bg-black text-white aspect-[9/16] relative flex flex-col justify-between p-4 overflow-hidden rounded-3xl">
              {selectedMediaAssets.length > 0 ? (
                <img
                  src={selectedMediaAssets[0].original_file_url}
                  alt="TikTok Preview"
                  className="absolute inset-0 w-full h-full object-cover opacity-80"
                />
              ) : (
                <div className="absolute inset-0 flex items-center justify-center text-slate-500 text-xs">
                  Pratinjau Video 9:16
                </div>
              )}
              <div className="relative z-10 text-xs font-bold">TikTok Feed</div>
              <div className="relative z-10 space-y-2">
                <div className="font-bold text-sm">@{brands.find((b) => b.id === selectedBrandId)?.slug || 'awak_brand'}</div>
                <p className="text-xs line-clamp-3">
                  {variantCaptions['tiktok'] || masterCaption || 'Caption postingan TikTok...'}
                </p>
                <div className="text-[11px] text-brand-300 font-semibold">{masterHashtags}</div>
              </div>
            </div>
          )}

          {/* LinkedIn Post Simulator */}
          {activePreviewPlatform === 'linkedin' && (
            <div className="p-4 space-y-3 text-slate-900 text-xs">
              <div className="flex items-center space-x-2">
                <div className="w-10 h-10 rounded-md bg-blue-700 text-white font-bold flex items-center justify-center">
                  IN
                </div>
                <div>
                  <div className="font-bold text-sm">{brands.find((b) => b.id === selectedBrandId)?.name || 'Company Name'}</div>
                  <div className="text-[10px] text-slate-400">12,500 followers • Promoted</div>
                </div>
              </div>
              <p className="leading-relaxed whitespace-pre-line">
                {variantCaptions['linkedin'] || masterCaption || 'Pratinjau postingan resmi di LinkedIn...'}
              </p>
              <div className="text-brand-700 font-semibold">{masterHashtags}</div>
              {selectedMediaAssets.length > 0 && (
                <div className="rounded-lg overflow-hidden border border-slate-200 aspect-video">
                  <img
                    src={selectedMediaAssets[0].original_file_url}
                    alt="LinkedIn"
                    className="w-full h-full object-cover"
                  />
                </div>
              )}
            </div>
          )}
        </div>
      </div>
    </div>
  );
};
