import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { BrandManagementView } from '../BrandManagementView';
import api from '../../../services/api';

vi.mock('../../../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('BrandManagementView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    (api.get as any).mockResolvedValue({
      data: {
        success: true,
        data: [
          {
            id: 'brand-1',
            name: 'Awak Green Coffee',
            slug: 'awak-green-coffee',
            brand_voice: 'Hangat dan informatif',
            brand_colors: ['#16A34A'],
            default_hashtags: ['#Coffee'],
            guidelines: { target_audience: 'Profesional muda' },
          },
        ],
      },
    });
    (api.delete as any).mockResolvedValue({ data: { success: true } });
  });

  it('renders brands and opens accessible ConfirmDialog on delete', async () => {
    render(<BrandManagementView />);

    await waitFor(() => {
      expect(screen.getByText('Awak Green Coffee')).toBeInTheDocument();
    });

    const deleteBtn = screen.getByTitle('Hapus Brand');
    fireEvent.click(deleteBtn);

    await waitFor(() => {
      expect(screen.getByText('Hapus Brand?')).toBeInTheDocument();
    });

    fireEvent.click(screen.getByRole('button', { name: /Ya, Hapus Brand/i }));

    await waitFor(() => {
      expect(api.delete).toHaveBeenCalledWith('/brands/brand-1');
    });
  });
});
