import { expect, test } from '@playwright/test';
import { fillStudentEntry } from './helpers';

test.describe('student data entry', () => {
    test('the start page opens the data entry page directly', async ({
        page,
    }) => {
        await page.goto('/');
        await page.getByTestId('start-login').click();

        await expect(page).toHaveURL(/\/apply\/specialization$/);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(page.getByTestId('branch-select')).toBeVisible();
        await expect(page.locator('#student_name')).toBeVisible();
        await expect(page.locator('#phone')).toBeEditable();
    });

    test('saves a student, then keeps the branch and specialization for the next one', async ({
        page,
    }) => {
        test.setTimeout(60_000);

        await page.goto('/apply/specialization');
        await fillStudentEntry(page);
        const branch = await page.getByTestId('branch-select').inputValue();
        const specialization = await page
            .getByTestId('specialization-select')
            .inputValue();

        await page.getByTestId('entry-save').click();

        await expect(page.getByTestId('entry-saved')).toContainText(
            'سارة علي حسين كاظم',
        );
        await expect(page.getByTestId('saved-reference')).not.toBeEmpty();
        await expect(page.getByTestId('saved-student-number')).not.toBeEmpty();

        // The next student starts from empty fields and the same choice.
        await expect(page.locator('#student_name')).toHaveValue('');
        await expect(page.locator('#phone')).toHaveValue('');
        await expect(page.getByTestId('branch-select')).toHaveValue(branch);
        await expect(page.getByTestId('specialization-select')).toHaveValue(
            specialization,
        );

        // The choice also survives a reload.
        await page.reload();
        await expect(page.getByTestId('branch-select')).toHaveValue(branch);
    });

    test('names the missing fields instead of saving', async ({ page }) => {
        await page.goto('/apply/specialization');
        await page.getByTestId('entry-save').click();

        await expect(
            page.getByText('يرجى إكمال الحقول المؤشرة أو تصحيحها.'),
        ).toBeVisible();
        await expect(page.locator('#phone')).toHaveAttribute(
            'aria-invalid',
            'true',
        );
        await expect(page.getByTestId('entry-saved')).toHaveCount(0);
    });
});
