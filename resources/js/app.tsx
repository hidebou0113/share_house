import { RouterProvider } from '@tanstack/react-router';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { createAuthStore } from './lib/auth';
import { createAppRouter } from './router';

const rootElement = document.getElementById('app');

if (rootElement === null) {
    throw new Error('Reactの描画先となる #app が見つかりません。');
}

const router = createAppRouter(createAuthStore());

createRoot(rootElement).render(
    <StrictMode>
        <RouterProvider router={router} />
    </StrictMode>,
);
