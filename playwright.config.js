import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: 'tests/peramban',
    timeout: 60_000,
    workers: 1,
    outputDir: 'hasil-uji/rincian',
    reporter: [['list']],
    use: {
        baseURL: 'http://127.0.0.1:8000',
        locale: 'id-ID',
        timezoneId: 'Asia/Jakarta',
        permissions: ['geolocation', 'camera'],
        geolocation: { latitude: -6.2, longitude: 106.8166, accuracy: 15 },
        launchOptions: { args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] },
        screenshot: 'only-on-failure',
    },
    webServer: { command: 'php artisan serve --port=8000', url: 'http://127.0.0.1:8000/up', reuseExistingServer: true, env: { PHP_CLI_SERVER_WORKERS: '6' } },
});
