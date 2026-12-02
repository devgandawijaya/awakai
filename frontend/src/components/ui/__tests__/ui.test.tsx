import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent, act } from '@testing-library/react';
import { Button, Badge, Modal, ConfirmDialog, EmptyState, ToastViewport, notify } from '../index';

describe('AwakAi UI Primitives', () => {
  it('renders Button with loading state and disables click', () => {
    const onClick = vi.fn();
    render(
      <Button loading onClick={onClick}>
        Simpan
      </Button>
    );
    const btn = screen.getByRole('button', { name: /simpan/i });
    expect(btn).toBeDisabled();
    fireEvent.click(btn);
    expect(onClick).not.toHaveBeenCalled();
  });

  it('renders Badge with green enterprise tone', () => {
    render(<Badge tone="green">Aktif</Badge>);
    expect(screen.getByText('Aktif')).toHaveClass('bg-brand-50');
  });

  it('opens Modal with accessible role and closes on Escape', () => {
    const onClose = vi.fn();
    render(
      <Modal open={true} onClose={onClose} title="Pengaturan Provider">
        <p>Isi dialog</p>
      </Modal>
    );
    expect(screen.getByRole('dialog')).toBeInTheDocument();
    expect(screen.getByText('Pengaturan Provider')).toBeInTheDocument();
    fireEvent.keyDown(window, { key: 'Escape' });
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('triggers ConfirmDialog confirmation callback', () => {
    const onConfirm = vi.fn();
    const onClose = vi.fn();
    render(
      <ConfirmDialog
        open={true}
        onClose={onClose}
        onConfirm={onConfirm}
        title="Hapus Agent"
        message="Yakin ingin menghapus?"
        confirmLabel="Hapus"
        danger
      />
    );
    fireEvent.click(screen.getByRole('button', { name: 'Hapus' }));
    expect(onConfirm).toHaveBeenCalledTimes(1);
  });

  it('renders EmptyState with action', () => {
    render(
      <EmptyState
        title="Belum ada data"
        description="Mulai buat item baru"
        action={<Button>Buat Baru</Button>}
      />
    );
    expect(screen.getByText('Belum ada data')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Buat Baru' })).toBeInTheDocument();
  });

  it('displays Toast notification via notify helper', () => {
    render(<ToastViewport />);
    act(() => {
      notify.success('Operasi berhasil', 'Sukses');
    });
    expect(screen.getByRole('status')).toHaveTextContent('Operasi berhasil');
  });
});
