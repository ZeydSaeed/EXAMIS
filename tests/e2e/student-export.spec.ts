import { expect, test } from '@playwright/test';
import { staffURL } from '../../playwright.config';
import { staffLogin, submitApplication } from './helpers';

test('a supervisor exports student information to Excel', async ({
    browser,
    page,
}) => {
    test.setTimeout(180_000);

    await submitApplication(page);

    const staffPage = await (await browser.newContext()).newPage();
    await staffLogin(staffPage, 'supervisor');
    await staffPage.goto(`${staffURL}/admin/reports`);

    await staffPage.getByRole('link', { name: 'تصدير إلى إكسل' }).click();
    await expect(
        staffPage.getByRole('columnheader', { name: 'الاسم الرباعي' }),
    ).toBeVisible();
    // Earlier specs send applications with the same answers.
    await expect(
        staffPage.getByRole('cell', { name: /جواد/ }).first(),
    ).toBeVisible();

    // A range with no applications empties the list, and can still be left.
    await staffPage.getByLabel('من تاريخ').fill('2000-01-01');
    await staffPage.getByLabel('إلى تاريخ').fill('2000-01-31');
    await expect(staffPage.getByText('عدد الطلاب: 0')).toBeVisible();
    await staffPage.getByLabel('من تاريخ').fill('');
    await staffPage.getByLabel('إلى تاريخ').fill('');

    // The status filter, final acceptance first, narrows the list, and the
    // export takes it along.
    const status = staffPage.getByLabel('الحالة');
    await expect(status.locator('option').nth(1)).toHaveText(
        'تم دفع الرسوم (القبول النهائي)',
    );
    await status.selectOption('accepted');
    await expect(staffPage).toHaveURL(/status=accepted/);
    await expect(staffPage.getByTestId('export')).toHaveText('تصدير إلى إكسل');
    await expect(staffPage.getByTestId('export')).toHaveAttribute(
        'href',
        /status=accepted/,
    );

    // So does the specialization filter, offered from the applications sent.
    const specialization = staffPage.getByLabel('الاختصاص');
    const code = await specialization
        .locator('option')
        .nth(1)
        .getAttribute('value');
    await specialization.selectOption(code ?? '');
    await expect(staffPage).toHaveURL(/category=/);
    await expect(staffPage.getByTestId('export')).toHaveAttribute(
        'href',
        /status=accepted.*category=|category=.*status=accepted/,
    );

    const download = staffPage.waitForEvent('download');
    await staffPage.getByTestId('export').click();

    expect((await download).suggestedFilename()).toMatch(/^students-.*\.xlsx$/);
});
