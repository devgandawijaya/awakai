import React, { useEffect, useState } from 'react';
import {
  Compass,
  Sparkles,
  CalendarPlus,
  Target,
  TrendingUp,
  Search,
  AlertCircle,
  CheckCircle2,
} from 'lucide-react';
import api from '../../services/api';
import { Button, Badge, Modal, EmptyState, notify } from '../../components/ui';

interface StrategyItem {
  id: string;
  planned_date: string;
  platform_code: string;
  content_format: string;
  topic: string;
  keywords: string[];
  brief: string | null;
  status: string;
  content_post_id: string | null;
}

interface ContentStrategy {
  id: string;
  title: string;
  period_type: 'weekly' | 'monthly';
  period_start: string;
  period_end: string;
  goals: string[];
  topic_recommendations: Array<{ topic: string; rationale: string; basis?: string }>;
  keyword_recommendations: string[];
  content_gaps: Array<{ gap: string; opportunity: string }>;
  performance_evaluation: { summary?: string; assumptions?: string[] };
  ai_recommendations: string[];
  items: StrategyItem[];
  brand?: { id: string; name: string } | null;
}

export const ContentStrategyView: React.FC = () => {
  const [strategies, setStrategies] = useState<ContentStrategy[]>([]);
  const [brands, setBrands] = useState<Array<{ id: string; name: string }>>([]);
  const [agents, setAgents] = useState<Array<{ id: string; name: string }>>([]);
  const [loading, setLoading] = useState(true);
  const [modalOpen, setModalOpen] = useState(false);

  // Generator form
  const [brandId, setBrandId] = useState('');
  const [agentId, setAgentId] = useState('');
  const [periodType, setPeriodType] = useState<'weekly' | 'monthly'>('weekly');
  const [goals, setGoals] = useState('Meningkatkan engagement audiens, Meningkatkan konversi leads');
  const [trendUrls, setTrendUrls] = useState('');
  const [competitorUrls, setCompetitorUrls] = useState('');
  const [generating, setGenerating] = useState(false);

  const loadAll = async () => {
    setLoading(true);
    try {
      const [stratRes, brRes, agRes] = await Promise.all([
        api.get('/strategy'),
        api.get('/brands'),
        api.get('/ai/agents'),
      ]);
      if (stratRes.data.success) setStrategies(stratRes.data.data || []);
      if (brRes.data.success) {
        setBrands(brRes.data.data || []);
        if (!brandId && brRes.data.data?.[0]?.id) setBrandId(brRes.data.data[0].id);
      }
      if (agRes.data.success) setAgents(agRes.data.data || []);
    } catch {
      notify.error('Gagal memuat rencana strategi konten AI.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadAll();
  }, []);

  const handleGenerate = async (e: React.FormEvent) => {
    e.preventDefault();
    setGenerating(true);
    try {
      await api.post('/strategy/generate', {
        brand_id: brandId || null,
        ai_agent_id: agentId || null,
        period_type: periodType,
        goals: goals.split(',').map((g) => g.trim()).filter(Boolean),
        trend_urls: trendUrls.split('\n').map((u) => u.trim()).filter(Boolean),
        competitor_urls: competitorUrls.split('\n').map((u) => u.trim()).filter(Boolean),
      });
      notify.success('Rencana strategi konten AI berhasil dibuat.');
      setModalOpen(false);
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal menyusun strategi konten.');
    } finally {
      setGenerating(false);
    }
  };

  const handlePromoteItem = async (itemId: string) => {
    try {
      await api.post(`/strategy/items/${itemId}/promote`);
      notify.success('Rencana konten berhasil dibuat menjadi Draft di Content Composer.');
      await loadAll();
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal mengonversi item menjadi draft.');
    }
  };

  return (
    <div className="space-y-6">
      <div className="bg-white border border-slate-200 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-2xl font-extrabold text-slate-900">AI Content Strategy & Planner</h1>
            <Badge tone="green">Data-Grounded</Badge>
          </div>
          <p className="text-sm text-slate-500 mt-1">
            Perencanaan mingguan & bulanan berbasis metrik aktual Anda, analisis content gap, riset sumber publik terizin, dan konversi langsung ke kalender konten.
          </p>
        </div>
        <Button onClick={() => setModalOpen(true)} icon={<Sparkles className="w-4 h-4" />}>
          Buat Strategi AI
        </Button>
      </div>

      {loading ? (
        <div className="bg-white border border-slate-200 rounded-2xl p-10 text-center text-sm text-slate-500">Memuat strategi konten...</div>
      ) : strategies.length === 0 ? (
        <EmptyState
          icon={<Compass className="w-6 h-6" />}
          title="Belum Ada Rencana Strategi Konten"
          description="Biarkan AI menganalisis performa aktual brand Anda dan menyusun kalender topik, kata kunci, serta rekomendasi optimasi mingguan atau bulanan."
          action={<Button onClick={() => setModalOpen(true)} icon={<Sparkles className="w-4 h-4" />}>Generate Strategi Pertama</Button>}
        />
      ) : (
        <div className="space-y-6">
          {strategies.map((strat) => (
            <div key={strat.id} className="bg-white border border-slate-200 rounded-2xl p-6 space-y-5 shadow-sm">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-4">
                <div>
                  <div className="flex items-center gap-2">
                    <h2 className="text-lg font-extrabold text-slate-900">{strat.title}</h2>
                    <Badge tone="green">{strat.period_type === 'monthly' ? 'Bulanan' : 'Mingguan'}</Badge>
                  </div>
                  <p className="text-xs text-slate-500 mt-0.5">
                    {strat.brand?.name || 'Semua Brand'} • Periode {strat.period_start} s/d {strat.period_end}
                  </p>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-2">
                  <div className="flex items-center gap-1.5 text-xs font-bold text-slate-800">
                    <Target className="w-4 h-4 text-brand-600" /> Rekomendasi Topik & Basis
                  </div>
                  <ul className="space-y-1.5 text-xs text-slate-600">
                    {(strat.topic_recommendations || []).map((t, i) => (
                      <li key={i} className="border-b border-slate-200/70 pb-1 last:border-none">
                        <span className="font-semibold text-slate-900">{t.topic}</span>
                        <span className="ml-1.5 text-[10px] px-1.5 py-0.5 rounded bg-brand-50 text-brand-700">{t.basis || 'estimate'}</span>
                        <p className="text-[11px] text-slate-500">{t.rationale}</p>
                      </li>
                    ))}
                  </ul>
                </div>

                <div className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-2">
                  <div className="flex items-center gap-1.5 text-xs font-bold text-slate-800">
                    <Search className="w-4 h-4 text-brand-600" /> Content Gaps & Peluang
                  </div>
                  <ul className="space-y-1.5 text-xs text-slate-600">
                    {(strat.content_gaps || []).map((g, i) => (
                      <li key={i}>
                        <strong className="text-slate-900">{g.gap}:</strong> {g.opportunity}
                      </li>
                    ))}
                  </ul>
                  {strat.keyword_recommendations?.length > 0 && (
                    <div className="flex flex-wrap gap-1 pt-2">
                      {strat.keyword_recommendations.map((kw, i) => (
                        <span key={i} className="text-[11px] bg-white border border-slate-200 px-2 py-0.5 rounded-md text-brand-700 font-semibold">{kw}</span>
                      ))}
                    </div>
                  )}
                </div>

                <div className="bg-brand-50/70 border border-brand-200 rounded-xl p-4 space-y-2">
                  <div className="flex items-center gap-1.5 text-xs font-bold text-brand-900">
                    <TrendingUp className="w-4 h-4 text-brand-700" /> Evaluasi & Asumsi
                  </div>
                  <p className="text-xs text-brand-950">{strat.performance_evaluation?.summary}</p>
                  {strat.performance_evaluation?.assumptions?.length ? (
                    <div className="text-[11px] text-brand-800 flex items-start gap-1">
                      <AlertCircle className="w-3.5 h-3.5 shrink-0 mt-0.5" />
                      <span>Asumsi: {strat.performance_evaluation.assumptions.join('; ')}</span>
                    </div>
                  ) : null}
                  {strat.ai_recommendations?.length > 0 && (
                    <ul className="list-disc pl-4 text-xs text-brand-900 space-y-1">
                      {strat.ai_recommendations.map((rec, i) => <li key={i}>{rec}</li>)}
                    </ul>
                  )}
                </div>
              </div>

              {/* Planned Items Table */}
              <div>
                <h3 className="text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Rencana Jadwal Konten ({strat.items?.length || 0} Item)</h3>
                <div className="border border-slate-200 rounded-xl overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead className="bg-slate-50 border-b border-slate-200 text-slate-600">
                      <tr>
                        <th className="px-3 py-2.5">Tanggal</th>
                        <th className="px-3 py-2.5">Platform & Format</th>
                        <th className="px-3 py-2.5">Topik & Brief</th>
                        <th className="px-3 py-2.5 text-right">Aksi</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {(strat.items || []).map((item) => (
                        <tr key={item.id} className="hover:bg-slate-50">
                          <td className="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap">{item.planned_date}</td>
                          <td className="px-3 py-2.5 whitespace-nowrap">
                            <Badge tone="neutral">{item.platform_code} • {item.content_format}</Badge>
                          </td>
                          <td className="px-3 py-2.5">
                            <div className="font-bold text-slate-900">{item.topic}</div>
                            {item.brief && <p className="text-[11px] text-slate-500">{item.brief}</p>}
                          </td>
                          <td className="px-3 py-2.5 text-right whitespace-nowrap">
                            {item.status === 'drafted' ? (
                              <span className="inline-flex items-center gap-1 text-brand-700 font-bold">
                                <CheckCircle2 className="w-3.5 h-3.5" /> Draft Dibuat
                              </span>
                            ) : (
                              <Button size="sm" variant="secondary" onClick={() => handlePromoteItem(item.id)} icon={<CalendarPlus className="w-3.5 h-3.5" />}>
                                Jadikan Draft
                              </Button>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title="Generate Rencana Strategi Konten AI" maxWidthClass="max-w-xl">
        <form onSubmit={handleGenerate} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Brand</label>
              <select value={brandId} onChange={(e) => setBrandId(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua Brand</option>
                {brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </select>
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">AI Agent</label>
              <select value={agentId} onChange={(e) => setAgentId(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="">Default Strategist</option>
                {agents.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
              </select>
            </div>
            <div>
              <label className="block text-xs font-bold text-slate-700 mb-1">Periode</label>
              <select value={periodType} onChange={(e) => setPeriodType(e.target.value as any)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                <option value="weekly">Mingguan (7 Hari)</option>
                <option value="monthly">Bulanan (30 Hari)</option>
              </select>
            </div>
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Tujuan Bisnis / Pemasaran (pisahkan dengan koma)</label>
            <input type="text" required value={goals} onChange={(e) => setGoals(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Referensi URL Tren Publik (Opsional, 1 per baris)</label>
            <textarea rows={2} value={trendUrls} onChange={(e) => setTrendUrls(e.target.value)} placeholder="https://example.com/industry-trends" className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" />
          </div>
          <div>
            <label className="block text-xs font-bold text-slate-700 mb-1">Referensi URL Publik Kompetitor (Opsional, 1 per baris)</label>
            <textarea rows={2} value={competitorUrls} onChange={(e) => setCompetitorUrls(e.target.value)} placeholder="https://competitor.com/blog" className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" />
          </div>
          <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <Button variant="outline" onClick={() => setModalOpen(false)}>Batal</Button>
            <Button type="submit" loading={generating} icon={<Sparkles className="w-4 h-4" />}>Susun Strategi</Button>
          </div>
        </form>
      </Modal>
    </div>
  );
};
