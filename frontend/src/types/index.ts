export interface User {
  id: string;
  name: string;
  email: string;
  avatar_url?: string | null;
  is_super_admin?: boolean;
}

export interface Company {
  id: string;
  name: string;
  slug: string;
  logo_url?: string | null;
  timezone?: string;
  role?: string;
  role_display?: string;
  permissions?: string[];
}

export interface QuotaStats {
  used_brands: number;
  max_brands?: number;
  used_social_accounts: number;
  max_social_accounts?: number;
  used_team_members: number;
  max_team_members?: number;
  used_storage_bytes: number;
  max_storage_bytes?: number;
  used_monthly_posts: number;
  monthly_post_limit?: number;
  ai_credit_balance: number;
  monthly_ai_credits?: number;
  has_connected_ai?: boolean;
  ai_mode?: 'byok' | 'platform' | 'unconnected';
  active_ai_provider?: {
    id?: string | null;
    provider_name: string;
    label: string;
    default_model_code?: string;
    connection_status?: string;
    credit_quota?: number | null;
  } | null;
  ai_total_estimated_cost_usd?: number;
  plan_name?: string;
}

export interface TeamMember {
  id: string;
  name: string;
  email: string;
  avatar_url?: string | null;
  role: string;
  role_display: string;
  role_description?: string;
  status: string;
  joined_at: string;
  is_owner?: boolean;
}

export interface RoleItem {
  id: string;
  name: string;
  display_name: string;
  description: string;
}

export interface ComposerSeedDraft {
  brandId?: string;
  title?: string;
  masterCaption?: string;
  masterHashtags?: string;
  selectedPlatforms?: string[];
  variantCaptions?: Record<string, string>;
  variantHashtags?: Record<string, string>;
}

export interface ApiResponse<T = any> {
  success: boolean;
  message: string;
  data: T;
  meta?: {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
  error_code?: string;
  errors?: Record<string, string[]>;
}
