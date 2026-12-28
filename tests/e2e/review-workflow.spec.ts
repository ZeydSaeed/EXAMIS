import { expect, test } from '@playwright/test';
import { staffURL } from '../../playwright.config';
import { staffLogin, submitApplication } from './helpers';

test('a supervisor reviews a student application and accepts it', async ({
    browser,
    page,
}) => {
    test.setTimeout(180_000);

    const studentNumber = await submitApplication(page);

    const staffPage = await (await browser.newContext()).newPage();
    await staffLogin(staffPage, 'supervisor');
    await staffPage.goto(`${staffURL}/admin/applications?q=${studentNumber}`);

    await staffPage.getByTestId('transition-under_review').click();
    await staffPage.getByTestId('confirm-action').click();
    await expect(
        staffPage.getByTestId('transition-requires_correction'),
    ).toBeVisible();

    // A correction needs a reason.
    await staffPage.getByTestId('transition-requires_correction').click();
    await staffPage.getByTestId('confirm-action').click();
    await expect(
        staffPage.getByText('يجب كتابة السبب لهذا الإجراء.'),
    ).toBeVisible();
    await staffPage.keyboard.press('Escape');

    await staffPage.getByTestId('transition-accepted').click();
    await staffPage.getByTestId('confirm-action').click();
    await expect(staffPage.getByText('مقبول').first()).toBeVisible();
});

test('a reviewer cannot see the decision buttons', async ({
    browser,
    page,
}) => {
    test.setTimeout(180_000);

    const studentNumber = await submitApplication(page);

    const staffPage = await (await browser.newContext()).newPage();
    await staffLogin(staffPage, 'reviewer');
    await staffPage.goto(`${staffURL}/admin/applications?q=${studentNumber}`);
    await staffPage.getByTestId('transition-under_review').click();
    await staffPage.getByTestId('confirm-action').click();

    await expect(
        staffPage.getByTestId('transition-requires_correction'),
    ).toBeVisible();
    await expect(staffPage.getByTestId('transition-accepted')).toHaveCount(0);
});

test('the header arrows move back and forward through page history', async ({
    page,
}) => {
    await staffLogin(page, 'supervisor');
    await page.goto(`${staffURL}/admin`);

    // The dashboard's cards follow the five statuses staff see (no "submitted").
    await page.getByTestId('stat-under_review').click();
    await expect(page).toHaveURL(/\/admin\/applications/);

    await page.getByTestId('history-back').click();
    await expect(page).toHaveURL(/\/admin$/);

    await page.getByTestId('history-forward').click();
    await expect(page).toHaveURL(/\/admin\/applications/);
});

test('the applications list sets a status on the ticked rows', async ({
    browser,
    page,
}) => {
    test.setTimeout(180_000);

    const first = await submitApplication(page);
    const second = await submitApplication(page);

    const context = await browser.newContext({
        viewport: { width: 1600, height: 900 },
    });
    const staffPage = await context.newPage();
    await staffLogin(staffPage, 'supervisor');
    await staffPage.goto(`${staffURL}/admin/applications?per_page=100`);

    const headers = await staffPage.locator('thead th').allTextContents();
    expect(headers.map((header) => header.trim())).toEqual([
        '',
        'ت',
        'رقم الطالب',
        'اسم الطالب الرباعي',
        'الحالة',
        'رقم الموبايل',
        'معاينة',
        'الإجراءات',
    ]);

    // Supervisors may correct the student's details.
    await expect(
        staffPage.getByTestId('edit-application').first(),
    ).toBeVisible();

    // The status is text, and the buttons wait for a ticked row.
    await expect(staffPage.locator('table select')).toHaveCount(0);
    const setStatus = (status: string) =>
        staffPage.getByTestId(`set-status-${status}`).filter({ visible: true });
    await expect(setStatus('accepted')).toBeDisabled();

    // Both rows change at once, with no form in between.
    await staffPage.getByTestId(`select-${first}`).click();
    await staffPage.getByTestId(`select-${second}`).click();
    await setStatus('accepted').click();
    await expect(staffPage.getByTestId(`status-${first}`)).toHaveText('مقبول');
    await expect(staffPage.getByTestId(`status-${second}`)).toHaveText('مقبول');
    await expect(staffPage.getByRole('dialog')).toHaveCount(0);

    // One row only.
    await staffPage.getByTestId(`select-${first}`).click();
    await setStatus('fees_paid').click();
    await expect(staffPage.getByTestId(`status-${first}`)).toHaveText(
        'تم دفع الرسوم (القبول النهائي)',
    );
    await expect(staffPage.getByTestId(`status-${second}`)).toHaveText('مقبول');

    // The header box ticks every row on the page, and clears them again.
    await staffPage.getByTestId('select-all').click();
    await expect(
        staffPage.locator('tbody [role=checkbox][aria-checked=false]'),
    ).toHaveCount(0);
    await staffPage.getByTestId('select-all').click();
    await expect(
        staffPage.locator('tbody [role=checkbox][aria-checked=true]'),
    ).toHaveCount(0);

    // The preview opens the student's form in its own tab.
    const preview = staffPage.getByTestId(`preview-${first}`);
    await expect(preview).toHaveAttribute('target', '_blank');

    const contentType = await preview.evaluate(
        async (link: HTMLAnchorElement) =>
            (await fetch(link.href)).headers.get('content-type'),
    );
    expect(contentType).toContain('application/pdf');
});
