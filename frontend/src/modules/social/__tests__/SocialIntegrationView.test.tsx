import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { SocialIntegrationView } from '../SocialIntegrationView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('SocialIntegrationView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockImplementation((url: string) => {
      if (url === '/brands') {
        return Promise.resolve({
          data: { success: true, data: [{ id: 'brand-1', name: 'AwakAi Brand' }] },
        });
      }
      if (url === '/social/guides') {
        return Promise.resolve({ data: { success: true, data: [] } });
      }
      if (url === '/social/platforms') {
        return Promise.resolve({
          data: {
            success: true,
            data: [{ id: 'plat-ig', code: 'instagram', name: 'Instagram', is_active: true }],
          },
        });
      }
      if (url === '/social/oauth-credentials') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                platform_id: 'plat-ig',
                platform_code: 'instagram',
                platform_name: 'Instagram',
                is_configured: false,
                source: 'none',
                has_company_credential: false,
                is_active: false,
                client_id: null,
                has_client_secret: false,
                client_secret_masked: null,
                app_id: null,
                redirect_url: 'http://localhost/api/v1/social/oauth/instagram/callback',
                default_callback_url: 'http://localhost/api/v1/social/oauth/instagram/callback',
                default_scopes: ['instagram_basic', 'instagram_content_publish'],
                suggested_scopes: ['instagram_basic', 'instagram_content_publish'],
                environment: 'production',
              },
            ],
          },
        });
      }
      if (url.startsWith('/social/accounts')) {
        return Promise.resolve({ data: { success: true, data: [] } });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    (api.put as any).mockResolvedValue({
      data: {
        success: true,
        data: {
          platform_code: 'instagram',
          is_configured: true,
          source: 'company',
          has_company_credential: true,
          client_id: 'my-ig-client-id',
        },
      },
    });
  });

  it('allows configuring company OAuth app credentials directly inside the app', async () => {
    render(<SocialIntegrationView />);

    expect(await screen.findByText('Belum Dikonfigurasi')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /OAuth App/i }));

    expect(await screen.findByText(/Konfigurasi OAuth App — Instagram Business/i)).toBeInTheDocument();

    fireEvent.change(screen.getByPlaceholderText('Masukkan Client ID dari portal developer'), {
      target: { value: 'my-ig-client-id' },
    });
    fireEvent.change(screen.getByPlaceholderText('Masukkan Client Secret'), {
      target: { value: 'my-ig-client-secret' },
    });

    fireEvent.click(screen.getByRole('button', { name: /Simpan Konfigurasi OAuth/i }));

    await waitFor(() => {
      expect(api.put).toHaveBeenCalledWith(
        '/social/oauth-credentials/instagram',
        expect.objectContaining({
          client_id: 'my-ig-client-id',
          client_secret: 'my-ig-client-secret',
        })
      );
    });
  });
});
