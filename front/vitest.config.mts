import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import { fileURLToPath } from "node:url";

export default defineConfig({
    plugins: [
        react(),
    ],

    resolve: {
        tsconfigPaths: true,
    },

    test: {
        environment: 'jsdom',

        setupFiles: ['./tests/setup.ts'],

        include: [
            'tests/**/*.test.ts',
            'tests/**/*.test.tsx',
        ],

        clearMocks: true,
        restoreMocks: true,
        alias: {
            "server-only": fileURLToPath(
                new URL(
                    "./tests/stubs/server-only.ts",
                    import.meta.url,
                ),
            ),
        },
    },
});