<?php

namespace App\Actions;

use InvalidArgumentException;

class InvestmentDisbursementLimits
{
    /**
     * The funding workflow supplies reconciled amounts. Restrictions and other
     * commitments must be disjoint. Booked project commitments count toward
     * both project exposure and budget usage when applicable.
     *
     * @return array{budget_room: int, liquid_room: int, concentration_room: int, maximum: int}
     */
    public function calculate(
        int $approvedBudgetPaisa,
        int $usedBudgetPaisa,
        int $eligibleLiquidPaisa,
        int $restrictedPaisa,
        int $otherCommittedPaisa,
        int $liquidityReservePaisa,
        int $approvedConcentrationBasePaisa,
        int $projectExposurePaisa,
        int $concentrationBasisPoints,
    ): array {
        if (min(
            $approvedBudgetPaisa,
            $usedBudgetPaisa,
            $eligibleLiquidPaisa,
            $restrictedPaisa,
            $otherCommittedPaisa,
            $liquidityReservePaisa,
            $approvedConcentrationBasePaisa,
            $projectExposurePaisa,
        ) < 0 || $concentrationBasisPoints < 0 || $concentrationBasisPoints > 10_000) {
            throw new InvalidArgumentException('Funding amounts and concentration limits must be nonnegative and within range.');
        }

        $budgetRoom = max(0, $approvedBudgetPaisa - $usedBudgetPaisa);
        $liquidRoom = max(0, $eligibleLiquidPaisa - $restrictedPaisa);
        $liquidRoom = max(0, $liquidRoom - $otherCommittedPaisa);
        $liquidRoom = max(0, $liquidRoom - $liquidityReservePaisa);

        // Divide before multiplying so even the largest integer paisa balance stays exact.
        $exposureCap = intdiv($approvedConcentrationBasePaisa, 10_000) * $concentrationBasisPoints
            + intdiv(($approvedConcentrationBasePaisa % 10_000) * $concentrationBasisPoints, 10_000);
        $concentrationRoom = max(0, $exposureCap - $projectExposurePaisa);

        return [
            'budget_room' => $budgetRoom,
            'liquid_room' => $liquidRoom,
            'concentration_room' => $concentrationRoom,
            'maximum' => min($budgetRoom, $liquidRoom, $concentrationRoom),
        ];
    }
}
