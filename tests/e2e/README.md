# E2E Tests

End-to-end tests for ClassifAI. Runs in Chromium by default via [Playwright](https://playwright.dev) and the official [`@wordpress/e2e-test-utils-playwright`](https://github.com/WordPress/gutenberg/tree/HEAD/packages/e2e-test-utils-playwright) helpers.

## Layout

```
tests/e2e/
├── assets/                  # Binary fixtures used by tests
├── config/
│   └── global-setup.ts      # Authenticates, resets DB options and permalinks, activates the mock plugin
├── fixtures/
│   ├── test.ts              # Exports the extended Playwright `test`/`expect` with `classifaiUtils`
│   ├── classifai-utils.ts   # Helpers that mirror the historical Cypress commands
│   └── test-data.ts         # Read canned JSON responses shipped by the test plugin
├── specs/
│   ├── admin/
│   ├── language-processing/
│   ├── image-processing/
│   └── recommendation-service/
├── utils/
│   └── helpers.ts           # wpCli() and the list of optional plugins
├── playwright.config.ts
```

## Prerequisites

- **Node.js** (v26, see `.nvmrc`)
- **Docker**

## Running tests

1. Install dependencies and build the plugin:

   ```bash
   composer install
   npm install
   npm run build
   npx playwright install --with-deps chromium
   ```

2. Start the test environment (port 8889, `.wp-env.test.json`). `npm run test:e2e`
   also starts it when nothing answers on 8889:

   ```bash
   npm run wp-env:test start
   ```

3. Run the full suite:

   ```bash
   npm run test:e2e
   ```

   Or open Playwright UI mode:

   ```bash
   npm run test:e2e:debug
   ```

4. Run a single spec:

   ```bash
   npm run test:e2e -- tests/e2e/specs/admin/admin.spec.ts
   ```

5. Stop the environment:

   ```bash
   npm run wp-env:test stop
   ```

## Notes

- `tests/e2e-plugins/classifai-e2e-test-request-mock-plugin/` short-circuits ClassifAI's
  outbound HTTP via `pre_http_request` and serves canned JSON fixtures so tests never
  hit real provider APIs. The PHPUnit tests load the same fixtures.
- The test environment also maps Classic Editor, ElasticPress and WooCommerce. The global
  setup deactivates them; the specs that need one activate it themselves.
- The local test environment runs the latest WordPress. To test another version, set
  `WP_ENV_CORE` (for example `WP_ENV_CORE=WordPress/WordPress#7.0`) before starting it.
- The PHPUnit tests share the test environment's database but use their own `wptests_`
  tables, so the two suites can run in either order.
- The global setup wipes `classifai_feature_*` options before each suite run so
  tests start from default provider settings/prompts/role permissions.
- Auth is established via storage state in `artifacts/storage-states/admin.json`,
  populated by the global setup — individual tests never need to log in.
