import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { AdminResident } from '../../lib/api';
import { json, noContent, stubApi } from '../../test/fakeApi';
import { AdminResidentsPage } from './AdminResidentsPage';

const invited: AdminResident = {
    id: 7,
    name: '花子',
    email: 'hanako@example.com',
    move_in_date: '2026-01-15',
    move_out_date: null,
    line_linked: false,
    rotation: { position: 3, starts_on: '2026-01-19', ends_on: null },
    invitation: 'pending',
};

function fillForm() {
    fireEvent.change(screen.getByLabelText('名前'), { target: { value: '花子' } });
    fireEvent.change(screen.getByLabelText('メールアドレス'), { target: { value: 'hanako@example.com' } });
    fireEvent.change(screen.getByLabelText('入居日'), { target: { value: '2026-01-15' } });
    fireEvent.change(screen.getByLabelText('当番に入る最初の週'), { target: { value: '2026-01-19' } });
    fireEvent.click(screen.getByRole('button', { name: '追加して招待メールを送る' }));
}

describe('AdminResidentsPage', () => {
    it('招待中の住人がいる場合、招待中と順番を表示すること', () => {
        render(<AdminResidentsPage residents={[invited]} onChanged={() => {}} />);

        expect(screen.getByText('招待中')).toBeInTheDocument();
        expect(screen.getByText('当番 3番目・1月19日からの週から')).toBeInTheDocument();
    });

    it('パスワードを設定済みの住人の場合、招待の再送ボタンを出さないこと', () => {
        render(<AdminResidentsPage residents={[{ ...invited, invitation: null }]} onChanged={() => {}} />);

        expect(screen.queryByRole('button', { name: '招待メールを送り直す' })).not.toBeInTheDocument();
    });

    it('住人を追加した場合、送ったことを表示し一覧を読み込み直すこと', async () => {
        const fetchMock = stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/admin/residents': () => json(201, { data: invited }),
        });
        const onChanged = vi.fn();
        render(<AdminResidentsPage residents={[]} onChanged={onChanged} />);

        fillForm();

        expect(await screen.findByText('花子さんを追加し、招待メールを送りました。')).toBeInTheDocument();
        expect(onChanged).toHaveBeenCalled();
        expect(fetchMock).toHaveBeenCalledWith(
            '/api/admin/residents',
            expect.objectContaining({
                body: JSON.stringify({
                    name: '花子',
                    email: 'hanako@example.com',
                    move_in_date: '2026-01-15',
                    rotation_starts_on: '2026-01-19',
                }),
            }),
        );
    });

    it('当番の週が選べない場合、サーバーのメッセージをその欄に表示すること', async () => {
        stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/admin/residents': () =>
                json(422, {
                    message: 'invalid',
                    errors: { rotation_starts_on: ['その週の担当はもう決まっています。'] },
                }),
        });
        render(<AdminResidentsPage residents={[]} onChanged={() => {}} />);

        fillForm();

        expect(await screen.findByText('その週の担当はもう決まっています。')).toBeInTheDocument();
    });

    it('招待を送り直した場合、送り直したことを表示すること', async () => {
        stubApi({
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/admin/residents/7/invitation': () => noContent(),
        });
        render(<AdminResidentsPage residents={[invited]} onChanged={() => {}} />);

        fireEvent.click(screen.getByRole('button', { name: '招待メールを送り直す' }));

        expect(await screen.findByText('花子さんに招待メールを送り直しました。')).toBeInTheDocument();
    });
});
