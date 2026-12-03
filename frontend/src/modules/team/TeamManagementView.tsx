import React, { useState, useEffect } from 'react';
import {
  Users,
  UserPlus,
  Shield,
  Crown,
  Trash2,
  Edit2,
  CheckCircle2,
  AlertCircle,
  Loader2,
  X,
  Mail,
  UserCheck
} from 'lucide-react';
import api from '../../services/api';
import { ConfirmDialog, notify } from '../../components/ui';
import { TeamMember, RoleItem } from '../../types';
import { useAuthStore } from '../../stores/authStore';
import { useWorkspaceStore } from '../../stores/workspaceStore';

export const TeamManagementView: React.FC = () => {
  const { user } = useAuthStore();
  const { activeCompany, setActiveCompany, quota, setQuota } = useWorkspaceStore();

  const [members, setMembers] = useState<TeamMember[]>([]);
  const [roles, setRoles] = useState<RoleItem[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [actionLoading, setActionLoading] = useState<boolean>(false);
  const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);
  const [modalError, setModalError] = useState<string | null>(null);

  const perms = activeCompany?.permissions;
  const canInvite = Boolean(user?.is_super_admin || perms?.includes('*') || perms?.includes('team.invite'));
  const canUpdateRole = Boolean(user?.is_super_admin || perms?.includes('*') || perms?.includes('team.update_role'));
  const canRemoveMember = Boolean(user?.is_super_admin || perms?.includes('*') || perms?.includes('team.remove_member'));

  // Invite Modal State
  const [isInviteModalOpen, setIsInviteModalOpen] = useState<boolean>(false);
  const [inviteEmail, setInviteEmail] = useState<string>('');
  const [inviteName, setInviteName] = useState<string>('');
  const [inviteRole, setInviteRole] = useState<string>('content_creator');

  // Edit Role Modal State
  const [editingMember, setEditingMember] = useState<TeamMember | null>(null);
  const [selectedRole, setSelectedRole] = useState<string>('');

  const fetchTeamData = async () => {
    setLoading(true);
    try {
      const [membersRes, rolesRes, profileRes] = await Promise.all([
        api.get('/team/members'),
        api.get('/team/roles'),
        api.get('/company/profile').catch(() => null),
      ]);

      if (membersRes.data.success) {
        setMembers(membersRes.data.data);
      }
      if (rolesRes.data.success) {
        setRoles(rolesRes.data.data);
      }
      if (profileRes?.data?.success && profileRes.data.data.quotas) {
        setQuota(profileRes.data.data.quotas);
      }
    } catch (err: any) {
      console.error('Gagal mengambil data tim:', err);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchTeamData();
  }, [activeCompany?.id]);

  const handleInviteSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setActionLoading(true);
    setFeedback(null);
    setModalError(null);

    try {
      const res = await api.post('/team/members/invite', {
        email: inviteEmail,
        name: inviteName,
        role: inviteRole,
      });

      if (res.data.success) {
        setFeedback({
          type: 'success',
          message: `Undangan berhasil dikirim ke ${inviteEmail}!`,
        });
        setIsInviteModalOpen(false);
        setInviteEmail('');
        setInviteName('');
        setInviteRole(roles[0]?.name || 'content_creator');
        fetchTeamData();
      }
    } catch (err: any) {
      const msg = err.response?.data?.message || 'Gagal mengundang anggota tim.';
      setModalError(msg);
      setFeedback({ type: 'error', message: msg });
    } finally {
      setActionLoading(false);
    }
  };

  const handleUpdateRole = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingMember) return;

    setActionLoading(true);
    setFeedback(null);
    setModalError(null);

    try {
      const res = await api.put(`/team/members/${editingMember.id}/role`, {
        role: selectedRole,
      });

      if (res.data.success) {
        const roleLabel = roles.find((r) => r.name === selectedRole)?.display_name || selectedRole;
        setFeedback({
          type: 'success',
          message: `Peran ${editingMember.name} berhasil diperbarui menjadi ${roleLabel}!`,
        });
        if (editingMember.id === user?.id && activeCompany) {
          const sw = await api.post('/auth/switch-workspace', { company_id: activeCompany.id }).catch(() => null);
          if (sw?.data?.success && sw.data.data?.active_company) {
            setActiveCompany(sw.data.data.active_company);
          }
        }
        setEditingMember(null);
        fetchTeamData();
      }
    } catch (err: any) {
      const msg = err.response?.data?.message || 'Gagal memperbarui peran anggota.';
      setModalError(msg);
      setFeedback({ type: 'error', message: msg });
    } finally {
      setActionLoading(false);
    }
  };

  const [confirmRemoveMember, setConfirmRemoveMember] = useState<TeamMember | null>(null);

  const handleRemoveMember = (member: TeamMember) => {
    if (member.id === user?.id) {
      notify.warning('Anda tidak dapat menghapus akun Anda sendiri.');
      return;
    }
    if (member.is_owner) {
      notify.warning('Company Owner tidak dapat dihapus dari workspace.');
      return;
    }
    setConfirmRemoveMember(member);
  };

  const executeRemoveMember = async (member: TeamMember) => {
    setConfirmRemoveMember(null);
    setActionLoading(true);
    setFeedback(null);

    try {
      const res = await api.delete(`/team/members/${member.id}`);
      if (res.data.success) {
        setFeedback({
          type: 'success',
          message: `${member.name} telah dikeluarkan dari workspace.`,
        });
        fetchTeamData();
      }
    } catch (err: any) {
      const msg = err.response?.data?.message || 'Gagal mengeluarkan anggota tim.';
      setFeedback({ type: 'error', message: msg });
    } finally {
      setActionLoading(false);
    }
  };

  const getRoleBadge = (roleName: string, roleDisplay: string) => {
    switch (roleName) {
      case 'company_owner':
        return (
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200">
            <Crown className="w-3 h-3 text-emerald-600" />
            <span>{roleDisplay}</span>
          </span>
        );
      case 'company_admin':
        return (
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-blue-100 text-blue-700 border border-blue-200">
            <Shield className="w-3 h-3 text-blue-600" />
            <span>{roleDisplay}</span>
          </span>
        );
      case 'manager':
        return (
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200">
            <UserCheck className="w-3 h-3 text-emerald-600" />
            <span>{roleDisplay}</span>
          </span>
        );
      case 'content_creator':
        return (
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-cyan-100 text-cyan-700 border border-cyan-200">
            <span>{roleDisplay}</span>
          </span>
        );
      case 'publisher':
        return (
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-teal-100 text-teal-700 border border-teal-200">
            <span>{roleDisplay}</span>
          </span>
        );
      case 'analyst':
        return (
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-pink-100 text-pink-700 border border-pink-200">
            <span>{roleDisplay}</span>
          </span>
        );
      default:
        return (
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
            <span>{roleDisplay}</span>
          </span>
        );
    }
  };

  const usedMembers = quota?.used_team_members ?? members.length;
  const maxMembers = quota?.max_team_members ?? 1;

  return (
    <div className="space-y-6">
      {/* Header Banner */}
      <div className="bg-white rounded-2xl p-6 sm:p-8 border border-slate-200 shadow-sm flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center space-x-2 text-xs font-bold text-brand-600 uppercase tracking-wider mb-2">
            <Users className="w-4 h-4" />
            <span>Workspace: {activeCompany?.name}</span>
          </div>
          <h1 className="text-2xl sm:text-3xl font-extrabold text-navy-900 tracking-tight">
            Anggota Tim & Hak Akses (RBAC)
          </h1>
          <p className="text-sm text-slate-500 mt-1">
            Kelola kolaborator, delegasikan tugas publikasi, dan atur batasan hak akses granular per peran.
          </p>
        </div>

        {canInvite && (
          <button
            onClick={() => {
              setFeedback(null);
              setModalError(null);
              setIsInviteModalOpen(true);
            }}
            className="px-5 py-2.5 rounded-xl gradient-ai-bg text-white font-bold text-xs shadow-md shadow-brand-500/20 hover:opacity-95 transition-all flex items-center space-x-2"
          >
            <UserPlus className="w-4 h-4" />
            <span>Undang Anggota Tim</span>
          </button>
        )}
      </div>

      {/* Quota Banner & Feedback Message */}
      {feedback && (
        <div className={`p-4 rounded-xl border flex items-center justify-between ${
          feedback.type === 'success'
            ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
            : 'bg-rose-50 border-rose-200 text-rose-800'
        }`}>
          <div className="flex items-center space-x-2 text-xs font-bold">
            {feedback.type === 'success' ? <CheckCircle2 className="w-4 h-4" /> : <AlertCircle className="w-4 h-4" />}
            <span>{feedback.message}</span>
          </div>
          <button onClick={() => setFeedback(null)} className="text-slate-400 hover:text-slate-600">
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* Quota & Role Summary Cards */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-5">
        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
          <div className="text-xs font-bold text-slate-500 uppercase tracking-wider">Pemakaian Kuota Tim</div>
          <div className="flex items-baseline gap-2 mt-2">
            <span className="text-3xl font-black text-navy-900">{usedMembers}</span>
            <span className="text-xs text-slate-400 font-semibold">/ {maxMembers} Anggota</span>
          </div>
          <div className="w-full bg-slate-100 rounded-full h-2 mt-3 overflow-hidden">
            <div
              className={`h-full rounded-full transition-all ${
                usedMembers >= maxMembers ? 'bg-rose-500' : 'bg-brand-600'
              }`}
              style={{ width: `${Math.min(100, (usedMembers / maxMembers) * 100)}%` }}
            />
          </div>
          <p className="text-[11px] text-slate-400 mt-2">
            Sesuai paket langganan aktif workspace Anda.
          </p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm md:col-span-2">
          <div className="text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Tingkatan Peran Built-In ({roles.length} Peran)</div>
          <div className="flex flex-wrap gap-2 text-[11px]">
            {roles.map((r) => (
              <span
                key={r.id}
                title={r.description}
                className="px-2.5 py-0.5 rounded-md bg-slate-50 text-slate-700 font-semibold border border-slate-200"
              >
                {r.display_name}
              </span>
            ))}
          </div>
          <p className="text-[11px] text-slate-400 mt-2">
            Setiap peran dilengkapi batasan hak akses granular untuk mencegah publikasi tanpa izin dan kebocoran data.
          </p>
        </div>
      </div>

      {/* Team Members List Table */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
          <h3 className="text-sm font-bold text-navy-900">Daftar Kolaborator Workspace</h3>
          <span className="text-xs text-slate-400 font-medium">{members.length} Pengguna Terdaftar</span>
        </div>

        {loading ? (
          <div className="py-16 text-center text-slate-400 text-xs flex flex-col items-center justify-center gap-2">
            <Loader2 className="w-6 h-6 animate-spin text-brand-600" />
            <span>Memuat anggota tim...</span>
          </div>
        ) : members.length === 0 ? (
          <div className="py-16 text-center text-slate-400 text-xs">
            Belum ada anggota tim selain pemilik akun.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="bg-slate-50/60 text-[11px] uppercase tracking-wider text-slate-400 font-bold border-b border-slate-100">
                  <th className="py-3.5 px-6">Anggota Tim</th>
                  <th className="py-3.5 px-6">Peran & Wewenang</th>
                  <th className="py-3.5 px-6">Status</th>
                  <th className="py-3.5 px-6">Tanggal Bergabung</th>
                  <th className="py-3.5 px-6 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-xs">
                {members.map((member) => (
                  <tr key={member.id} className="hover:bg-slate-50/50 transition-colors">
                    <td className="py-4 px-6">
                      <div className="flex items-center space-x-3">
                        <div className="w-9 h-9 rounded-full bg-brand-100 text-brand-700 font-bold flex items-center justify-center text-xs flex-shrink-0">
                          {member.avatar_url ? (
                            <img src={member.avatar_url} alt={member.name} className="w-full h-full rounded-full object-cover" />
                          ) : (
                            member.name.substring(0, 2).toUpperCase()
                          )}
                        </div>
                        <div>
                          <div className="font-bold text-navy-900 flex items-center gap-1.5">
                            <span>{member.name}</span>
                            {member.id === user?.id && (
                              <span className="px-1.5 py-0.5 rounded text-[10px] bg-slate-100 text-slate-600 font-semibold">Anda</span>
                            )}
                          </div>
                          <div className="text-[11px] text-slate-400 flex items-center gap-1">
                            <Mail className="w-3 h-3" />
                            <span>{member.email}</span>
                          </div>
                        </div>
                      </div>
                    </td>
                    <td className="py-4 px-6">
                      {getRoleBadge(member.role, member.role_display)}
                    </td>
                    <td className="py-4 px-6">
                      <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 capitalize">
                        ● {member.status}
                      </span>
                    </td>
                    <td className="py-4 px-6 text-slate-500 font-medium text-[11px]">
                      {new Date(member.joined_at).toLocaleDateString('id-ID', {
                        day: 'numeric',
                        month: 'short',
                        year: 'numeric'
                      })}
                    </td>
                    <td className="py-4 px-6 text-right">
                      <div className="flex items-center justify-end space-x-2">
                        {!member.is_owner && (
                          <>
                            {canUpdateRole && (
                              <button
                                onClick={() => {
                                  setModalError(null);
                                  setEditingMember(member);
                                  setSelectedRole(member.role);
                                }}
                                className="p-1.5 text-slate-500 hover:text-brand-600 hover:bg-slate-100 rounded-lg transition-colors"
                                title="Ubah Peran"
                              >
                                <Edit2 className="w-3.5 h-3.5" />
                              </button>
                            )}
                            {canRemoveMember && member.id !== user?.id && (
                              <button
                                onClick={() => handleRemoveMember(member)}
                                className="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors"
                                title="Keluarkan Anggota"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                              </button>
                            )}
                          </>
                        )}
                        {member.is_owner && (
                          <span className="text-[10px] font-semibold text-slate-400 italic">Pemilik Akun</span>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Invite Member Modal */}
      {isInviteModalOpen && (
        <div className="fixed inset-0 z-50 bg-navy-950/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-100 overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
              <div className="flex items-center space-x-2">
                <UserPlus className="w-5 h-5 text-brand-600" />
                <h3 className="text-sm font-bold text-navy-900">Undang Anggota Tim Baru</h3>
              </div>
              <button
                onClick={() => setIsInviteModalOpen(false)}
                className="text-slate-400 hover:text-slate-600 p-1"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleInviteSubmit} className="p-6 space-y-4">
              {modalError && (
                <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center gap-2">
                  <AlertCircle className="w-4 h-4 shrink-0" />
                  <span>{modalError}</span>
                </div>
              )}
              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Alamat Email Kolaborator <span className="text-rose-500">*</span>
                </label>
                <input
                  type="email"
                  required
                  placeholder="rekan@perusahaan.com"
                  value={inviteEmail}
                  onChange={(e) => setInviteEmail(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Nama Lengkap (Opsional)
                </label>
                <input
                  type="text"
                  placeholder="Contoh: Sarah Anindya"
                  value={inviteName}
                  onChange={(e) => setInviteName(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none"
                />
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Peran & Hak Akses <span className="text-rose-500">*</span>
                </label>
                <select
                  value={inviteRole}
                  onChange={(e) => setInviteRole(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none bg-white font-medium"
                >
                  {roles.map((r) => (
                    <option key={r.id} value={r.name}>
                      {r.display_name} — {r.description}
                    </option>
                  ))}
                </select>
              </div>

              <div className="pt-4 flex items-center justify-end space-x-2">
                <button
                  type="button"
                  onClick={() => setIsInviteModalOpen(false)}
                  className="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition-colors"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={actionLoading}
                  className="px-5 py-2.5 rounded-xl gradient-ai-bg text-white text-xs font-bold shadow-md shadow-brand-500/20 hover:opacity-95 transition-all flex items-center space-x-1.5 disabled:opacity-50"
                >
                  {actionLoading ? (
                    <>
                      <Loader2 className="w-3.5 h-3.5 animate-spin" />
                      <span>Mengirim...</span>
                    </>
                  ) : (
                    <span>Kirim Undangan</span>
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Edit Role Modal */}
      {editingMember && (
        <div className="fixed inset-0 z-50 bg-navy-950/40 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-100 overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
              <div className="flex items-center space-x-2">
                <Shield className="w-5 h-5 text-brand-600" />
                <h3 className="text-sm font-bold text-navy-900">Ubah Peran Anggota Tim</h3>
              </div>
              <button
                onClick={() => setEditingMember(null)}
                className="text-slate-400 hover:text-slate-600 p-1"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleUpdateRole} className="p-6 space-y-4">
              {modalError && (
                <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center gap-2">
                  <AlertCircle className="w-4 h-4 shrink-0" />
                  <span>{modalError}</span>
                </div>
              )}
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                <div className="font-bold text-navy-900">{editingMember.name}</div>
                <div className="text-slate-500">{editingMember.email}</div>
              </div>

              <div>
                <label className="block text-xs font-bold text-slate-700 mb-1">
                  Pilih Peran Baru
                </label>
                <select
                  value={selectedRole}
                  onChange={(e) => setSelectedRole(e.target.value)}
                  className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-brand-500 focus:outline-none bg-white font-medium"
                >
                  {roles.map((r) => (
                    <option key={r.id} value={r.name}>
                      {r.display_name} — {r.description}
                    </option>
                  ))}
                </select>
              </div>

              <div className="pt-4 flex items-center justify-end space-x-2">
                <button
                  type="button"
                  onClick={() => setEditingMember(null)}
                  className="px-4 py-2.5 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition-colors"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={actionLoading}
                  className="px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold shadow-md shadow-brand-500/20 transition-all flex items-center space-x-1.5 disabled:opacity-50"
                >
                  {actionLoading ? (
                    <>
                      <Loader2 className="w-3.5 h-3.5 animate-spin" />
                      <span>Menyimpan...</span>
                    </>
                  ) : (
                    <span>Simpan Perubahan</span>
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      <ConfirmDialog
        open={Boolean(confirmRemoveMember)}
        onClose={() => setConfirmRemoveMember(null)}
        onConfirm={() => confirmRemoveMember && executeRemoveMember(confirmRemoveMember)}
        title="Keluarkan Anggota Tim?"
        message={
          confirmRemoveMember
            ? `Yakin ingin mengeluarkan ${confirmRemoveMember.name} (${confirmRemoveMember.email}) dari workspace ini?`
            : ''
        }
        confirmLabel="Ya, Keluarkan"
        danger
      />
    </div>
  );
};
export default TeamManagementView;
