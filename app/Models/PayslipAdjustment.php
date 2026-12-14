<?php

namespace App\Models;

use App\Enums\PayslipAdjustmentKind;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A manual line on a payslip: an allowance or bonus (earning), or a cash advance or loan payment (deduction).
 * Non-taxable earnings (de minimis benefits) are left out of the withholding tax base. Deductions come off after tax.
 *
 * @property int $id
 * @property int $payslip_id
 * @property PayslipAdjustmentKind $kind
 * @property string $description
 * @property string $amount
 * @property bool $is_taxable
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['payslip_id', 'kind', 'description', 'amount', 'is_taxable'])]
class PayslipAdjustment extends Model
{
    use Auditable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PayslipAdjustmentKind::class,
            'amount' => 'decimal:2',
            'is_taxable' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Payslip, $this>
     */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }
}
