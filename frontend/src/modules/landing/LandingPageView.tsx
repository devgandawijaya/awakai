import React, { useState, useEffect } from 'react';
import {
  Sparkles,
  ArrowRight,
  CheckCircle2,
  Calendar,
  Layers,
  Cpu,
  BarChart2,
  ShieldCheck,
  Video,
  Instagram,
  Facebook,
  Youtube,
  Linkedin,
  Send,
  ChevronDown,
  ChevronUp,
  Loader2,
  X,
  AlertCircle
} from 'lucide-react';
import api from '../../services/api';

interface LandingPageViewProps {
  onGetStarted: () => void;
  onLogin: () => void;
}

export const LandingPageView: React.FC<LandingPageViewProps> = ({
  onGetStarted,
  onLogin,
}) => {
  const [cmsData, setCmsData] = useState<any>(null);
  const [loadingCms, setLoadingCms] = useState<boolean>(true);
  const [openFaqIndex, setOpenFaqIndex] = useState<number | null>(0);
  const [blogs, setBlogs] = useState<any[]>([]);
  const [selectedBlog, setSelectedBlog] = useState<any | null>(null);

  // Contact form state
  const [contactName, setContactName] = useState('');
  const [contactEmail, setContactEmail] = useState('');
  const [contactCompany, setContactCompany] = useState('');
  const [contactMessage, setContactMessage] = useState('');
  const [isSendingContact, setIsSendingContact] = useState(false);
  const [contactFeedback, setContactFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  useEffect(() => {
    api.get('/cms/landing')
      .then(res => {
        if (res.data.success) {
          setCmsData(res.data.data);
        }
      })
      .catch(() => {})
      .finally(() => setLoadingCms(false));

    api.get('/cms/blogs')
      .then(res => {
        if (res.data.success) {
          setBlogs(res.data.data || []);
        }
      })
      .catch(() => {});
  }, []);

  const handleContactSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSendingContact(true);
    setContactFeedback(null);

    try {
      const res = await api.post('/cms/contact', {
        name: contactName,
        email: contactEmail,
        company: contactCompany,
        message: contactMessage,
      });

      if (res.data.success) {
        setContactFeedback({
          type: 'success',
          message: res.data.message || 'Pesan Anda telah diterima. Tim AwakAi akan segera menghubungi Anda.',
        });
        setContactName('');
        setContactEmail('');
        setContactCompany('');
        setContactMessage('');
      }
    } catch (err: any) {
      setContactFeedback({
        type: 'error',
        message: err.response?.data?.message || 'Gagal mengirim pesan. Periksa kembali isian formulir atau coba beberapa saat lagi.',
      });
    } finally {
      setIsSendingContact(false);
    }
  };

  const heroBadge = cmsData?.hero?.badge || 'Platform Multi-Tenant AI Social Media Management Terintegrasi';
  const heroHeadline = cmsData?.hero?.headline;
  const heroSubtitle = cmsData?.hero?.subtitle || 'Dari pembuatan ide naskah, generate variasi platform, transcoding video FFmpeg otomatis, alur approval bertingkat, hingga eksekusi antrean penerbitan mandiri ke Instagram, YouTube, TikTok, Facebook, LinkedIn, dan Telegram.';
  const heroPrimaryCta = cmsData?.hero?.cta_primary || 'Mulai Uji Coba Gratis';
  const heroSecondaryCta = cmsData?.hero?.cta_secondary || 'Masuk ke Workspace';

  const dbPlans: any[] = Array.isArray(cmsData?.plans) ? cmsData.plans : [];
  const cmsFaqs: Array<{ q: string; a: string }> = Array.isArray(cmsData?.faqs?.items)
    ? cmsData.faqs.items
    : Array.isArray(cmsData?.faqs)
    ? cmsData.faqs
    : [];
  const cmsTestimonials: any[] = Array.isArray(cmsData?.testimonials?.items)
    ? cmsData.testimonials.items
    : Array.isArray(cmsData?.testimonials)
    ? cmsData.testimonials
    : [];
  const cmsFeatures: Array<{ title: string; description: string }> = Array.isArray(cmsData?.features?.items)
    ? cmsData.features.items
    : Array.isArray(cmsData?.features)
    ? cmsData.features
    : [];

  const formatPlanPrice = (price: number) => {
    if (!price || price <= 0) return 'Rp 0';
    return 'Rp ' + Number(price).toLocaleString('id-ID');
  };

  const formatPlanStorage = (bytes?: number) => {
    if (!bytes) return 'Penyimpanan Terkelola';
    if (bytes >= 1073741824) return `${Math.round(bytes / 1073741824)} GB Penyimpanan`;
    return `${Math.round(bytes / 1048576)} MB Penyimpanan`;
  };

  return (
    <div className="space-y-24 pb-20">
      {/* Hero Section */}
      <section className="relative pt-12 pb-20 px-4 sm:px-6 lg:px-8 text-center max-w-5xl mx-auto overflow-hidden">
        <div className="inline-flex items-center space-x-2 px-3 py-1.5 rounded-full bg-brand-50 border border-brand-200/80 text-brand-700 text-xs font-bold mb-8">
          <Sparkles className="w-3.5 h-3.5 text-brand-600" />
          <span>{heroBadge}</span>
        </div>

        <h1 className="text-4xl sm:text-6xl font-black text-navy-900 tracking-tight leading-[1.15]">
          {heroHeadline || (
            <>
              Kelola Banyak Brand &amp; Publikasikan Konten Lintas Platform dengan{' '}
              <span className="gradient-ai-text">Kekuatan AI</span>
            </>
          )}
        </h1>

        <p className="mt-6 text-lg sm:text-xl text-slate-600 max-w-3xl mx-auto font-normal leading-relaxed">
          {heroSubtitle}
        </p>

        <div className="mt-10 flex flex-col sm:flex-row items-center justify-center gap-4">
          <button
            onClick={onGetStarted}
            className="w-full sm:w-auto px-8 py-3.5 rounded-xl gradient-ai-bg text-white font-bold text-base shadow-lg shadow-brand-600/30 hover:opacity-95 transition-all flex items-center justify-center space-x-2"
          >
            <span>{heroPrimaryCta}</span>
            <ArrowRight className="w-5 h-5" />
          </button>
          <button
            onClick={onLogin}
            className="w-full sm:w-auto px-8 py-3.5 rounded-xl bg-white text-slate-700 font-bold text-base border border-slate-200 hover:bg-slate-50 transition-all"
          >
            {heroSecondaryCta}
          </button>
        </div>

        {/* Platform Integration Logos */}
        <div id="integrations" className="mt-16 pt-8 border-t border-slate-200">
          <p className="text-xs font-bold uppercase tracking-widest text-slate-400 mb-6">
            Terhubung Resmi Melalui API Platform Media Sosial
          </p>
          <div className="flex flex-wrap items-center justify-center gap-8 sm:gap-12 opacity-80">
            <div className="flex items-center space-x-2 text-slate-700 font-semibold text-sm">
              <Instagram className="w-5 h-5 text-pink-600" />
              <span>Instagram Reels & Feed</span>
            </div>
            <div className="flex items-center space-x-2 text-slate-700 font-semibold text-sm">
              <Youtube className="w-5 h-5 text-red-600" />
              <span>YouTube Shorts</span>
            </div>
            <div className="flex items-center space-x-2 text-slate-700 font-semibold text-sm">
              <span className="font-extrabold text-black text-base">TikTok</span>
              <span>Direct Post</span>
            </div>
            <div className="flex items-center space-x-2 text-slate-700 font-semibold text-sm">
              <Facebook className="w-5 h-5 text-blue-600" />
              <span>Facebook Pages</span>
            </div>
            <div className="flex items-center space-x-2 text-slate-700 font-semibold text-sm">
              <Linkedin className="w-5 h-5 text-blue-700" />
              <span>LinkedIn Pages</span>
            </div>
            <div className="flex items-center space-x-2 text-slate-700 font-semibold text-sm">
              <Send className="w-5 h-5 text-sky-500" />
              <span>Telegram Bot</span>
            </div>
          </div>
        </div>
      </section>

      {/* Feature Showcase Grid */}
      <section id="features" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="text-center max-w-3xl mx-auto mb-16">
          <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-3">Arsitektur Produksi Siap Skala</h2>
          <p className="text-3xl font-extrabold text-navy-900 tracking-tight">
            Dibangun untuk Agensi, UMKM, dan Tim Konten Profesional
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
          {cmsFeatures.length > 0 ? (
            cmsFeatures.map((feat, idx) => {
              const Icons = [Cpu, Video, Layers, Calendar, ShieldCheck, BarChart2];
              const IconComp = Icons[idx % Icons.length];
              return (
                <div key={idx} className="p-8 rounded-2xl bg-white border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
                  <div className="w-12 h-12 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center mb-6">
                    <IconComp className="w-6 h-6" />
                  </div>
                  <h3 className="text-xl font-bold text-navy-900 mb-3">{feat.title}</h3>
                  <p className="text-sm text-slate-600 leading-relaxed">{feat.description}</p>
                </div>
              );
            })
          ) : (
            <>
              <div className="p-8 rounded-2xl bg-white border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
                <div className="w-12 h-12 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center mb-6">
                  <Cpu className="w-6 h-6" />
                </div>
                <h3 className="text-xl font-bold text-navy-900 mb-3">AI Context-Aware Studio</h3>
                <p className="text-sm text-slate-600 leading-relaxed">
                  LLM otomatis menyuntikkan identitas brand, tone of voice, dan target audiens ke setiap prompt caption, hashtag, dan naskah video.
                </p>
              </div>

              <div className="p-8 rounded-2xl bg-white border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
                <div className="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center mb-6">
                  <Video className="w-6 h-6" />
                </div>
                <h3 className="text-xl font-bold text-navy-900 mb-3">FFmpeg Transcoding Pipeline</h3>
                <p className="text-sm text-slate-600 leading-relaxed">
                  Otomatisasi kompresi video, validasi aspek rasio platform (9:16 vs 16:9), dan ekstraksi frame thumbnail pada antrean asinkron.
                </p>
              </div>

              <div className="p-8 rounded-2xl bg-white border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
                <div className="w-12 h-12 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center mb-6">
                  <Layers className="w-6 h-6" />
                </div>
                <h3 className="text-xl font-bold text-navy-900 mb-3">Workflow Approval Berjenjang</h3>
                <p className="text-sm text-slate-600 leading-relaxed">
                  Kreator menulis draf, Editor meninjau, Manager menyetujui. Konten tidak akan terbit tanpa persetujuan resmi.
                </p>
              </div>

              <div className="p-8 rounded-2xl bg-white border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
                <div className="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center mb-6">
                  <Calendar className="w-6 h-6" />
                </div>
                <h3 className="text-xl font-bold text-navy-900 mb-3">Visual Content Calendar</h3>
                <p className="text-sm text-slate-600 leading-relaxed">
                  Tampilan bulanan, mingguan, dan harian dengan kemampuan drag-and-drop rescheduling dan rekomendasi waktu posting terbaik.
                </p>
              </div>

              <div className="p-8 rounded-2xl bg-white border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
                <div className="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-6">
                  <ShieldCheck className="w-6 h-6" />
                </div>
                <h3 className="text-xl font-bold text-navy-900 mb-3">Zero Data Leakage Multi-Tenant</h3>
                <p className="text-sm text-slate-600 leading-relaxed">
                  Isolasi database ketat dengan Global Scope Company dan token AES-256-CBC, menjamin privasi data antar-klien agensi.
                </p>
              </div>

              <div className="p-8 rounded-2xl bg-white border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
                <div className="w-12 h-12 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center mb-6">
                  <BarChart2 className="w-6 h-6" />
                </div>
                <h3 className="text-xl font-bold text-navy-900 mb-3">Sinkronisasi Analitik &amp; Ekspor</h3>
                <p className="text-sm text-slate-600 leading-relaxed">
                  Tarik metrik resmi performa reach, impressions, dan engagement ke dashboard eksekutif serta ekspor laporan HTML dan CSV.
                </p>
              </div>
            </>
          )}
        </div>
      </section>

      {/* Pricing Table Section (Dynamic from /cms/landing plans) */}
      <section id="pricing" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="text-center max-w-3xl mx-auto mb-16">
          <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-3">Harga Transparan</h2>
          <p className="text-3xl font-extrabold text-navy-900 tracking-tight">
            Pilih Paket yang Sesuai dengan Kebutuhan Tim Anda
          </p>
        </div>

        {loadingCms ? (
          <div className="grid grid-cols-1 md:grid-cols-4 gap-6">
            {[1, 2, 3, 4].map((i) => (
              <div key={i} className="h-80 rounded-2xl bg-white border border-slate-200 p-6 animate-pulse" />
            ))}
          </div>
        ) : dbPlans.length === 0 ? (
          <div className="p-10 text-center bg-white rounded-2xl border border-slate-200 text-xs text-slate-500">
            Data paket langganan sedang dimuat dari server. Klik "Mulai Uji Coba Gratis" untuk melihat paket di dalam workspace.
          </div>
        ) : (
          <div
            className={`grid grid-cols-1 md:grid-cols-2 gap-6 ${
              dbPlans.length === 1
                ? 'lg:grid-cols-1'
                : dbPlans.length === 2
                ? 'lg:grid-cols-2'
                : dbPlans.length === 3
                ? 'lg:grid-cols-3'
                : 'lg:grid-cols-4'
            }`}
          >
            {dbPlans.map((plan: any) => {
              const isPopular = Boolean(plan.is_popular || plan.slug === 'pro');
              return (
                <div
                  key={plan.id || plan.slug}
                  className={`p-6 rounded-2xl flex flex-col justify-between relative ${
                    isPopular
                      ? 'bg-navy-900 text-white border-2 border-brand-500 shadow-xl'
                      : 'bg-white border border-slate-200 text-navy-900'
                  }`}
                >
                  {isPopular && (
                    <span className="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full gradient-ai-bg text-[10px] font-bold text-white uppercase tracking-wider">
                      Paling Populer
                    </span>
                  )}
                  <div>
                    <h4 className="text-lg font-bold">{plan.name}</h4>
                    <p className={`text-xs mt-1 ${isPopular ? 'text-slate-400' : 'text-slate-500'}`}>
                      {plan.description || 'Paket langganan workspace multi-tenant'}
                    </p>
                    <div className="mt-4 text-2xl font-extrabold">
                      {formatPlanPrice(plan.price_monthly)}
                      {plan.price_monthly > 0 && (
                        <span className={`text-xs font-normal ${isPopular ? 'text-slate-400' : 'text-slate-500'}`}>/bln</span>
                      )}
                    </div>
                    <ul className={`mt-6 space-y-2.5 text-xs ${isPopular ? 'text-slate-300' : 'text-slate-600'}`}>
                      <li className="flex items-center">
                        <CheckCircle2 className={`w-4 h-4 mr-2 shrink-0 ${isPopular ? 'text-brand-400' : 'text-emerald-500'}`} />
                        {plan.max_brands >= 999 || plan.max_brands < 0 ? 'Unlimited Brand' : `${plan.max_brands} Brand`}
                      </li>
                      <li className="flex items-center">
                        <CheckCircle2 className={`w-4 h-4 mr-2 shrink-0 ${isPopular ? 'text-brand-400' : 'text-emerald-500'}`} />
                        {plan.max_social_accounts >= 999 ? 'Unlimited Akun Sosial' : `${plan.max_social_accounts} Akun Sosial`}
                      </li>
                      <li className="flex items-center">
                        <CheckCircle2 className={`w-4 h-4 mr-2 shrink-0 ${isPopular ? 'text-brand-400' : 'text-emerald-500'}`} />
                        {plan.max_team_members} Anggota Tim
                      </li>
                      <li className="flex items-center">
                        <CheckCircle2 className={`w-4 h-4 mr-2 shrink-0 ${isPopular ? 'text-brand-400' : 'text-emerald-500'}`} />
                        {formatPlanStorage(plan.max_storage_bytes)}
                      </li>
                      <li className="flex items-center">
                        <CheckCircle2 className={`w-4 h-4 mr-2 shrink-0 ${isPopular ? 'text-brand-400' : 'text-emerald-500'}`} />
                        {Number(plan.monthly_ai_credits || 0).toLocaleString('id-ID')} Kredit AI/bln
                      </li>
                    </ul>
                  </div>
                  <button
                    onClick={onGetStarted}
                    className={`mt-8 w-full py-2.5 rounded-lg font-bold text-xs transition-all ${
                      isPopular
                        ? 'gradient-ai-bg text-white shadow-md shadow-brand-500/30 hover:opacity-95'
                        : 'border border-slate-300 text-slate-700 hover:bg-slate-50'
                    }`}
                  >
                    {plan.price_monthly <= 0 ? 'Mulai Gratis' : `Pilih ${plan.name}`}
                  </button>
                </div>
              );
            })}
          </div>
        )}
      </section>

      {/* Testimonials from CMS (rendered when seeded in database) */}
      {cmsTestimonials.length > 0 && (
        <section className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
          <div className="text-center max-w-3xl mx-auto mb-12">
            <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-2">Dipercaya Tim Konten</h2>
            <p className="text-3xl font-extrabold text-navy-900 tracking-tight">Apa Kata Pengguna AwakAi</p>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
            {cmsTestimonials.map((item: any, idx: number) => (
              <div key={idx} className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                <p className="text-xs text-slate-600 leading-relaxed italic">"{item.quote || item.content}"</p>
                <div className="pt-3 border-t border-slate-100">
                  <div className="text-xs font-bold text-navy-900">{item.name || item.author}</div>
                  <div className="text-[11px] text-slate-400">{item.role || item.company}</div>
                </div>
              </div>
            ))}
          </div>
        </section>
      )}

      {/* FAQ Section */}
      <section id="faq" className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="text-center mb-12">
          <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-2">Tanya Jawab Populer</h2>
          <p className="text-3xl font-extrabold text-navy-900 tracking-tight">
            Pertanyaan yang Sering Diajukan
          </p>
        </div>

        <div className="space-y-3">
          {(cmsFaqs.length > 0
            ? cmsFaqs
            : [
                {
                  q: 'Bagaimana AwakAi menghubungkan akun Instagram dan Facebook?',
                  a: 'AwakAi menggunakan Meta Graph API resmi. Akun Instagram wajib bertipe Business atau Creator dan ditautkan ke Facebook Page yang Anda kelola. Seluruh token otentikasi dienkripsi dengan standar AES-256-CBC.',
                },
                {
                  q: 'Apakah AwakAi mendukung auto-posting TikTok secara langsung?',
                  a: 'Ya, AwakAi terintegrasi langsung dengan TikTok Content Posting API. Video akan diproses otomatis oleh FFmpeg sehingga siap dipublikasikan tanpa intervensi manual.',
                },
                {
                  q: 'Bagaimana sistem menjamin data antar-klien tidak bocor?',
                  a: 'AwakAi menerapkan isolasi Multi-Tenant yang ditegakkan di tingkat ORM melalui CompanyScope. Setiap permintaan API wajib menyertakan token Bearer dan header X-Company-ID.',
                },
              ]
          ).map((faq, idx) => (
            <div
              key={idx}
              className="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm transition-all"
            >
              <button
                onClick={() => setOpenFaqIndex(openFaqIndex === idx ? null : idx)}
                className="w-full p-5 text-left flex items-center justify-between text-sm font-bold text-navy-900 hover:text-brand-600"
              >
                <span>{faq.q}</span>
                {openFaqIndex === idx ? (
                  <ChevronUp className="w-4 h-4 text-brand-600 flex-shrink-0 ml-2" />
                ) : (
                  <ChevronDown className="w-4 h-4 text-slate-400 flex-shrink-0 ml-2" />
                )}
              </button>
              {openFaqIndex === idx && (
                <div className="px-5 pb-5 text-xs text-slate-600 leading-relaxed border-t border-slate-100 pt-3">
                  {faq.a}
                </div>
              )}
            </div>
          ))}
        </div>
      </section>

      {/* Blog & Strategy Articles Section */}
      <section id="blog" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="text-center max-w-3xl mx-auto mb-12">
          <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-2">Wawasan &amp; Strategi</h2>
          <p className="text-3xl font-extrabold text-navy-900 tracking-tight">
            Artikel Terkini Manajemen Media Sosial
          </p>
        </div>

        {blogs.length === 0 ? (
          <div className="p-8 text-center bg-white rounded-2xl border border-slate-200 text-xs text-slate-500">
            Belum ada artikel publik yang diterbitkan. Silakan kelola artikel melalui database CMS blog.
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
            {blogs.map((b, idx) => (
              <div
                key={b.id || idx}
                onClick={() => setSelectedBlog(b)}
                className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md hover:border-brand-300 cursor-pointer transition-all"
              >
                <div>
                  <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-brand-50 text-brand-700">
                    {b.category || 'ARTIKEL'}
                  </span>
                  <h3 className="text-base font-bold text-navy-900 mt-3 mb-2 line-clamp-2">
                    {b.title}
                  </h3>
                  <p className="text-xs text-slate-500 line-clamp-3 leading-relaxed">
                    {b.excerpt}
                  </p>
                </div>
                <div className="pt-4 mt-4 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                  <span>{b.author_name || 'Tim AwakAi'}</span>
                  <span>{b.published_at ? new Date(b.published_at).toLocaleDateString('id-ID') : 'Terbaru'}</span>
                </div>
              </div>
            ))}
          </div>
        )}
      </section>

      {/* Blog Article Reader Modal */}
      {selectedBlog && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-navy-950/60 backdrop-blur-sm p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full p-6 sm:p-8 shadow-2xl border border-slate-100 max-h-[85vh] overflow-y-auto">
            <div className="flex items-start justify-between gap-4 pb-4 border-b border-slate-100">
              <div>
                <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-brand-50 text-brand-700">
                  {selectedBlog.category || 'ARTIKEL'}
                </span>
                <h3 className="text-xl font-black text-navy-900 mt-2">{selectedBlog.title}</h3>
                <p className="text-xs text-slate-400 mt-1">
                  {selectedBlog.author_name || 'Tim AwakAi'} •{' '}
                  {selectedBlog.published_at ? new Date(selectedBlog.published_at).toLocaleDateString('id-ID') : ''}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setSelectedBlog(null)}
                className="p-2 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="mt-5 text-sm text-slate-700 leading-relaxed whitespace-pre-line">
              {selectedBlog.content || selectedBlog.excerpt}
            </div>
          </div>
        </div>
      )}

      {/* Contact Sales / Inquiries Section */}
      <section id="contact" className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="bg-white rounded-3xl p-8 sm:p-12 border border-slate-200 shadow-sm">
          <div className="text-center max-w-2xl mx-auto mb-8">
            <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-2">Konsultasi Enterprise</h2>
            <h3 className="text-2xl sm:text-3xl font-extrabold text-navy-900">
              Ada Pertanyaan Khusus untuk Tim Kami?
            </h3>
            <p className="text-xs sm:text-sm text-slate-500 mt-2">
              Diskusikan kebutuhan kustom agensi, penawaran kuota besar, atau demo langsung bersama tim spesialis AwakAi.
            </p>
          </div>

          {contactFeedback && (
            <div
              className={`mb-6 p-4 rounded-xl border text-xs font-semibold flex items-center gap-2 ${
                contactFeedback.type === 'error'
                  ? 'bg-rose-50 border-rose-200 text-rose-800'
                  : 'bg-emerald-50 border-emerald-200 text-emerald-800'
              }`}
            >
              {contactFeedback.type === 'error' ? (
                <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
              ) : (
                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              )}
              <span>{contactFeedback.message}</span>
            </div>
          )}

          <form onSubmit={handleContactSubmit} className="space-y-4 max-w-xl mx-auto">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                <input
                  type="text"
                  required
                  placeholder="Contoh: Rian Pratama"
                  value={contactName}
                  onChange={(e) => setContactName(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">Alamat Email Kerja *</label>
                <input
                  type="email"
                  required
                  placeholder="rian@perusahaan.com"
                  value={contactEmail}
                  onChange={(e) => setContactEmail(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
              </div>
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Nama Perusahaan / Agensi</label>
              <input
                type="text"
                placeholder="PT Solusi Media Kreatif"
                value={contactCompany}
                onChange={(e) => setContactCompany(e.target.value)}
                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>

            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Pesan / Kebutuhan Tim Anda *</label>
              <textarea
                required
                rows={3}
                placeholder="Ceritakan berapa akun sosial dan brand yang Anda kelola..."
                value={contactMessage}
                onChange={(e) => setContactMessage(e.target.value)}
                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
              />
            </div>

            <button
              type="submit"
              disabled={isSendingContact}
              className="w-full py-3 rounded-xl gradient-ai-bg text-white font-bold text-xs shadow-md shadow-brand-500/20 hover:opacity-95 transition flex items-center justify-center gap-2 disabled:opacity-50"
            >
              {isSendingContact ? <Loader2 className="w-4 h-4 animate-spin" /> : <Send className="w-4 h-4" />}
              <span>Kirimkan Pesan Saya</span>
            </button>
          </form>
        </div>
      </section>

      {/* CTA Bottom Banner */}
      <section className="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="rounded-3xl gradient-ai-bg p-8 sm:p-12 text-center text-white shadow-xl shadow-brand-500/20">
          <h3 className="text-3xl sm:text-4xl font-extrabold tracking-tight">
            {cmsData?.cta?.headline || 'Tingkatkan Efisiensi Tim Konten Anda Hari Ini'}
          </h3>
          <p className="mt-4 text-base sm:text-lg text-brand-100 max-w-2xl mx-auto font-normal">
            {cmsData?.cta?.subtitle || 'Daftar sekarang dan mulai uji coba paket gratis tanpa kartu kredit.'}
          </p>
          <button
            onClick={onGetStarted}
            className="mt-8 px-8 py-3.5 rounded-xl bg-white text-brand-700 font-bold text-sm shadow-md hover:bg-brand-50 transition-all inline-flex items-center space-x-2"
          >
            <span>{cmsData?.cta?.button_text || 'Daftar Sekarang Secara Gratis'}</span>
            <ArrowRight className="w-4 h-4" />
          </button>
        </div>
      </section>
    </div>
  );
};
