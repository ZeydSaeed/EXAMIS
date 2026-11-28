import { execFileSync } from 'node:child_process';
import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { e2eEnv, staffURL, studentsURL } from '../../playwright.config';

export const BIRTH_DATE = '2006-03-15';

export const STAFF_PASSWORD = 'password';

/** Runs an artisan command on the test database and returns its output. */
export function artisan(...args: string[]): string {
    return execFileSync('php', ['artisan', ...args, '--no-ansi'], {
        env: { ...process.env, ...e2eEnv },
        encoding: 'utf8',
    });
}

export function invitationLinkFrom(output: string): string {
    const link = output.match(/http\S+\/staff\/invitation#\S+/)?.[0];

    if (link === undefined) {
        throw new Error('The command printed no invitation link.');
    }

    return link;
}

export async function staffPassword(
    page: Page,
    email: string,
    password = STAFF_PASSWORD,
): Promise<void> {
    await page.goto(`${staffURL}/staff/login`);
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.getByTestId('login-button').click();
}

/** Signs in a seeded staff account. */
export async function staffLogin(
    page: Page,
    username: 'admin' | 'supervisor' | 'reviewer' | 'auditor',
): Promise<void> {
    await staffPassword(page, `${username}@examis.test`);
    await expect(page).toHaveURL(/\/admin\/home/);
}

/** Fills one student's details on the data entry page. */
export async function fillStudentEntry(page: Page): Promise<void> {
    await page.getByTestId('branch-select').selectOption({ index: 1 });
    await page.getByTestId('specialization-select').selectOption({ index: 1 });

    await page.locator('#student_name').fill('سارة');
    await page.locator('#father_name').fill('علي');
    await page.locator('#grandfather_name').fill('حسين');
    await page.locator('#great_grandfather_name').fill('كاظم');
    await page.locator('#mother_first_name').fill('زينب');
    await page.locator('#mother_father_name').fill('كاظم');
    await page.locator('#mother_grandfather_name').fill('جواد');
    const [year, month, day] = BIRTH_DATE.split('-');
    await page.locator('#birth_date').selectOption(day);
    await page.locator('#birth_date_month').selectOption(month);
    await page.locator('#birth_date_year').selectOption(year);
    await page.locator('select#birth_place_code').selectOption({ index: 1 });
    await page.locator('#gender').selectOption('female');

    await page.locator('#district').fill('حي الحسين');
    await page.locator('#mahalla').fill('630');
    await page.locator('#alley').fill('44');
    await page.locator('#house_number').fill('164');
    await page.locator('#phone').fill('07701234567');
}

/**
 * Enters a student on the data entry page and saves, which submits the
 * application. Returns the student number, which staff scan or type to open
 * the application.
 */
export async function submitApplication(page: Page): Promise<string> {
    await page.goto(`${studentsURL}/apply/specialization`);
    await fillStudentEntry(page);
    await page.getByTestId('entry-save').click();

    const studentNumber = page.getByTestId('saved-student-number');
    await expect(studentNumber).toBeVisible({ timeout: 30_000 });

    return (await studentNumber.textContent())?.trim() ?? '';
}
