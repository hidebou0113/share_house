import { createMemoryHistory, RouterProvider } from '@tanstack/react-router';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { AdminResident } from '../../lib/api';
import { createAuthStore } from '../../lib/auth';
import { createAppRouter } from '../../router';
import { admin, json, noContent, stubApi } from '../../test/fakeApi';

const added: AdminResident = {
    id: 7,
    name: '花子',
    email: 'hanako@example.com',
    move_in_date: '2026-01-15',
    move_out_date: null,
    line_linked: false,
    rotation: { position: 3, starts_on: '2026-01-19', ends_on: null },
    invitation: 'pending',
};

function newResidentRouter() {
    return createAppRouter(createAuthStore(), createMemoryHistory({ initialEntries: ['/admin/residents/new'] }));
}

async function openAndSubmit() {
    const router = newResidentRouter();
    render(<RouterProvider router={router} />);

    fireEvent.change(await screen.findByLabelText('名前'), { target: { value: '花子' } });
    fireEvent.change(screen.getByLabelText('メールアドレス'), { target: { value: 'hanako@example.com' } });
    fireEvent.change(screen.getByLabelText('入居日'), { target: { value: '2026-01-15' } });
    fireEvent.change(screen.getByLabelText('当番に入る最初の週'), { target: { value: '2026-01-19' } });
    fireEvent.click(screen.getByRole('button', { name: '追加して招待メールを送る' }));

    return router;
}

describe('AdminNewResidentPage', () => {
    it('ページを開いた場合、見出しを住人を追加するにすること', async () => {
        stubApi({ 'GET /api/me': () => json(200, { data: admin }) });
        render(<RouterProvider router={newResidentRouter()} />);

        expect(await screen.findByRole('heading', { level: 1, name: '住人を追加する' })).toBeInTheDocument();
    });

    it('住人を追加した場合、送ったことと一覧へのリンクを表示すること', async () => {
        const fetchMock = stubApi({
            'GET /api/me': () => json(200, { data: admin }),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/admin/residents': () => json(201, { data: added }),
        });

        await openAndSubmit();

        expect(await screen.findByText('花子さんを追加し、招待メールを送りました。')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: '住人の一覧へ' })).toHaveAttribute('href', '/admin/residents');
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
            'GET /api/me': () => json(200, { data: admin }),
            'GET /sanctum/csrf-cookie': () => noContent(),
            'POST /api/admin/residents': () =>
                json(422, {
                    message: 'invalid',
                    errors: { rotation_starts_on: ['その週の担当はもう決まっています。'] },
                }),
        });

        await openAndSubmit();

        expect(await screen.findByText('その週の担当はもう決まっています。')).toBeInTheDocument();
    });
});
