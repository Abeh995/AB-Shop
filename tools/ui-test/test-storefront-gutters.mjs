import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { chromium } from 'playwright';

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(scriptDir, '../..');
const cssFiles = [
  'assets/css/client-tokens.css',
  'assets/css/client-base.css',
  'assets/css/client-components.css',
  'assets/css/client-layout.css',
  'assets/css/client-patterns.css',
];
const css = (await Promise.all(cssFiles.map((file) => readFile(path.join(repoRoot, file), 'utf8')))).join('\n');
const schema = await readFile(path.join(repoRoot, 'database/schema.sql'), 'utf8');

function luminance(hex) {
  const channels = [1, 3, 5].map((offset) => parseInt(hex.slice(offset, offset + 2), 16) / 255);
  const linear = channels.map((value) => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4);
  return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
}

function contrastRatio(foreground, background) {
  const values = [luminance(foreground), luminance(background)].sort((a, b) => b - a);
  return (values[0] + 0.05) / (values[1] + 0.05);
}

const seededThemes = new Map();
for (const [, id, key, value] of schema.matchAll(/\((\d+),\s*'color',\s*'([^']+)',\s*'(#[0-9a-fA-F]{6})'\)/g)) {
  const theme = seededThemes.get(id) ?? {};
  theme[key] = value;
  seededThemes.set(id, theme);
}

for (const id of ['1', '2', '3', '4']) {
  const theme = seededThemes.get(id);
  assert.ok(theme?.muted && theme.bg && theme.surface, `missing seeded colors for theme ${id}`);
  for (const surface of [theme.bg, theme.surface]) {
    assert.ok(
      contrastRatio(theme.muted, surface) >= 4.5,
      `theme ${id} muted text contrast below 4.5:1 against ${surface}`,
    );
  }
}
console.log('PASS seeded muted text contrast at 4.5:1 or above');

const browser = await chromium.launch({ headless: true });

try {
  const page = await browser.newPage();
  await page.setContent(`
    <main class="container c-section section" data-page="cart">
      <h1>سبد خرید</h1>
      <p>نمونهٔ محتوای صفحهٔ سبد خرید</p>
    </main>
    <section class="container section" data-page="account">
      <h1>حساب کاربری</h1>
      <p>نمونهٔ محتوای صفحهٔ حساب کاربری</p>
      <a class="account-logout-btn" href="#">خروج از حساب</a>
      <div class="account-hub-grid" data-account-grid>
        <div class="customer-card">سفارش‌های من</div>
        <aside class="customer-card">سبد خرید فعلی</aside>
      </div>
      <a class="c-btn c-btn--outline customer-order-btn" href="#">مشاهده جزئیات و فاکتور</a>
    </section>
  `);
  await page.addStyleTag({ content: css });

  for (const viewport of [
    { width: 390, height: 844, expectedGutter: 16 },
    { width: 768, height: 1024, expectedGutter: 16 },
    { width: 1280, height: 800, expectedGutter: 30 },
  ]) {
    await page.setViewportSize({ width: viewport.width, height: viewport.height });

    const result = await page.evaluate(() => {
      const pages = [...document.querySelectorAll('[data-page]')].map((element) => {
        const style = getComputedStyle(element);
        return {
          page: element.dataset.page,
          paddingInlineStart: parseFloat(style.paddingInlineStart),
          paddingInlineEnd: parseFloat(style.paddingInlineEnd),
          paddingBlockStart: parseFloat(style.paddingBlockStart),
          paddingBlockEnd: parseFloat(style.paddingBlockEnd),
        };
      });
      const logout = document.querySelector('.account-logout-btn');
      const orderLink = document.querySelector('.customer-order-btn');
      const accountGrid = document.querySelector('[data-account-grid]');
      return {
        pages,
        accountControls: {
          logoutHeight: logout.getBoundingClientRect().height,
          orderLinkHeight: orderLink.getBoundingClientRect().height,
          columns: getComputedStyle(accountGrid).gridTemplateColumns.split(' ').length,
        },
        viewportWidth: document.documentElement.clientWidth,
        documentWidth: document.documentElement.scrollWidth,
      };
    });

    for (const pageResult of result.pages) {
      assert.equal(
        pageResult.paddingInlineStart,
        viewport.expectedGutter,
        `${pageResult.page} inline-start gutter at ${viewport.width}px`,
      );
      assert.equal(
        pageResult.paddingInlineEnd,
        viewport.expectedGutter,
        `${pageResult.page} inline-end gutter at ${viewport.width}px`,
      );
      assert.equal(pageResult.paddingBlockStart, 40, `${pageResult.page} block-start spacing`);
      assert.equal(pageResult.paddingBlockEnd, 40, `${pageResult.page} block-end spacing`);
    }

    assert.ok(
      result.documentWidth <= result.viewportWidth,
      `horizontal overflow at ${viewport.width}px: ${result.documentWidth}px > ${result.viewportWidth}px`,
    );
    assert.ok(result.accountControls.logoutHeight >= 44, `account logout target below 44px at ${viewport.width}px`);
    assert.ok(result.accountControls.orderLinkHeight >= 44, `account order link target below 44px at ${viewport.width}px`);
    assert.equal(
      result.accountControls.columns,
      viewport.width <= 900 ? 1 : 2,
      `account column count at ${viewport.width}px`,
    );
    console.log(`PASS storefront gutters and account controls at ${viewport.width}px (${viewport.expectedGutter}px inline)`);
  }
} finally {
  await browser.close();
}
