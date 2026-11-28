<?php

namespace App\Services\Applications;

use App\Enums\ReferenceType;
use App\Models\ExamPeriod;
use App\Services\ReferenceData;

/**
 * The period students apply to now and the branches and specializations it
 * accepts, for the student data entry page and its validation.
 */
class OpenPeriodChoices
{
    public function __construct(private ReferenceData $referenceData) {}

    /**
     * The period students apply to now: the open one closing soonest.
     */
    public function period(): ?ExamPeriod
    {
        return ExamPeriod::query()->acceptingApplications()->orderBy('closes_at')->first();
    }

    /**
     * Active branches eligible in the period, each with its eligible
     * specializations, in the authority's order.
     *
     * @return list<array{code: string, name: string, specializations: list<array{code: string, name: string}>}>
     */
    public function branches(ExamPeriod $period): array
    {
        $english = app()->getLocale() === 'en';
        $eligibleBranches = $period->eligible_branch_codes;
        $eligibleCategories = $period->eligible_category_codes;
        $branches = [];

        foreach ($this->referenceData->items(ReferenceType::Branch) as $branch) {
            if ($eligibleBranches !== null && ! in_array($branch['code'], $eligibleBranches, true)) {
                continue;
            }

            $specializations = [];

            foreach ($this->referenceData->items(ReferenceType::Category) as $category) {
                if ($category['parent_code'] !== $branch['code']
                    || ($eligibleCategories !== null && ! in_array($category['code'], $eligibleCategories, true))) {
                    continue;
                }

                $specializations[] = [
                    'code' => $category['code'],
                    'name' => $english ? $category['name_en'] : $category['name_ar'],
                ];
            }

            if ($specializations !== []) {
                $branches[] = [
                    'code' => $branch['code'],
                    'name' => $english ? $branch['name_en'] : $branch['name_ar'],
                    'specializations' => $specializations,
                ];
            }
        }

        return $branches;
    }

    /**
     * @param  list<array{code: string, specializations: list<array{code: string}>}>  $branches
     * @return list<string>
     */
    public function categoryCodesOf(array $branches, string $branchCode): array
    {
        foreach ($branches as $branch) {
            if ($branch['code'] === $branchCode) {
                return array_column($branch['specializations'], 'code');
            }
        }

        return [];
    }
}
