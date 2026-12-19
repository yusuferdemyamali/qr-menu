import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

if (!process.env.BROWSER_BASE_URL) {
    throw new Error('Set BROWSER_BASE_URL for a disposable local app.');
}

const { chromium } = await import(
    process.env.PLAYWRIGHT_MODULE
        ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href
        : 'playwright'
);
const base = new URL(process.env.BROWSER_BASE_URL);
assert.equal(base.protocol, 'http:');
assert.ok(base.hostname.endsWith('.localhost'));
const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_BIN || undefined,
});
const owner = await browser.newContext({
    viewport: { width: 1440, height: 900 },
});
const visitor = await browser.newContext();
const phone = await browser.newContext({
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
    deviceScaleFactor: 2,
});
const noScript = await browser.newContext({ javaScriptEnabled: false });
const ownerPage = await owner.newPage();
const wideMenu = await visitor.newPage();
const phoneMenu = await phone.newPage();
const menu = wideMenu;
const fallback = await noScript.newPage();
const screenshots = process.env.BROWSER_SCREENSHOTS;
if (screenshots) {
    await mkdir(screenshots, { recursive: true });
}
ownerPage.setDefaultTimeout(8000);
menu.setDefaultTimeout(8000);
phoneMenu.setDefaultTimeout(8000);
fallback.setDefaultTimeout(8000);

const suffix = randomUUID().slice(0, 8);
const password = `Local-browser-${suffix}!`;
const ingredient = 'Ekşi maya, domates ve zeytinyağı.';
const blankName = 'Sade Su';
const featuredName = 'Fırın Tostu';
const ingredients =
    `${ingredient}\n${'Porsiyon bilgisi için menüyü inceleyin.\n'.repeat(35)}`.trim();
const dialogSelector = 'dialog[data-product-dialog]';
const triggerSelector = 'summary[data-product-trigger]';
const themeVariants = [
    ['minimal', 'canvas'],
    ['cafe', 'espresso'],
    ['premium', 'noir'],
    ['riviera', 'riviera'],
    ['botanica', 'botanica'],
    ['street', 'street'],
    ['sakura', 'sakura'],
    ['patisserie', 'patisserie'],
    ['azure', 'azure'],
    ['bistro', 'bistro'],
];

function product(scope, name) {
    return scope.locator('details[data-product-details]').filter({
        has: scope.locator(triggerSelector).getByText(name, { exact: true }),
    });
}

async function open(scope, name) {
    const card = product(scope, name);
    await card.locator(triggerSelector).click();
    const dialog = scope.locator(`${dialogSelector}[open]`);
    await dialog.waitFor();
    assert.equal(
        (await dialog.locator('[data-dialog-title]').textContent()).trim(),
        name,
        `Opened detail title must match ${await card.locator('.mv-product-name').textContent()}`,
    );
    return dialog;
}

async function useTurkish(page) {
    if ((await page.locator('html').getAttribute('lang')) !== 'tr') {
        const [response] = await Promise.all([
            page.waitForResponse(
                (response) =>
                    new URL(response.url()).pathname === '/locale' &&
                    response.request().method() === 'POST',
            ),
            page.getByRole('button', { name: 'Türkçe', exact: true }).click(),
        ]);
        assert.ok(response.status() < 400);
        if (!response.request().isNavigationRequest()) {
            // Inertia updates the switcher before a document load updates html[lang].
            await page
                .getByRole('button', {
                    name: 'Türkçe',
                    exact: true,
                    pressed: true,
                })
                .waitFor();
            await page.reload();
        }
    }

    await page.locator('html[lang=tr]').waitFor({ state: 'attached' });
}

async function register(label) {
    const slug = `details-${label}-${suffix}`;
    const email = `${slug}@example.test`;
    const tenant = new URL(base);
    tenant.hostname = `${slug}.${base.hostname}`;
    await ownerPage.goto(new URL('/kayit', base).href);
    await useTurkish(ownerPage);
    for (const [field, value] of Object.entries({
        business_name: `Tarayıcı ${label}`,
        slug,
        name: 'Tarayıcı Sahibi',
        email,
        password,
        password_confirmation: password,
    })) {
        await ownerPage.locator(`#${field}`).fill(value);
    }
    await ownerPage.getByRole('button', { name: 'İşletme oluştur' }).click();
    await ownerPage.waitForURL(new URL('/yonetim/giris', tenant).href);
    await useTurkish(ownerPage);
    await ownerPage.locator('#email').fill(email);
    await ownerPage.locator('#password').fill(password);
    await ownerPage
        .getByRole('button', { name: 'Giriş yap', exact: true })
        .click();
    await ownerPage.waitForURL(new URL('/yonetim', tenant).href);
    await useTurkish(ownerPage);
    return tenant;
}

async function activatePremium(tenant) {
    await ownerPage.goto(new URL('/yonetim?plan=premium-monthly', tenant).href);
    const premium = ownerPage.locator(
        'input[name="subscription-package"][value="premium"]',
    );
    await ownerPage.locator('label').filter({ has: premium }).click();
    await ownerPage
        .getByRole('button', { name: 'Devam et', exact: true })
        .click();
    await ownerPage
        .getByRole('button', { name: 'Aboneliği etkinleştir' })
        .click();
    await ownerPage
        .getByText('Premium aboneliğiniz etkinleştirildi.')
        .waitFor();
}

function colorAndFont(dialog) {
    return dialog.evaluate(async (element) => {
        await document.fonts.ready;
        const style = getComputedStyle(element);
        return {
            accent: style.getPropertyValue('--theme-primary').trim(),
            family: style.fontFamily,
            priceColor: getComputedStyle(
                element.querySelector('[data-dialog-price]'),
            ).color,
            customFontLoaded: [...document.fonts].some(
                (font) => /lora/i.test(font.family) && font.status === 'loaded',
            ),
        };
    });
}

async function createProduct(name, featured) {
    await ownerPage.getByRole('button', { name: 'Yeni ürün' }).click();
    const form = ownerPage.getByRole('dialog');
    await form.locator('#product-name').fill(name);
    await form.locator('#product-price').fill('95');
    if (featured) {
        await form
            .locator('#product-description')
            .fill('Fırından sıcak servis edilir.');
        await form.locator('#product-ingredients').fill(ingredients);
        await form.locator('#product-calories').fill('0');
        await form
            .getByRole('checkbox', { name: 'Gluten içeren tahıllar' })
            .check();
        await form
            .getByRole('checkbox', { name: 'Süt ve süt ürünleri' })
            .check();
        await form.locator('#product-available').click();
        await form
            .locator('#product-image')
            .setInputFiles('public/demo-assets/tabak.webp');
        if (screenshots) {
            await form.locator('#product-calories').scrollIntoViewIfNeeded();
            await ownerPage.screenshot({
                path: resolve(screenshots, 'owner-product-form.png'),
                animations: 'disabled',
            });
        }
    }
    await form.getByRole('button', { name: 'Ürünü ekle' }).click();
    await form.waitFor({ state: 'hidden' });
}

try {
    const tenant = await register('real');
    await activatePremium(tenant);
    await ownerPage.goto(new URL('/yonetim/menu', tenant).href);
    await ownerPage.getByRole('button', { name: 'Yeni kategori' }).click();
    await ownerPage.locator('#category-name').fill('Fırın');
    await ownerPage.getByRole('button', { name: 'Kategoriyi ekle' }).click();
    await ownerPage.getByRole('dialog').waitFor({ state: 'hidden' });
    await createProduct(featuredName, true);
    await createProduct(blankName, false);
    console.log('PASS management create with details and without details');

    const empty = await register('demo');
    await ownerPage.goto(new URL('/yonetim/gorunum', empty).href);
    const previewSelector = 'iframe[title="Seçili görünümün önizlemesi"]';
    assert.equal(
        await ownerPage.locator(previewSelector).getAttribute('sandbox'),
        'allow-same-origin',
    );
    const preview = ownerPage.frameLocator(previewSelector);
    const demo = await open(preview, 'Flat White');
    assert.match(await demo.innerText(), /110(?:[.,]0+)?\s*kcal/);
    assert.match(await demo.innerText(), /Süt ve süt ürünleri/);
    await menu.goto(empty.href);
    assert.equal(
        await menu.getByText('Flat White', { exact: true }).count(),
        0,
    );
    console.log('PASS preview demo iframe, public empty');

    await ownerPage.goto(new URL('/yonetim/gorunum', tenant).href);
    const real = await open(preview, featuredName);
    assert.match(await real.innerText(), /Ekşi maya/);
    assert.equal(
        await preview.getByText('Flat White', { exact: true }).count(),
        0,
    );
    await real.locator('[data-dialog-close]').click();
    await real.waitFor({ state: 'hidden' });

    await ownerPage.locator('input[name=theme_key][value=premium]').check();
    await preview.locator('body[data-variant=noir]').waitFor();
    const noirDefault = await open(preview, featuredName);
    const noirDefaultStyle = await colorAndFont(noirDefault);
    await noirDefault.locator('[data-dialog-close]').click();
    await ownerPage
        .locator('label')
        .filter({
            has: ownerPage.locator(
                'input[name=primary_color][value="#1D4ED8"]',
            ),
        })
        .click();
    await ownerPage.locator('#font_key').selectOption('lora');
    await preview
        .locator(
            'body[data-variant=noir][data-font=lora][data-custom-color=true]',
        )
        .waitFor();
    const custom = await open(preview, featuredName);
    const customStyle = await colorAndFont(custom);
    assert.match(customStyle.family, /Lora/i);
    assert.match(customStyle.accent, /#1d4ed8|rgb\(29[,\s]+78[,\s]+216\)/i);
    assert.notEqual(customStyle.priceColor, noirDefaultStyle.priceColor);
    assert.equal(
        customStyle.customFontLoaded,
        true,
        'The preview must load the selected font face, not just declare it.',
    );
    if (screenshots) {
        await ownerPage.locator(previewSelector).screenshot({
            path: resolve(screenshots, 'preview-noir-custom.png'),
            animations: 'disabled',
        });
    }
    await menu.goto(tenant.href);
    assert.equal(
        await menu.locator('body').getAttribute('data-theme'),
        'minimal',
    );
    console.log('PASS preview real iframe, theme switch, custom color/font');

    // Save each theme through the owner UI and exercise the actual public QR URL.
    for (const [key, variant] of themeVariants) {
        const themeRadio = ownerPage.locator(
            `input[name=theme_key][value=${key}]`,
        );
        await themeRadio.check();
        const restore = ownerPage.getByRole('button', {
            name: /tema varsayılanlarını kullan/i,
        });
        if (await restore.isVisible()) {
            await restore.click();
        }
        const save = ownerPage.getByRole('button', { name: 'Görünümü kaydet' });
        if (await save.isEnabled()) {
            await save.click();
            await ownerPage
                .getByRole('button', { name: 'Görünümü kaydet' })
                .waitFor();
            await ownerPage.waitForFunction(() =>
                Array.from(document.querySelectorAll('button')).some(
                    (button) =>
                        button.textContent.trim() === 'Görünümü kaydet' &&
                        button.disabled,
                ),
            );
        }
        for (const [width, height] of [
            [390, 844],
            [768, 900],
            [1440, 900],
        ]) {
            const menu = width === 390 ? phoneMenu : wideMenu;
            await menu.setViewportSize({ width, height });
            await menu.emulateMedia({
                reducedMotion: width === 768 ? 'reduce' : 'no-preference',
            });
            const response = await menu.goto(tenant.href);
            assert.equal(response.status(), 200);
            await useTurkish(menu);
            await menu.locator(`body[data-variant=${variant}]`).waitFor();
            const card = product(menu, featuredName);
            const trigger = card.locator(triggerSelector);
            const cardImage = trigger.locator('.menu-product-image img');
            const cardImageWidth = (await cardImage.boundingBox()).width;

            await trigger.focus();
            if (width === 390) {
                await cardImage.tap();
            } else if (width === 768) {
                await trigger.getByText(featuredName, { exact: true }).click();
            } else {
                await trigger.press('Enter');
            }
            const detail = menu.locator(`${dialogSelector}[open]`);
            await detail.waitFor();
            await menu
                .getByRole('dialog', { name: featuredName, exact: true })
                .waitFor();
            const text = await detail.innerText();
            assert.match(text, /Fırın Tostu/);
            assert.match(text, /95,00\s*₺/);
            assert.match(text, /Fırından sıcak servis edilir/);
            assert.match(text, /\b0(?:[.,]0+)?\s*kcal/);
            assert.match(text, /Ekşi maya/);
            assert.match(text, /Gluten içeren tahıllar/);
            assert.match(text, /Süt ve süt ürünleri/);
            assert.match(text, /Tükendi/);
            assert.doesNotMatch(text, /Sade Su/);

            const image = detail.locator('img:visible');
            await image.waitFor();
            await image.evaluate((node) => node.decode());
            assert.ok(
                (await image.boundingBox()).width > cardImageWidth,
                `${variant} ${width}: detail image must be larger`,
            );
            assert.equal(
                await menu.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
                true,
            );
            const layout = await detail.evaluate((element) => {
                const box = element.getBoundingClientRect();
                return {
                    scrolls: element.scrollHeight > element.clientHeight,
                    bottomGap: innerHeight - box.bottom,
                    left: box.left,
                    rightGap: innerWidth - box.right,
                    top: box.top,
                };
            });
            assert.ok(layout.scrolls);
            assert.ok(
                layout.left >= -1 && layout.rightGap >= -1 && layout.top >= -1,
            );
            if (width === 390) assert.ok(layout.bottomGap <= 2);
            if (width === 1440)
                assert.ok(Math.abs(layout.left - layout.rightGap) <= 2);

            const close = detail.locator('[data-dialog-close]');
            assert.equal(
                await close.evaluate(
                    (element) => element === document.activeElement,
                ),
                true,
            );
            if (width === 768) {
                const activeTimings = await detail.evaluate((element) =>
                    element
                        .getAnimations({ subtree: true })
                        .filter(
                            (animation) => animation.playState === 'running',
                        )
                        .map((animation) =>
                            animation.effect.getComputedTiming(),
                        ),
                );
                assert.ok(
                    activeTimings.every(
                        ({ duration, endTime }) =>
                            typeof duration === 'number' &&
                            duration <= 1 &&
                            endTime <= 1,
                    ),
                    'Reduced-motion animations must finish within 1 ms',
                );
                assert.equal(
                    await detail.evaluate(async (element) => {
                        await new Promise((resolve) =>
                            requestAnimationFrame(() =>
                                requestAnimationFrame(resolve),
                            ),
                        );
                        return element
                            .getAnimations({ subtree: true })
                            .some(
                                (animation) =>
                                    animation.playState === 'running',
                            );
                    }),
                    false,
                );
            }
            const detailBounds = await detail.boundingBox();
            await menu.mouse.move(
                detailBounds.x + detailBounds.width / 2,
                detailBounds.y + detailBounds.height / 2,
            );
            await menu.mouse.wheel(0, 400);
            await detail.evaluate((element) => {
                if (element.scrollTop > 0) return;
                return new Promise((resolve, reject) => {
                    const timeout = setTimeout(
                        () => reject(new Error('Modal did not scroll')),
                        2000,
                    );
                    element.addEventListener(
                        'scroll',
                        () => {
                            clearTimeout(timeout);
                            resolve();
                        },
                        { once: true },
                    );
                });
            });
            const scrolledClose = await close.boundingBox();
            assert.ok(
                scrolledClose.y >= detailBounds.y &&
                    scrolledClose.y + scrolledClose.height <=
                        detailBounds.y + detailBounds.height,
                `${variant} ${width}: close button remains visible while details scroll`,
            );
            await detail.evaluate((element) => {
                element.scrollTop = 0;
            });
            if (screenshots && width !== 768) {
                await menu.screenshot({
                    path: resolve(screenshots, `${variant}-${width}.png`),
                    animations: 'disabled',
                });
            }
            const pageScroll = await menu.evaluate(() => scrollY);
            await menu.mouse.move(2, 2);
            await menu.mouse.wheel(0, 500);
            if (width === 390) {
                await close.click();
            } else if (width === 768) {
                await menu.mouse.click(2, 2);
            } else {
                await menu.keyboard.press('Escape');
            }
            await detail.waitFor({ state: 'hidden' });
            assert.equal(await menu.evaluate(() => scrollY), pageScroll);
            assert.equal(
                await trigger.evaluate(
                    (element) => element === document.activeElement,
                ),
                true,
            );

            const blank = await open(menu, blankName);
            assert.equal(await blank.locator('img:visible').count(), 0);
            assert.doesNotMatch(
                await blank.innerText(),
                /kcal|Alerjen|İçindekiler|Tükendi|Fırın Tostu/,
            );
            await blank.locator('[data-dialog-close]').click();
            console.log(`PASS ${variant} ${width}×${height}`);
        }
    }

    await fallback.goto(tenant.href);
    await useTurkish(fallback);
    const fallbackProduct = product(fallback, featuredName);
    await fallbackProduct.locator(triggerSelector).click();
    assert.equal(await fallbackProduct.getAttribute('open'), '');
    assert.match(
        await fallbackProduct.locator('[data-product-full]').innerText(),
        /Ekşi maya/,
    );
    assert.match(
        await fallbackProduct.locator('[data-product-full]').innerText(),
        /\b0(?:[.,]0+)?\s*kcal/,
    );
    assert.match(
        await fallbackProduct.locator('[data-product-full]').innerText(),
        /Süt ve süt ürünleri/,
    );
    assert.equal(await fallback.locator(`${dialogSelector}[open]`).count(), 0);
    console.log('PASS JavaScript disabled: inline details');

    await ownerPage.goto(new URL('/yonetim/menu', tenant).href);
    await ownerPage
        .getByRole('button', { name: `${featuredName} ürününü düzenle` })
        .click();
    const edit = ownerPage.getByRole('dialog');
    assert.equal(
        await edit.locator('#product-ingredients').inputValue(),
        ingredients,
    );
    assert.equal(
        Number(await edit.locator('#product-calories').inputValue()),
        0,
    );
    for (const name of ['Gluten içeren tahıllar', 'Süt ve süt ürünleri']) {
        const field = edit.getByRole('checkbox', { name });
        assert.equal(await field.isChecked(), true);
        await field.uncheck();
    }
    await edit.locator('#product-ingredients').fill('');
    await edit.locator('#product-calories').fill('');
    await edit.getByRole('button', { name: 'Değişiklikleri kaydet' }).click();
    await edit.waitFor({ state: 'hidden' });
    await menu.reload();
    const updated = await open(menu, featuredName);
    assert.match(await updated.innerText(), /Fırından sıcak servis edilir/);
    assert.doesNotMatch(
        await updated.innerText(),
        /kcal|Alerjen|İçindekiler|Ekşi maya/,
    );
    console.log('PASS management edit/clear reflected on next public request');
} finally {
    await browser.close();
}
