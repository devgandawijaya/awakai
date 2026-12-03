import React, { useState, useEffect } from 'react';
import {
  Calendar as CalendarIcon,
  ChevronLeft,
  ChevronRight,
} from 'lucide-react';
import api from '../../services/api';
import { notify } from '../../components/ui';

export const CalendarView: React.FC = () => {
  const [currentDate, setCurrentDate] = useState(new Date());
  const [events, setEvents] = useState<any[]>([]);
  const [brands, setBrands] = useState<any[]>([]);
  const [selectedBrand, setSelectedBrand] = useState<string>('');
  const [selectedEvent, setSelectedEvent] = useState<any | null>(null);
  const [newDate, setNewDate] = useState('');
  const [isRescheduling, setIsRescheduling] = useState(false);

  const year = currentDate.getFullYear();
  const month = currentDate.getMonth();

  const fetchCalendarEvents = async () => {
    const start = new Date(year, month, 1).toISOString();
    const end = new Date(year, month + 1, 0, 23, 59, 59).toISOString();

    try {
      const params: any = { start_date: start, end_date: end };
      if (selectedBrand) params.brand_id = selectedBrand;

      const res = await api.get('/calendar/events', { params });
      if (res.data.success) {
        setEvents(res.data.data);
      }
    } catch (err) {
      console.error('Gagal mengambil event kalender:', err);
    }
  };

  useEffect(() => {
    api.get('/brands').then((res) => {
      if (res.data.success) setBrands(res.data.data);
    });
  }, []);

  useEffect(() => {
    fetchCalendarEvents();
  }, [currentDate, selectedBrand]);

  const handlePrevMonth = () => {
    setCurrentDate(new Date(year, month - 1, 1));
  };

  const handleNextMonth = () => {
    setCurrentDate(new Date(year, month + 1, 1));
  };

  const toLocalDateTimeInput = (isoString: string) => {
    const d = new Date(isoString);
    if (Number.isNaN(d.getTime())) return isoString.substring(0, 16);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
  };

  const handleReschedule = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedEvent || !newDate) return;

    setIsRescheduling(true);
    try {
      const isoUtc = new Date(newDate).toISOString();
      const res = await api.patch(`/calendar/posts/${selectedEvent.id}/reschedule`, {
        new_scheduled_at: isoUtc,
      });

      if (res.data.success) {
        notify.success('Jadwal postingan berhasil diperbarui.');
        setSelectedEvent(null);
        fetchCalendarEvents();
      }
    } catch (err: any) {
      notify.error(err.response?.data?.message || 'Gagal mengubah jadwal postingan.');
    } finally {
      setIsRescheduling(false);
    }
  };

  // Helper for generating calendar grid cells
  const firstDayIndex = new Date(year, month, 1).getDay(); // 0 is Sunday
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const daysArray = Array.from({ length: daysInMonth }, (_, i) => i + 1);

  const monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
  ];

  return (
    <div className="space-y-6">
      {/* Calendar Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div className="flex items-center space-x-4">
          <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
            <CalendarIcon className="w-5 h-5" />
          </div>
          <div>
            <h2 className="text-xl font-black text-navy-900 tracking-tight">
              {monthNames[month]} {year}
            </h2>
            <span className="text-xs text-slate-500 font-medium">
              Jadwal Publikasi Multi-Brand & Multi-Platform
            </span>
          </div>
        </div>

        <div className="flex items-center space-x-3 w-full sm:w-auto">
          <select
            value={selectedBrand}
            onChange={(e) => setSelectedBrand(e.target.value)}
            className="px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-500"
          >
            <option value="">Semua Brand</option>
            {brands.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
              </option>
            ))}
          </select>

          <div className="flex items-center space-x-1 border border-slate-200 rounded-xl p-1 bg-white">
            <button
              onClick={handlePrevMonth}
              className="p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 transition-colors"
            >
              <ChevronLeft className="w-4 h-4" />
            </button>
            <button
              onClick={() => setCurrentDate(new Date())}
              className="px-2.5 py-1 text-xs font-bold text-brand-600 hover:bg-brand-50 rounded-lg transition-colors"
            >
              Hari Ini
            </button>
            <button
              onClick={handleNextMonth}
              className="p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 transition-colors"
            >
              <ChevronRight className="w-4 h-4" />
            </button>
          </div>
        </div>
      </div>

      {/* Calendar Grid Table */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        {/* Days Header */}
        <div className="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center py-2.5 text-xs font-extrabold text-slate-500 uppercase tracking-wider">
          <div>Minggu</div>
          <div>Senin</div>
          <div>Selasa</div>
          <div>Rabu</div>
          <div>Kamis</div>
          <div>Jumat</div>
          <div>Sabtu</div>
        </div>

        {/* Days Grid */}
        <div className="grid grid-cols-7 auto-rows-fr divide-x divide-y divide-slate-100 min-h-[600px]">
          {/* Empty cells before month start */}
          {Array.from({ length: firstDayIndex }).map((_, i) => (
            <div key={`empty-${i}`} className="bg-slate-50/50 p-2 min-h-[100px]" />
          ))}

          {/* Month Day Cells */}
          {daysArray.map((day) => {
            const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            const dayEvents = events.filter((e) => {
              const d = new Date(e.scheduled_at);
              const localStr = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
              return localStr === dateStr;
            });

            const isToday =
              new Date().toDateString() === new Date(year, month, day).toDateString();

            return (
              <div
                key={day}
                className={`p-2 min-h-[110px] flex flex-col justify-between transition-colors hover:bg-slate-50/80 ${
                  isToday ? 'bg-brand-50/40' : ''
                }`}
              >
                <div className="flex items-center justify-between mb-1.5">
                  <span
                    className={`text-xs font-bold w-6 h-6 rounded-full flex items-center justify-center ${
                      isToday ? 'bg-brand-600 text-white shadow-sm' : 'text-slate-700'
                    }`}
                  >
                    {day}
                  </span>
                  {dayEvents.length > 0 && (
                    <span className="text-[10px] font-bold text-brand-600 bg-brand-50 px-1.5 py-0.5 rounded-full">
                      {dayEvents.length} pos
                    </span>
                  )}
                </div>

                {/* Event Badges List */}
                <div className="space-y-1.5 overflow-y-auto max-h-24 flex-1">
                  {dayEvents.map((ev) => (
                    <div
                      key={ev.id}
                      onClick={() => {
                        setSelectedEvent(ev);
                        setNewDate(toLocalDateTimeInput(ev.scheduled_at));
                      }}
                      className="p-1.5 rounded-lg bg-white border border-slate-200/80 hover:border-brand-400 shadow-xs cursor-pointer text-[10px] transition-all hover:scale-[1.02]"
                    >
                      <div className="flex items-center justify-between font-bold text-navy-900 truncate">
                        <span className="truncate">{ev.title}</span>
                      </div>
                      <div className="flex items-center justify-between mt-1 text-[9px] text-slate-500">
                        <span className="font-semibold text-brand-600 truncate">{ev.brand?.name}</span>
                        <span className="capitalize px-1 rounded bg-slate-100">{ev.status}</span>
                      </div>
                      {Array.isArray(ev.platforms) && ev.platforms.length > 0 && (
                        <div className="flex flex-wrap gap-1 mt-1">
                          {ev.platforms.map((p: any, idx: number) => (
                            <span key={idx} className="text-[8px] font-bold uppercase px-1 py-0.2 rounded bg-slate-100 text-slate-600">
                              {p.code || p.name}
                            </span>
                          ))}
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Reschedule Modal */}
      {selectedEvent && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
            <h3 className="text-base font-bold text-navy-900 mb-1">
              Atur Ulang Jadwal Publikasi (Reschedule)
            </h3>
            <p className="text-xs text-slate-500 mb-4">
              Ubah waktu tayang untuk kampanye: <span className="font-bold text-slate-700">{selectedEvent.title}</span>
            </p>

            <form onSubmit={handleReschedule} className="space-y-4">
              <div>
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                  Waktu Tayang Baru
                </label>
                <input
                  type="datetime-local"
                  required
                  value={newDate}
                  onChange={(e) => setNewDate(e.target.value)}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-brand-500 font-mono"
                />
              </div>

              <div className="pt-3 flex items-center justify-between gap-2 border-t border-slate-100">
                <a
                  href={`/dashboard?tab=composer&post_id=${selectedEvent.id}`}
                  className="px-3 py-2 rounded-xl text-xs font-bold text-brand-600 bg-brand-50 hover:bg-brand-100 transition-colors"
                >
                  Edit di Composer
                </a>
                <div className="flex items-center space-x-2">
                  <button
                    type="button"
                    onClick={() => setSelectedEvent(null)}
                    className="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={isRescheduling}
                    className="px-5 py-2 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md hover:opacity-95 disabled:opacity-50"
                  >
                    {isRescheduling ? 'Menyimpan...' : 'Perbarui Jadwal'}
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
