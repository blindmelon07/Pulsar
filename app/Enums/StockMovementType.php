<?php

namespace App\Enums;

/**
 * Every reason stock can move. Later modules (purchasing, sales, transfers, counts) post with their own type.
 */
enum StockMovementType: string
{
    case OpeningBalance = 'opening_balance';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case PurchaseReceipt = 'purchase_receipt';
    case Sale = 'sale';
    case SaleReturn = 'sale_return';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case CountVariance = 'count_variance';

    public function label(): string
    {
        return match ($this) {
            self::OpeningBalance => 'Opening balance',
            self::AdjustmentIn => 'Adjustment (in)',
            self::AdjustmentOut => 'Adjustment (out)',
            self::PurchaseReceipt => 'Purchase receipt',
            self::Sale => 'Sale',
            self::SaleReturn => 'Sale return',
            self::TransferOut => 'Transfer out',
            self::TransferIn => 'Transfer in',
            self::CountVariance => 'Count variance',
        };
    }

    /**
     * Whether the movement adds stock; null when either direction is allowed.
     */
    public function isInbound(): ?bool
    {
        return match ($this) {
            self::OpeningBalance, self::AdjustmentIn, self::PurchaseReceipt, self::SaleReturn, self::TransferIn => true,
            self::AdjustmentOut, self::Sale, self::TransferOut => false,
            self::CountVariance => null,
        };
    }

    /**
     * Types a user may pick when adjusting stock by hand.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function manualOptions(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            [self::OpeningBalance, self::AdjustmentIn, self::AdjustmentOut],
        );
    }
}
