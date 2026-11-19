import { test, expect } from '@playwright/test';

const ADMIN_EMAIL = 'playwright-admin@foodchain.test';
const ADMIN_PASSWORD = 'password';

async function login(page) {
  await page.goto('/admin/login');
  await page.fill('#email', ADMIN_EMAIL);
  await page.fill('#password', ADMIN_PASSWORD);
  await Promise.all([
    page.waitForURL('**/admin/dashboard'),
    page.getByRole('button', { name: 'Sign In' }).click(),
  ]);
}

test('admin can create a manual invoice from the create page', async ({ page }) => {
  page.on('dialog', (dialog) => dialog.accept());
  await login(page);

  // Navigate to manual invoices create page
  await page.goto('/admin/manual-invoices/create');
  await expect(page.getByRole('heading', { name: 'Create Manual Invoice' })).toBeVisible();

  // --- Customer Information ---
  await page.fill('#customerName', 'Adaeze Okafor');
  await page.fill('#customerPhone', '08030000001');
  await page.fill('#customerEmail', 'adaeze@example.com');
  await page.fill('#deliveryAddress', '12 Market Road');
  await page.fill('#deliveryCity', 'Lagos');
  await page.fill('#deliveryState', 'Lagos');

  // --- Add a Product ---
  await page.fill('#productSearch', 'Browser Rice');
  await page.waitForTimeout(500); // debounce
  await page.locator('.mi-result').first().click();

  // Verify item was added. The service charge is embedded in the catalogue
  // price, so there is no separate service-charge input on the form.
  await expect(page.locator('#itemsBody tr')).toHaveCount(1);
  await expect(page.locator('#serviceChargeValue')).toHaveCount(0);
  await expect(page.getByText('Service charge', { exact: true })).toHaveCount(0);

  await page.fill('#deliveryFee', '5000');

  // --- Generate Invoice ---
  await page.getByRole('button', { name: 'Generate Invoice' }).click();

  // Should redirect to show page with success message
  await expect(page).toHaveURL(/.*\/admin\/manual-invoices\/\d+$/);
  await expect(page.getByText('Invoice').first()).toBeVisible();
});

test('admin can create an invoice with a manually entered product', async ({ page }) => {
  page.on('dialog', (dialog) => dialog.accept());
  await login(page);

  await page.goto('/admin/manual-invoices/create');

  await page.fill('#customerName', 'Manual Entry Customer');
  await page.fill('#customerPhone', '08030000009');

  // Add a product that does not exist in the catalogue.
  await page.click('#toggleManualEntryBtn');
  await page.fill('#manualProductName', 'Custom Bag of Rice');
  await page.fill('#manualProductSku', 'CUSTOM-1');
  await page.fill('#manualProductUnit', 'bag');
  await page.fill('#manualProductPrice', '750');
  await page.click('#addManualProductBtn');

  await expect(page.locator('#itemsBody tr')).toHaveCount(1);
  await expect(page.locator('input[name="items[0][product_name]"]')).toHaveValue('Custom Bag of Rice');
  // 750 is the pre-charge price; the 5% charge is embedded in the unit price.
  await expect(page.locator('#sumGrand')).toContainText('787.50');

  await page.getByRole('button', { name: 'Generate Invoice' }).click();

  await expect(page).toHaveURL(/.*\/admin\/manual-invoices\/\d+$/);
  await expect(page.getByText('Custom Bag of Rice')).toBeVisible();
});

test('admin cannot create invoice without products', async ({ page }) => {
  page.on('dialog', (dialog) => dialog.accept());
  await login(page);

  await page.goto('/admin/manual-invoices/create');

  await page.fill('#customerName', 'Test Customer');
  await page.fill('#customerPhone', '08030000001');

  await page.getByRole('button', { name: 'Generate Invoice' }).click();

  // Should stay on create page with validation error
  await expect(page.getByText('Add at least one product to the invoice.')).toBeVisible();
});

test('service charge is embedded in manually entered prices on create', async ({ page }) => {
  page.on('dialog', (dialog) => dialog.accept());
  await login(page);

  await page.goto('/admin/manual-invoices/create');

  await page.fill('#customerName', 'Test Customer');
  await page.fill('#customerPhone', '08030000001');

  await page.click('#toggleManualEntryBtn');
  await page.fill('#manualProductName', 'Embedded Charge Rice');
  await page.fill('#manualProductPrice', '1000');
  await page.click('#addManualProductBtn');
  await page.fill('input[name="items[0][quantity]"]', '2');

  // 1,000 attracts the 5% mid-band charge. It is embedded in each unit price,
  // so the preview is 2 x 1,050 = 2,100 with no separate charge row.
  await expect(page.locator('#sumGrand')).toContainText('2,100.00');
  await expect(page.getByText('Service charge', { exact: true })).toHaveCount(0);

  await page.fill('#deliveryFee', '5000');
  await expect(page.locator('#sumGrand')).toContainText('7,100.00');
});

test('admin can record payment on invoice show page', async ({ page }) => {
  page.on('dialog', (dialog) => dialog.accept());
  await login(page);

  // First create an invoice via API-like flow through UI
  await page.goto('/admin/manual-invoices/create');

  await page.fill('#customerName', 'Payment Test Customer');
  await page.fill('#customerPhone', '08030000002');

  await page.fill('#productSearch', 'Browser Beans');
  await page.waitForTimeout(500);
  await page.locator('.mi-result').first().click();

  await page.fill('#deliveryFee', '0');

  await page.getByRole('button', { name: 'Generate Invoice' }).click();
  await expect(page).toHaveURL(/.*\/admin\/manual-invoices\/\d+$/);

  // Record a partial payment (outstanding balance is ₦200)
  await page.getByRole('button', { name: 'Record Payment' }).click();
  await page.fill('input[name="amount"]', '100');
  await page.selectOption('select[name="payment_method"]', 'cash');
  await page.fill('input[name="payment_date"]', new Date().toISOString().split('T')[0]);
  await page.locator('#paymentModal button[type="submit"]').click();
  await page.waitForURL(/.*\/admin\/manual-invoices\/\d+$/);

  await expect(page.getByText('Payment recorded. Outstanding balance updated.')).toBeVisible();
});

test('admin can generate and download PDF', async ({ page }) => {
  page.on('dialog', (dialog) => dialog.accept());
  await login(page);

  await page.goto('/admin/manual-invoices/create');

  await page.fill('#customerName', 'PDF Test Customer');
  await page.fill('#customerPhone', '08030000003');

  await page.fill('#productSearch', 'Browser Garri');
  await page.waitForTimeout(500);
  await page.locator('.mi-result').first().click();

  await page.fill('#deliveryFee', '0');

  await page.getByRole('button', { name: 'Generate Invoice' }).click();
  await expect(page).toHaveURL(/.*\/admin\/manual-invoices\/\d+$/);

  // Download PDF
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('link', { name: 'PDF' }).first().click();
  const download = await downloadPromise;
  expect(download.suggestedFilename()).toContain('.pdf');
});
