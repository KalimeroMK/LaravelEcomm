<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Order\Models\Order;

/**
 * @property int $id
 * @property string $uuid
 * @property int $order_id
 * @property string $account
 * @property string $amount_raw
 * @property string|null $block_hash
 * @property Carbon $expires_at
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 * @property-read Order $order
 */
class NanoPayment extends Model
{
    use HasUuids;

    /** 1 XNO = 10^30 raw. */
    public const int RAW_DECIMALS = 30;

    protected $fillable = ['order_id', 'account', 'amount_raw', 'block_hash', 'expires_at', 'paid_at'];

    protected $casts = [
        'order_id' => 'int',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public static function isConfigured(): bool
    {
        return filled(config('nano.account')) && filled(config('nano.rpc_url'));
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function amountXno(): string
    {
        return (string) BigDecimal::ofUnscaledValue($this->amount_raw, self::RAW_DECIMALS)->toScale(6);
    }

    public function uri(): string
    {
        return "nano:{$this->account}?amount={$this->amount_raw}";
    }
}
