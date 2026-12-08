# Workspace browser checks

Run against a locally served CRM with a disposable migrated and seeded MySQL database. The suite uses the seeded `admin@example.com` / `admin123` login and creates completed follow-ups. It refuses remote URLs.

```sh
npm ci
npx playwright install chromium
npm run test:workspace-ui
```

The default URL is `http://localhost:3000`; override with `WORKSPACE_UI_URL`. Use `PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH` for an existing Chromium installation. Desktop and mobile screenshots are saved under `test-results/workspace/`.

Checks cover quick creation, bulk completion, the Done bucket, dialog focus, stale search responses, setup readiness and mobile overflow.
