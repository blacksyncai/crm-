import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
    resolve: { alias: { '@': fileURLToPath(new URL('.', import.meta.url)) } },
    plugins: [
        laravel({ input: ['resources/css/dashboard.css', 'resources/js/dashboard.tsx', 'resources/js/inbox.tsx', 'resources/js/agent-dock.tsx', 'resources/js/workspace-theme.ts', 'resources/js/clerk-auth.ts', 'resources/js/landing/main.jsx', 'resources/js/real-estate.ts', 'resources/js/real-estate-deal.ts', 'resources/js/real-estate-swarm.ts', 'resources/css/real-estate.css'], refresh: true }),
        react(), tailwindcss(),
    ],
});
