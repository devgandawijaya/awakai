<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Definisi 9 Built-in Roles
        $roles = [
            'super_admin' => [
                'display_name' => 'Super Admin',
                'description' => 'Akses penuh sistem lintas seluruh tenant perusahaan.',
                'is_system_built_in' => true,
            ],
            'company_owner' => [
                'display_name' => 'Company Owner',
                'description' => 'Pemilik perusahaan dengan kontrol penuh atas billing, tim, dan data tenant.',
                'is_system_built_in' => true,
            ],
            'company_admin' => [
                'display_name' => 'Company Admin',
                'description' => 'Administrator operasional perusahaan dan manajemen tim.',
                'is_system_built_in' => true,
            ],
            'manager' => [
                'display_name' => 'Manager',
                'description' => 'Meninjau, menyetujui, dan menjadwalkan publikasi konten.',
                'is_system_built_in' => true,
            ],
            'editor' => [
                'display_name' => 'Editor',
                'description' => 'Menyusun dan mengedit konten serta aset media.',
                'is_system_built_in' => true,
            ],
            'content_creator' => [
                'display_name' => 'Content Creator',
                'description' => 'Membuat draf konten dan menggunakan AI Content Studio.',
                'is_system_built_in' => true,
            ],
            'publisher' => [
                'display_name' => 'Publisher',
                'description' => 'Menerbitkan dan menjadwalkan konten yang telah disetujui.',
                'is_system_built_in' => true,
            ],
            'analyst' => [
                'display_name' => 'Analyst',
                'description' => 'Menganalisis performa konten dan mengekspor laporan.',
                'is_system_built_in' => true,
            ],
            'viewer' => [
                'display_name' => 'Viewer',
                'description' => 'Akses baca-saja terhadap konten, kalender, dan aset media.',
                'is_system_built_in' => true,
            ],
        ];

        $roleIds = [];
        foreach ($roles as $name => $meta) {
            $existing = DB::table('roles')->where('name', $name)->first();
            if ($existing) {
                $roleIds[$name] = $existing->id;
            } else {
                $id = (string) Str::uuid();
                DB::table('roles')->insert([
                    'id' => $id,
                    'name' => $name,
                    'display_name' => $meta['display_name'],
                    'description' => $meta['description'],
                    'is_system_built_in' => $meta['is_system_built_in'],
                    'created_at' => now(),
                ]);
                $roleIds[$name] = $id;
            }
        }

        // 2. Definisi Granular Permissions
        $permissions = [
            // Company
            ['name' => 'company.view', 'module' => 'company', 'description' => 'Melihat profil perusahaan'],
            ['name' => 'company.update', 'module' => 'company', 'description' => 'Mengubah profil perusahaan'],
            ['name' => 'company.delete', 'module' => 'company', 'description' => 'Menghapus perusahaan'],
            ['name' => 'company.manage_billing', 'module' => 'company', 'description' => 'Mengelola paket dan penagihan'],
            ['name' => 'company.view_audit_logs', 'module' => 'company', 'description' => 'Melihat audit logs perusahaan'],

            // Team
            ['name' => 'team.view', 'module' => 'team', 'description' => 'Melihat anggota tim'],
            ['name' => 'team.invite', 'module' => 'team', 'description' => 'Mengundang anggota tim baru'],
            ['name' => 'team.update_role', 'module' => 'team', 'description' => 'Mengubah peran anggota tim'],
            ['name' => 'team.remove_member', 'module' => 'team', 'description' => 'Mengeluarkan anggota tim'],

            // Brand
            ['name' => 'brand.view', 'module' => 'brand', 'description' => 'Melihat daftar brand'],
            ['name' => 'brand.create', 'module' => 'brand', 'description' => 'Membuat brand baru'],
            ['name' => 'brand.update', 'module' => 'brand', 'description' => 'Mengubah data brand & guidelines'],
            ['name' => 'brand.delete', 'module' => 'brand', 'description' => 'Menghapus brand'],

            // Social Integration
            ['name' => 'social.view', 'module' => 'social', 'description' => 'Melihat akun media sosial'],
            ['name' => 'social.connect', 'module' => 'social', 'description' => 'Menghubungkan akun media sosial'],
            ['name' => 'social.reconnect', 'module' => 'social', 'description' => 'Menyambung ulang token akun'],
            ['name' => 'social.disconnect', 'module' => 'social', 'description' => 'Memutus koneksi akun'],

            // Media
            ['name' => 'media.view', 'module' => 'media', 'description' => 'Melihat aset media'],
            ['name' => 'media.upload', 'module' => 'media', 'description' => 'Mengunggah aset media'],
            ['name' => 'media.process', 'module' => 'media', 'description' => 'Menjalankan pemrosesan media'],
            ['name' => 'media.delete', 'module' => 'media', 'description' => 'Menghapus aset media'],

            // Content
            ['name' => 'content.view', 'module' => 'content', 'description' => 'Melihat postingan konten'],
            ['name' => 'content.create', 'module' => 'content', 'description' => 'Membuat draf konten baru'],
            ['name' => 'content.edit', 'module' => 'content', 'description' => 'Mengedit konten'],
            ['name' => 'content.delete', 'module' => 'content', 'description' => 'Menghapus konten'],
            ['name' => 'content.submit_approval', 'module' => 'content', 'description' => 'Mengajukan persetujuan konten'],

            // Approval
            ['name' => 'approval.view', 'module' => 'approval', 'description' => 'Melihat antrean persetujuan'],
            ['name' => 'approval.action', 'module' => 'approval', 'description' => 'Menyetujui atau merevisi konten'],
            ['name' => 'approval.configure_workflow', 'module' => 'approval', 'description' => 'Mengatur alur persetujuan'],

            // Publishing
            ['name' => 'publishing.view_calendar', 'module' => 'publishing', 'description' => 'Melihat kalender konten'],
            ['name' => 'publishing.reschedule', 'module' => 'publishing', 'description' => 'Menggeser jadwal konten'],
            ['name' => 'publishing.publish_now', 'module' => 'publishing', 'description' => 'Menerbitkan konten seketika'],
            ['name' => 'publishing.schedule', 'module' => 'publishing', 'description' => 'Menjadwalkan konten'],
            ['name' => 'publishing.retry', 'module' => 'publishing', 'description' => 'Retry publikasi gagal'],
            ['name' => 'publishing.view_logs', 'module' => 'publishing', 'description' => 'Melihat log eksekusi publikasi'],

            // AI Studio
            ['name' => 'ai.generate_text', 'module' => 'ai', 'description' => 'Generasi teks AI'],
            ['name' => 'ai.generate_image', 'module' => 'ai', 'description' => 'Generasi gambar AI'],
            ['name' => 'ai.manage_templates', 'module' => 'ai', 'description' => 'Mengelola prompt template'],
            ['name' => 'ai.view_usage', 'module' => 'ai', 'description' => 'Melihat pemakaian kredit AI'],

            // Analytics
            ['name' => 'analytics.view', 'module' => 'analytics', 'description' => 'Melihat performa metrik'],
            ['name' => 'analytics.export', 'module' => 'analytics', 'description' => 'Ekspor laporan PDF & Excel'],

            // Support
            ['name' => 'support.create_ticket', 'module' => 'support', 'description' => 'Membuat tiket kendala'],
            ['name' => 'support.view_ticket', 'module' => 'support', 'description' => 'Melihat tiket kendala'],
        ];

        $permissionIds = [];
        foreach ($permissions as $perm) {
            $existing = DB::table('permissions')->where('name', $perm['name'])->first();
            if ($existing) {
                $permissionIds[$perm['name']] = $existing->id;
            } else {
                $id = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'id' => $id,
                    'name' => $perm['name'],
                    'module' => $perm['module'],
                    'description' => $perm['description'],
                    'created_at' => now(),
                ]);
                $permissionIds[$perm['name']] = $id;
            }
        }

        // 3. Mapping Role vs Permissions berdasarkan Matriks di 06-RBAC-PERMISSION-MATRIX.md
        $rolePermissions = [
            'company_owner' => array_keys($permissionIds), // Owner memiliki semua permissions tenant
            'company_admin' => [
                'company.view', 'company.update', 'company.view_audit_logs',
                'team.view', 'team.invite', 'team.update_role', 'team.remove_member',
                'brand.view', 'brand.create', 'brand.update', 'brand.delete',
                'social.view', 'social.connect', 'social.reconnect', 'social.disconnect',
                'media.view', 'media.upload', 'media.process', 'media.delete',
                'content.view', 'content.create', 'content.edit', 'content.delete', 'content.submit_approval',
                'approval.view', 'approval.action', 'approval.configure_workflow',
                'publishing.view_calendar', 'publishing.reschedule', 'publishing.publish_now', 'publishing.schedule', 'publishing.retry', 'publishing.view_logs',
                'ai.generate_text', 'ai.generate_image', 'ai.manage_templates', 'ai.view_usage',
                'analytics.view', 'analytics.export',
                'support.create_ticket', 'support.view_ticket',
            ],
            'manager' => [
                'company.view', 'team.view', 'brand.view', 'social.view', 'social.reconnect',
                'media.view', 'media.upload', 'media.process', 'media.delete',
                'content.view', 'content.create', 'content.edit', 'content.delete', 'content.submit_approval',
                'approval.view', 'approval.action',
                'publishing.view_calendar', 'publishing.reschedule', 'publishing.publish_now', 'publishing.schedule', 'publishing.retry', 'publishing.view_logs',
                'ai.generate_text', 'ai.generate_image', 'ai.manage_templates',
                'analytics.view', 'analytics.export',
                'support.create_ticket', 'support.view_ticket',
            ],
            'editor' => [
                'company.view', 'team.view', 'brand.view', 'social.view',
                'media.view', 'media.upload', 'media.process', 'media.delete',
                'content.view', 'content.create', 'content.edit', 'content.delete', 'content.submit_approval',
                'publishing.view_calendar',
                'ai.generate_text', 'ai.generate_image',
                'support.create_ticket', 'support.view_ticket',
            ],
            'content_creator' => [
                'company.view', 'team.view', 'brand.view', 'social.view',
                'media.view', 'media.upload', 'media.process', 'media.delete',
                'content.view', 'content.create', 'content.edit', 'content.delete', 'content.submit_approval',
                'publishing.view_calendar',
                'ai.generate_text', 'ai.generate_image',
                'support.create_ticket', 'support.view_ticket',
            ],
            'publisher' => [
                'company.view', 'team.view', 'brand.view', 'social.view',
                'media.view',
                'content.view',
                'publishing.view_calendar', 'publishing.reschedule', 'publishing.publish_now', 'publishing.schedule', 'publishing.retry', 'publishing.view_logs',
                'support.create_ticket', 'support.view_ticket',
            ],
            'analyst' => [
                'company.view', 'team.view', 'brand.view', 'social.view',
                'media.view',
                'content.view',
                'publishing.view_calendar',
                'analytics.view', 'analytics.export',
                'support.create_ticket', 'support.view_ticket',
            ],
            'viewer' => [
                'company.view', 'team.view', 'brand.view', 'social.view',
                'media.view',
                'content.view',
                'publishing.view_calendar',
                'support.create_ticket', 'support.view_ticket',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $roleId = $roleIds[$roleName] ?? null;
            if (!$roleId) continue;

            foreach ($perms as $permName) {
                $permId = $permissionIds[$permName] ?? null;
                if (!$permId) continue;

                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $permId],
                    ['id' => (string) Str::uuid()]
                );
            }
        }
    }
}
