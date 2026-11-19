import React, { useState, useEffect } from 'react';
import { Plus, Tag, Palette, MessageSquare, Loader2, Trash2 } from 'lucide-react';
import api from '../../services/api';

export const BrandManagementView: React.FC = () => {
  const [brands, setBrands] = useState<any[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [isModalOpen, setIsModalOpen] = useState(false);

  // Form states
  const [name, setName] = useState('');
  const [brandVoice, setBrandVoice] = useState('');
  const [primaryColor, setPrimaryColor] = useState('#4F46E5');
  const [targetAudience, setTargetAudience] = useState('');
  const [writingRules, setWritingRules] = useState('');
  const [defaultHashtags, setDefaultHashtags] = useState('#BrandUpdate, #Trending');
  const [isSubmitting, setIsSubmitting] = useState(false);

  const fetchBrands = async () => {
    try {
      const res = await api.get('/brands');
      if (res.data.success) {
        setBrands(res.data.data);
      }
    } catch (err) {
      console.error('Gagal mengambil data brand:', err);
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    fetchBrands();
  }, []);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSubmitting(true);

    try {
      const hashtagsArray = defaultHashtags
        .split(',')
        .map((h) => h.trim())
        .filter(Boolean);

      const payload = {
        name,
        brand_voice: brandVoice,
        brand_colors: [{ name: 'primary', hex: primaryColor }],
        default_hashtags: hashtagsArray,
        guidelines: {
          tone_of_voice: brandVoice,
          target_audience: targetAudience,
          writing_rules: writingRules,
        },
      };

      const res = await api.post('/brands', payload);
      if (res.data.success) {
        setIsModalOpen(false);
        setName('');
        setBrandVoice('');
        setTargetAudience('');
        setWritingRules('');
        fetchBrands();
      }
    } catch (err) {
      console.error('Gagal membuat brand:', err);
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleDelete = async (brandId: string) => {
    if (!window.confirm('Yakin ingin menghapus brand ini? Seluruh postingan terkait akan terpengaruh.')) return;
    try {
      await api.delete(`/brands/${brandId}`);
      fetchBrands();
    } catch (err) {
      console.error('Gagal menghapus brand:', err);
    }
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
          <h2 className="text-xl font-extrabold text-navy-900 tracking-tight">Manajemen Brand & Pedoman AI</h2>
          <p className="text-xs text-slate-500 mt-1">
            Kelola identitas brand, palet warna, dan brand voice yang menjadi acuan otomatis bagi AI Content Studio.
          </p>
        </div>
        <button
          onClick={() => setIsModalOpen(true)}
          className="px-4 py-2.5 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md shadow-brand-500/20 hover:opacity-95 transition-all flex items-center space-x-2"
        >
          <Plus className="w-4 h-4" />
          <span>Tambah Brand Baru</span>
        </button>
      </div>

      {/* Brands Grid */}
      {isLoading ? (
        <div className="py-20 text-center text-slate-400">
          <Loader2 className="w-8 h-8 animate-spin mx-auto mb-2 text-brand-500" />
          <span className="text-xs">Memuat data brand...</span>
        </div>
      ) : brands.length === 0 ? (
        <div className="p-12 text-center bg-white rounded-2xl border border-slate-200">
          <p className="text-sm font-semibold text-slate-600">Belum ada brand yang terdaftar.</p>
          <p className="text-xs text-slate-400 mt-1">Klik tombol di atas untuk membuat brand pertama Anda.</p>
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {brands.map((brand) => (
            <div key={brand.id} className="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col justify-between hover:shadow-md transition-shadow">
              <div>
                <div className="flex items-center justify-between mb-4">
                  <div className="flex items-center space-x-3">
                    <div
                      className="w-10 h-10 rounded-xl flex items-center justify-center text-white font-extrabold text-sm shadow-sm"
                      style={{ backgroundColor: brand.brand_colors?.[0]?.hex || '#4F46E5' }}
                    >
                      {brand.name.substring(0, 2).toUpperCase()}
                    </div>
                    <div>
                      <h3 className="text-base font-bold text-navy-900">{brand.name}</h3>
                      <span className="text-[11px] text-slate-400 font-mono">/{brand.slug}</span>
                    </div>
                  </div>
                  <button
                    onClick={() => handleDelete(brand.id)}
                    className="p-1.5 text-slate-300 hover:text-rose-500 rounded-lg hover:bg-rose-50 transition-colors"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </div>

                {brand.brand_voice && (
                  <div className="mt-3 p-3 bg-slate-50 rounded-xl border border-slate-100 text-xs text-slate-600">
                    <div className="flex items-center space-x-1.5 font-bold text-slate-700 text-[11px] mb-1">
                      <MessageSquare className="w-3.5 h-3.5 text-brand-600" />
                      <span>Brand Voice & Tone</span>
                    </div>
                    <p className="line-clamp-2">{brand.brand_voice}</p>
                  </div>
                )}

                {brand.default_hashtags && brand.default_hashtags.length > 0 && (
                  <div className="mt-3 flex flex-wrap gap-1.5">
                    {brand.default_hashtags.map((tag: string, idx: number) => (
                      <span key={idx} className="text-[10px] font-semibold bg-brand-50 text-brand-700 px-2 py-0.5 rounded-md flex items-center">
                        <Tag className="w-2.5 h-2.5 mr-1" />
                        {tag}
                      </span>
                    ))}
                  </div>
                )}
              </div>

              <div className="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                <span className="flex items-center space-x-1.5">
                  <Palette className="w-3.5 h-3.5 text-slate-400" />
                  <span className="font-mono">{brand.brand_colors?.[0]?.hex || '#4F46E5'}</span>
                </span>
                <span className="text-[11px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded">
                  AI Context Ready
                </span>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Modal Tambah Brand */}
      {isModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 max-h-[90vh] overflow-y-auto">
            <h3 className="text-lg font-bold text-navy-900 mb-4">Buat Brand Baru</h3>

            <form onSubmit={handleSubmit} className="space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Nama Brand
                </label>
                <input
                  type="text"
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="Contoh: Awak Streetwear"
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Warna Utama Brand (Hex)
                </label>
                <div className="flex items-center space-x-2">
                  <input
                    type="color"
                    value={primaryColor}
                    onChange={(e) => setPrimaryColor(e.target.value)}
                    className="w-10 h-10 rounded-lg cursor-pointer border border-slate-200 p-0.5"
                  />
                  <input
                    type="text"
                    value={primaryColor}
                    onChange={(e) => setPrimaryColor(e.target.value)}
                    className="flex-1 px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-brand-500"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Brand Voice / Nada Bicara
                </label>
                <textarea
                  rows={2}
                  value={brandVoice}
                  onChange={(e) => setBrandVoice(e.target.value)}
                  placeholder="Contoh: Trendy, ramah, energik, menggunakan bahasa gaul yang santun"
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Target Audiens (Konteks AI)
                </label>
                <input
                  type="text"
                  value={targetAudience}
                  onChange={(e) => setTargetAudience(e.target.value)}
                  placeholder="Contoh: Anak muda usia 18-30 tahun pencinta fashion & lifestyle"
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Hashtags Default (Pisahkan dengan koma)
                </label>
                <input
                  type="text"
                  value={defaultHashtags}
                  onChange={(e) => setDefaultHashtags(e.target.value)}
                  placeholder="#OOTD, #StyleIndo, #NewDrop"
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                />
              </div>

              <div className="pt-4 flex items-center justify-end space-x-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setIsModalOpen(false)}
                  className="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={isSubmitting}
                  className="px-5 py-2 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md hover:opacity-95 disabled:opacity-50"
                >
                  {isSubmitting ? 'Menyimpan...' : 'Simpan Brand'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
