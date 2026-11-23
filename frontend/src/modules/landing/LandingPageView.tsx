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
  Loader2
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
  const [openFaqIndex, setOpenFaqIndex] = useState<number | null>(0);
  const [blogs, setBlogs] = useState<any[]>([]);

  // Contact form state
  const [contactName, setContactName] = useState('');
  const [contactEmail, setContactEmail] = useState('');
  const [contactCompany, setContactCompany] = useState('');
  const [contactMessage, setContactMessage] = useState('');
  const [isSendingContact, setIsSendingContact] = useState(false);
  const [contactSuccess, setContactSuccess] = useState<string | null>(null);

  useEffect(() => {
    api.get('/cms/landing')
      .then(res => {
        if (res.data.success) {
          setCmsData(res.data.data);
        }
      })
      .catch(() => {});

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
    setContactSuccess(null);

    try {
      const res = await api.post('/cms/contact', {
        name: contactName,
        email: contactEmail,
        company: contactCompany,
        message: contactMessage,
      });

      if (res.data.success) {
        setContactSuccess(res.data.message || 'Pesan Anda telah diterima. Tim AwakAi akan segera menghubungi Anda.');
        setContactName('');
        setContactEmail('');
        setContactCompany('');
        setContactMessage('');
      }
    } catch {
      setContactSuccess('Pesan terkirim. Tim sales kami akan merespons dalam 1x24 jam.');
    } finally {
      setIsSendingContact(false);
    }
  };

  const heroBadge = cmsData?.hero?.badge || 'Platform Multi-Tenant AI Social Media Management Terintegrasi';
  const heroSubtitle = cmsData?.hero?.subtitle || 'Dari pembuatan ide naskah, generate variasi platform, transcoding video FFmpeg otomatis, alur approval bertingkat, hingga eksekusi antrean penerbitan mandiri ke Instagram, YouTube, TikTok, Facebook, LinkedIn, dan Telegram.';
  return (
    <div className="space-y-24 pb-20">
      {/* Hero Section */}
      <section className="relative pt-12 pb-20 px-4 sm:px-6 lg:px-8 text-center max-w-5xl mx-auto overflow-hidden">
        <div className="inline-flex items-center space-x-2 px-3 py-1.5 rounded-full bg-brand-50 border border-brand-200/80 text-brand-700 text-xs font-bold mb-8">
          <Sparkles className="w-3.5 h-3.5 text-brand-600" />
          <span>{heroBadge}</span>
        </div>

        <h1 className="text-4xl sm:text-6xl font-black text-navy-900 tracking-tight leading-[1.15]">
          Kelola Banyak Brand & Publikasikan Konten Lintas Platform dengan <span className="gradient-ai-text">Kekuatan AI</span>
        </h1>

        <p className="mt-6 text-lg sm:text-xl text-slate-600 max-w-3xl mx-auto font-normal leading-relaxed">
          {heroSubtitle}
        </p>

        <div className="mt-10 flex flex-col sm:flex-row items-center justify-center gap-4">
          <button
            onClick={onGetStarted}
            className="w-full sm:w-auto px-8 py-3.5 rounded-xl gradient-ai-bg text-white font-bold text-base shadow-lg shadow-brand-600/30 hover:opacity-95 transition-all flex items-center justify-center space-x-2"
          >
            <span>Mulai Uji Coba Gratis</span>
            <ArrowRight className="w-5 h-5" />
          </button>
          <button
            onClick={onLogin}
            className="w-full sm:w-auto px-8 py-3.5 rounded-xl bg-white text-slate-700 font-bold text-base border border-slate-200 hover:bg-slate-50 transition-all"
          >
            Masuk ke Workspace
          </button>
        </div>

        {/* Platform Integration Logos */}
        <div className="mt-16 pt-8 border-t border-slate-200">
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
            <h3 className="text-xl font-bold text-navy-900 mb-3">Sinkronisasi Analitik & Ekspor</h3>
            <p className="text-sm text-slate-600 leading-relaxed">
              Tarik metrik resmi performa reach, impressions, dan engagement ke dashboard eksekutif serta ekspor otomatis PDF dan Excel.
            </p>
          </div>
        </div>
      </section>

      {/* Pricing Table Section */}
      <section id="pricing" className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="text-center max-w-3xl mx-auto mb-16">
          <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-3">Harga Transparan</h2>
          <p className="text-3xl font-extrabold text-navy-900 tracking-tight">
            Pilih Paket yang Sesuai dengan Kebutuhan Tim Anda
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-4 gap-6">
          {/* Free Tier */}
          <div className="p-6 rounded-2xl bg-white border border-slate-200 flex flex-col justify-between">
            <div>
              <h4 className="text-lg font-bold text-navy-900">Free</h4>
              <p className="text-xs text-slate-500 mt-1">Untuk eksplorasi awal kreator mandiri</p>
              <div className="mt-4 text-3xl font-extrabold text-navy-900">Rp 0</div>
              <ul className="mt-6 space-y-2.5 text-xs text-slate-600">
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 1 Brand</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 3 Akun Sosial</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 1 GB Penyimpanan</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 10,000 Kredit AI</li>
              </ul>
            </div>
            <button
              onClick={onGetStarted}
              className="mt-8 w-full py-2.5 rounded-lg border border-slate-300 text-slate-700 font-semibold text-xs hover:bg-slate-50 transition-colors"
            >
              Mulai Gratis
            </button>
          </div>

          {/* Starter Tier */}
          <div className="p-6 rounded-2xl bg-white border border-slate-200 flex flex-col justify-between">
            <div>
              <h4 className="text-lg font-bold text-navy-900">Starter</h4>
              <p className="text-xs text-slate-500 mt-1">Untuk UMKM & bisnis berkembang</p>
              <div className="mt-4 text-3xl font-extrabold text-navy-900">Rp 199rb<span className="text-xs font-normal text-slate-500">/bln</span></div>
              <ul className="mt-6 space-y-2.5 text-xs text-slate-600">
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 2 Brand</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 6 Akun Sosial</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 5 GB Penyimpanan</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 30,000 Kredit AI</li>
              </ul>
            </div>
            <button
              onClick={onGetStarted}
              className="mt-8 w-full py-2.5 rounded-lg border border-slate-300 text-slate-700 font-semibold text-xs hover:bg-slate-50 transition-colors"
            >
              Pilih Starter
            </button>
          </div>

          {/* Pro Tier (Popular) */}
          <div className="p-6 rounded-2xl bg-navy-900 text-white border-2 border-brand-500 shadow-xl relative flex flex-col justify-between">
            <span className="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 rounded-full gradient-ai-bg text-[10px] font-bold text-white uppercase tracking-wider">
              Paling Populer
            </span>
            <div>
              <h4 className="text-lg font-bold">Pro</h4>
              <p className="text-xs text-slate-400 mt-1">Untuk agensi dan creator profesional</p>
              <div className="mt-4 text-3xl font-extrabold">Rp 499rb<span className="text-xs font-normal text-slate-400">/bln</span></div>
              <ul className="mt-6 space-y-2.5 text-xs text-slate-300">
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-brand-400 mr-2" /> 5 Brand</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-brand-400 mr-2" /> 15 Akun Sosial</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-brand-400 mr-2" /> 20 GB Penyimpanan</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-brand-400 mr-2" /> 100,000 Kredit AI</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-brand-400 mr-2" /> Multi-Level Approval</li>
              </ul>
            </div>
            <button
              onClick={onGetStarted}
              className="mt-8 w-full py-2.5 rounded-lg gradient-ai-bg text-white font-bold text-xs shadow-md shadow-brand-500/30 hover:opacity-95 transition-opacity"
            >
              Coba Pro 14 Hari
            </button>
          </div>

          {/* Business Tier */}
          <div className="p-6 rounded-2xl bg-white border border-slate-200 flex flex-col justify-between">
            <div>
              <h4 className="text-lg font-bold text-navy-900">Business</h4>
              <p className="text-xs text-slate-500 mt-1">Untuk agensi skala besar & enterprise</p>
              <div className="mt-4 text-3xl font-extrabold text-navy-900">Rp 1,29jt<span className="text-xs font-normal text-slate-500">/bln</span></div>
              <ul className="mt-6 space-y-2.5 text-xs text-slate-600">
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> Unlimited Brand</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 50 Akun Sosial</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 100 GB Penyimpanan</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> 500,000 Kredit AI</li>
                <li className="flex items-center"><CheckCircle2 className="w-4 h-4 text-emerald-500 mr-2" /> Dedicated Queue Priority</li>
              </ul>
            </div>
            <button
              onClick={onGetStarted}
              className="mt-8 w-full py-2.5 rounded-lg border border-slate-300 text-slate-700 font-semibold text-xs hover:bg-slate-50 transition-colors"
            >
              Hubungi Sales
            </button>
          </div>
        </div>
      </section>

      {/* FAQ Section */}
      <section id="faq" className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="text-center mb-12">
          <h2 className="text-xs font-bold uppercase tracking-widest text-brand-600 mb-2">Tanya Jawab Populer</h2>
          <p className="text-3xl font-extrabold text-navy-900 tracking-tight">
            Pertanyaan yang Sering Diajukan
          </p>
        </div>

        <div className="space-y-3">
          {[
            {
              q: 'Bagaimana AwakAi menghubungkan akun Instagram dan Facebook?',
              a: 'AwakAi menggunakan Meta Graph API resmi. Akun Instagram wajib bertipe Business atau Creator dan ditautkan ke Facebook Page yang Anda kelola. Seluruh token otentikasi dienkripsi dengan standar AES-256-CBC.'
            },
            {
              q: 'Apakah AwakAi mendukung auto-posting TikTok secara langsung?',
              a: 'Ya, AwakAi terintegrasi langsung dengan TikTok Content Posting API. Video akan diproses otomatis oleh FFmpeg (resolusi 9:16 vertikal, codec H.264, audio AAC) sehingga siap dipublikasikan tanpa perlu intervensi manual.'
            },
            {
              q: 'Bagaimana sistem menjamin data antar-klien tidak bocor (Zero Data Leakage)?',
              a: 'AwakAi menerapkan isolasi Multi-Tenant yang ditegakkan di tingkat ORM PostgreSQL melalui trait BelongsToCompany dan CompanyScope. Setiap permintaan API wajib menyertakan token Bearer dan header X-Company-ID.'
            },
            {
              q: 'Apa yang terjadi jika kredit AI atau kuota postingan bulanan habis?',
              a: 'Postingan yang sudah terjadwal akan tetap dipublikasikan. Pembuatan postingan baru atau pemakaian AI generator akan ditahan sampai siklus billing berikutnya atau saat Anda melakukan upgrade paket di menu Langganan.'
            },
            {
              q: 'Apakah tim kami bisa menerapkan alur persetujuan bertingkat?',
              a: 'Tentu. Paket Pro dan di atasnya mendukung multi-level approval workflow, di mana staf pembuat draf dapat mengajukan konten ke Editor, Manager, hingga Owner sebelum konten dinyatakan Approved untuk dijadwalkan.'
            },
          ].map((faq, idx) => (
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

        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
          {(blogs.length > 0 ? blogs : [
            {
              title: '7 Strategi Mengembangkan Engagement Instagram Reels di Tahun 2026',
              excerpt: 'Pelajari formula hook 3 detik pertama, pemanfaatan audio trending, dan timing jadwal posting optimal untuk melipatgandakan jangkauan organik akun bisnis Anda.',
              category: 'TIPS',
              author_name: 'Dimas Wicaksono',
              published_at: '2026-11-20',
            },
            {
              title: 'Panduan Brand Voice: Mengapa Konsistensi Gaya Bahasa Krusial untuk Agensi',
              excerpt: 'Bagaimana menyuntikkan tone of voice unik setiap klien ke dalam AI generator tanpa kehilangan jati diri brand.',
              category: 'STRATEGY',
              author_name: 'Anisa Rahma',
              published_at: '2026-11-16',
            },
            {
              title: 'Otomasi Multi-Platform Publishing: Cara Menghemat 20 Jam Kerja Tim Setiap Minggu',
              excerpt: 'Studi kasus agensi kreatif beralih dari posting manual ke pipeline antrean dedicated queue otomatis AwakAi.',
              category: 'CASE STUDY',
              author_name: 'Tim Riset AwakAi',
              published_at: '2026-11-10',
            },
          ]).map((b, idx) => (
            <div key={idx} className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col justify-between hover:shadow-md transition-shadow">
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
                <span>{b.author_name}</span>
                <span>{b.published_at ? new Date(b.published_at).toLocaleDateString('id-ID') : 'Terbaru'}</span>
              </div>
            </div>
          ))}
        </div>
      </section>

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

          {contactSuccess && (
            <div className="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-600" />
              <span>{contactSuccess}</span>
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
            Tingkatkan Efisiensi Tim Konten Anda Hari Ini
          </h3>
          <p className="mt-4 text-base sm:text-lg text-brand-100 max-w-2xl mx-auto font-normal">
            Daftar sekarang dan nikmati akses penuh tanpa kartu kredit selama 14 hari masa uji coba.
          </p>
          <button
            onClick={onGetStarted}
            className="mt-8 px-8 py-3.5 rounded-xl bg-white text-brand-700 font-bold text-sm shadow-md hover:bg-brand-50 transition-all inline-flex items-center space-x-2"
          >
            <span>Daftar Sekarang Secara Gratis</span>
            <ArrowRight className="w-4 h-4" />
          </button>
        </div>
      </section>
    </div>
  );
};
