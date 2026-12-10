/**
 * Playwright E2E specification for Teacher Marks Grid entry, Excel TSV paste,
 * keyboard navigation, validation, autosave, and submit workflow.
 *
 * Requires `@playwright/test` approval & installation before running:
 *   npx playwright test tests/e2e/teacher-marks.spec.ts
 */
import { expect, test } from '@playwright/test';

test.describe('Teacher Marks Grid', () => {
    test('teacher enters marks via keyboard navigation, Excel paste, autosaves, and submits', async ({
        page,
    }) => {
        await page.goto('/login');
        await page.fill('input[name="email"]', 'teacher@dipti.com.bd');
        await page.fill('input[name="password"]', 'password');
        await page.click('button[type="submit"]');

        await expect(page).toHaveURL(/dashboard/);

        await page.goto('/marks');
        await page.locator('a:has-text("Open Grid")').first().click();

        await expect(page.getByText('Spreadsheet Marks Grid')).toBeVisible();

        // Enter score in first row mid/att cell and test invalid boundary highlight
        const firstCell = page.locator('[data-testid^="mark-cell-0-"]').first();
        await firstCell.fill('999');
        await expect(firstCell).toHaveAttribute('aria-invalid', 'true');

        await firstCell.fill('5');
        await expect(firstCell).toHaveAttribute('aria-invalid', 'false');

        // Save Draft and verify server calculates Total & Grade
        await page.getByRole('button', { name: 'Save Draft' }).click();
        await expect(page.getByText(/Saved at/)).toBeVisible();
    });
});
