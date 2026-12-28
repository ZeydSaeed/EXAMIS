<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\ReferenceType;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ExamPeriod;
use App\Services\Audit\AuditLogger;
use App\Services\ReferenceData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The student information staff keep in Excel. The page and the file show the
 * same columns and the same filters (status, specialization, dates sent), so
 * the file holds exactly the students the list shows; the page adds the
 * status, the file a title row above the table. Contains personal data, so both are limited to `applications.view_all`
 * (routes/staff.php) and each download is audited.
 */
class StudentExportController extends Controller
{
    private const PER_PAGE = 25;

    /**
     * Timestamps are stored in UTC; staff pick dates as they read them in Iraq.
     */
    private const LOCAL_TIMEZONE = 'Asia/Baghdad';

    /**
     * The statuses staff filter this list by, in the order the filter offers
     * them: the outcomes they export for, final acceptance first, then the
     * applications still under review (sent, or opened by a reviewer).
     *
     * @var list<ApplicationStatus>
     */
    private const FILTER_STATUSES = [
        ApplicationStatus::FeesPaid,
        ApplicationStatus::Accepted,
        ApplicationStatus::Rejected,
        ApplicationStatus::RequiresCorrection,
        ApplicationStatus::UnderReview,
    ];

    /**
     * The header row's fill, the amber of the lists staff print.
     */
    private const HEADER_FILL = 'FFC000';

    /**
     * Column widths in the workbook: the serial, then one per entry of
     * columns(); a column past the list keeps the last width.
     *
     * @var list<int>
     */
    private const COLUMN_WIDTHS = [6, 32, 26, 13, 14, 8, 28, 14, 18, 12, 12, 12, 15, 30, 14];

    public function index(Request $request, ReferenceData $referenceData): Response
    {
        $filters = $request->validate([
            ...$this->rules(),
            'per_page' => ['nullable', 'integer', 'between:5,100'],
        ], [], $this->attributes());

        $students = $this->query($request, $filters)
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? self::PER_PAGE))
            ->withQueryString()
            ->through(fn (Application $application): array => [
                'uuid' => $application->uuid,
                'cells' => [...$this->cells($application, $referenceData), $this->statusLabel($application->status)],
            ]);

        return Inertia::render('admin/student-export/index', [
            'columns' => [...$this->columns(), __('ui.student_export.status')],
            'students' => $students,
            'filters' => $filters,
            'statuses' => array_map(
                fn (ApplicationStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
                self::FILTER_STATUSES,
            ),
            'specializations' => Application::query()
                ->visibleToStaff($request->user())
                ->whereNotNull('category_code')
                ->distinct()
                ->pluck('category_code')
                ->map(fn (string $code): array => ['value' => $code, 'label' => (string) $referenceData->name(ReferenceType::Category, $code)])
                ->sortBy('label')
                ->values(),
            'defaultTitle' => $this->defaultTitle(),
        ]);
    }

    /**
     * Streams the workbook with lazy, chunked reads so memory stays flat for
     * any number of students.
     */
    public function download(Request $request, AuditLogger $audit, ReferenceData $referenceData): StreamedResponse
    {
        $validated = $request->validate([
            ...$this->rules(),
            'title' => ['nullable', 'string', 'max:200'],
        ], [], $this->attributes());

        $title = trim((string) ($validated['title'] ?? '')) ?: $this->defaultTitle();
        $filters = array_diff_key($validated, ['title' => true]);

        $audit->record('students.exported', null, ['filters' => $filters]);

        return response()->streamDownload(function () use ($request, $filters, $referenceData, $title): void {
            $headers = [__('ui.admin.serial'), ...$this->columns()];
            $lastColumn = count($headers) - 1;

            $options = new Options;
            $options->mergeCells(0, 1, $lastColumn, 1);

            foreach ($headers as $index => $header) {
                $options->setColumnWidth(self::COLUMN_WIDTHS[$index] ?? self::COLUMN_WIDTHS[count(self::COLUMN_WIDTHS) - 1], $index + 1);
            }

            $writer = new Writer($options);
            $writer->openToFile('php://output');

            $sheet = $writer->getCurrentSheet();
            $sheet->setName(__('ui.student_export.sheet'));
            $sheet->setSheetView((new SheetView)->withFreezeRow(3)->withRightToLeft(app()->getLocale() !== 'en'));

            $writer->addRow($this->row([$title, ...array_fill(0, $lastColumn, '')], new Style(
                fontBold: true,
                fontSize: 14,
                cellAlignment: CellAlignment::CENTER,
                cellVerticalAlignment: CellVerticalAlignment::CENTER,
            ))->withHeight(36));

            $writer->addRow($this->row($headers, $this->cellStyle()
                ->withFontBold(true)
                ->withBackgroundColor(self::HEADER_FILL))->withHeight(28));

            $serial = 0;
            $style = $this->cellStyle();

            $this->query($request, $filters)
                ->lazyById(500)
                ->each(function (Application $application) use ($writer, $referenceData, $style, &$serial): void {
                    $writer->addRow($this->row([(string) ++$serial, ...$this->cells($application, $referenceData)], $style)->withHeight(22));
                });

            $writer->close();
        }, 'students-'.now(self::LOCAL_TIMEZONE)->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_map(fn (ApplicationStatus $status): string => $status->value, self::FILTER_STATUSES))],
            'category' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'from' => __('ui.student_export.from'),
            'to' => __('ui.student_export.to'),
            'status' => __('ui.student_export.status'),
            'category' => __('ui.fields.category'),
            'title' => __('ui.student_export.title'),
        ];
    }

    /**
     * Whole days at both ends, so a range of one day covers that day.
     *
     * @param  array{from?: string|null, to?: string|null, status?: string|null, category?: string|null}  $filters
     * @return Builder<Application>
     */
    private function query(Request $request, array $filters): Builder
    {
        return Application::query()
            ->visibleToStaff($request->user())
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->whereIn('status', ApplicationStatus::from($status)->shownFrom()))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category_code', $category))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where(
                'submitted_at', '>=', CarbonImmutable::parse($from, self::LOCAL_TIMEZONE)->utc(),
            ))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where(
                'submitted_at', '<', CarbonImmutable::parse($to, self::LOCAL_TIMEZONE)->addDay()->utc(),
            ));
    }

    /**
     * The workbook's columns after the serial, as the printed lists order
     * them: who the student is first, then where they live and studied.
     *
     * @return list<string>
     */
    private function columns(): array
    {
        return array_map(__(...), [
            'ui.student_export.full_name',
            'ui.student_export.mother_name',
            'ui.fields.birth_date',
            'ui.fields.birth_place',
            'ui.fields.gender',
            'ui.fields.category',
            'ui.fields.branch',
            'ui.fields.district',
            'ui.fields.mahalla',
            'ui.fields.alley',
            'ui.fields.house_number',
            'ui.student_export.mobile',
            'ui.fields.school_name',
            'ui.fields.school_governorate',
        ]);
    }

    /**
     * One value per entry of columns().
     *
     * @return list<string|null>
     */
    private function cells(Application $application, ReferenceData $referenceData): array
    {
        return [
            $application->full_name_ar,
            $application->mother_name_ar,
            $application->birth_date?->format('Y-m-d'),
            $application->birthPlace(),
            $application->gender?->label(),
            $referenceData->name(ReferenceType::Category, $application->category_code),
            $referenceData->name(ReferenceType::Branch, $application->branch_code),
            $application->district,
            $application->mahalla,
            $application->alley,
            $application->house_number,
            $application->phone,
            $application->school_name,
            $application->schoolGovernorate(),
        ];
    }

    /**
     * The title the file carries unless staff type another, for the academic
     * year of the latest exam period.
     */
    private function defaultTitle(): string
    {
        $year = ExamPeriod::query()->latest('opens_at')->value('academic_year');

        if ($year === null) {
            $now = now(self::LOCAL_TIMEZONE);
            $year = $now->year.'-'.($now->year + 1);
        }

        return __('ui.student_export.default_title', ['year' => $year]);
    }

    /**
     * Thin black borders, centred, as in the printed lists.
     */
    private function cellStyle(): Style
    {
        $border = new Border(...array_map(
            fn (BorderName $name): BorderPart => new BorderPart($name, Color::BLACK, BorderWidth::THIN),
            [BorderName::TOP, BorderName::RIGHT, BorderName::BOTTOM, BorderName::LEFT],
        ));

        return new Style(
            cellAlignment: CellAlignment::CENTER,
            cellVerticalAlignment: CellVerticalAlignment::CENTER,
            border: $border,
        );
    }

    /**
     * The status as this list names it. Unlike the other staff screens, an
     * application nobody has opened yet is kept apart from one a reviewer has
     * started.
     */
    private function statusLabel(ApplicationStatus $status): string
    {
        return match ($status) {
            ApplicationStatus::Submitted, ApplicationStatus::Resubmitted => __('ui.student_export.statuses.pending'),
            ApplicationStatus::UnderReview => __('ui.student_export.statuses.under_review'),
            default => $status->label(),
        };
    }

    /**
     * Every cell is written as text: students type these values, so one that
     * starts with "=" must not become a formula, and a mobile number keeps its
     * leading zero.
     *
     * @param  list<string|null>  $values
     */
    private function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn (?string $value): StringCell => new StringCell((string) $value, $style), $values));
    }
}
