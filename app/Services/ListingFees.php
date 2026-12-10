<?php

namespace App\Services;

use App\Jobs\SendSms;
use App\Models\ListingPayment;
use App\Models\ListingPeriod;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Monthly listing fees for tailors' ready-made products (the owner's request,
 * 2026-12-10): LISTING_FEE lari (default ₾5) per product per month, paid in
 * advance. A product is on sale only while its paid month runs
 * (Product::onSale); the first month is paid when it is uploaded, so each
 * product's months run from its own date (its first payment, normally the day
 * it was uploaded), on the same day each month. A product that lapsed starts
 * a new month on the day it is paid again, so no tailor pays for days a
 * product was not on sale.
 *
 * Built switched off (LISTING_FEES_ON): the tailor agreement must include the
 * fee, and /partners must stop saying joining is free, before it is turned on.
 * While off, nothing here is shown, charged or sent, and every product is on
 * sale as before.
 */
class ListingFees
{
    /** Days before a month ends that it counts as due, can be renewed, and is reminded of. */
    public const RENEW_WITHIN_DAYS = 3;

    public const REMINDER_SMS = 'Kere: პროდუქტის თვე იწურება — kereforyou.com/tailor-dashboard';

    public const LAPSED_SMS = 'Kere: პროდუქტი გაყიდვიდან მოიხსნა — kereforyou.com/tailor-dashboard';

    public static function enabled(): bool
    {
        return (bool) config('app.listing_fees_on');
    }

    public static function fee(): int
    {
        return (int) config('app.listing_fee');
    }

    /**
     * Where a product stands: 'unpaid' (never paid, so not on sale), 'active'
     * (on sale, nothing due yet), 'due_soon' (on sale, its month ends within
     * RENEW_WITHIN_DAYS) or 'lapsed' (its month ran out, so off sale).
     */
    public static function state(Product $product, ?Carbon $now = null): string
    {
        $now ??= now();
        $until = $product->listed_until;

        return match (true) {
            $until === null => 'unpaid',
            $until->lte($now) => 'lapsed',
            $until->lte($now->copy()->addDays(self::RENEW_WITHIN_DAYS)) => 'due_soon',
            default => 'active',
        };
    }

    /** Whether a product can be paid for now: anything but a month that still has a while to run. */
    public static function isDue(Product $product): bool
    {
        return self::state($product) !== 'active';
    }

    /**
     * The month a payment buys, and the day of the month its months end on.
     *
     * While the current month still runs, the next follows straight on and
     * keeps the product's day: a product first paid on the 31st ends on the
     * 28th in February and on the 31st again in March, rather than drifting to
     * the 28th for good. Otherwise (a first payment, or after a lapse) it
     * starts now, and today becomes its day.
     *
     * @return array{0: Carbon, 1: Carbon, 2: int} start, end, day of the month
     */
    public static function nextPeriod(Product $product, ?Carbon $now = null): array
    {
        $now ??= now();

        if ($product->listed_until && $product->listed_until->gt($now)) {
            $start = $product->listed_until->copy();
            $day = $product->listing_anchor_day ?: $start->day;
            $end = $start->copy()->addMonthNoOverflow();
            $end->day(min($day, $end->daysInMonth));

            return [$start, $end, $day];
        }

        $start = $now->copy();

        return [$start, $start->copy()->addMonthNoOverflow(), $start->day];
    }

    /** The tailor's products with their state, newest first. */
    public static function productsFor(User $tailor): Collection
    {
        return Product::where('tailor_id', $tailor->id)->latest()->get();
    }

    /**
     * Start one card payment for the given products' next month. Every product
     * must be the tailor's and due. Returns [payment, checkout URL], or null
     * when the gateway would not start it.
     *
     * @param  array<int>  $productIds
     * @return array{0: ListingPayment, 1: string}|null
     */
    public function startCheckout(User $tailor, array $productIds, ?string $lang, FlittService $flitt): ?array
    {
        $amount = count($productIds) * self::fee();
        $payment = ListingPayment::create([
            'tailor_id' => $tailor->id,
            'number' => 'LST-'.Str::upper(Str::random(8)),
            'product_ids' => array_values($productIds),
            'amount' => $amount,
            'status' => 'pending',
        ]);

        $reference = $payment->number.'_'.Str::lower(Str::random(8));
        $token = $flitt->requestToken(
            $reference,
            $flitt->toMinor($amount),
            'Kere listing fees '.$payment->number,
            '/checkout/complete?listing='.$payment->number,
            $lang,
        );

        if ($token === null) {
            $payment->delete();

            return null;
        }

        $payment->update(['reference' => $reference]);

        return [$payment, $flitt->checkoutUrl($token)];
    }

    /**
     * Credit an approved payment, once: each product gets its next month,
     * worked out now rather than when the checkout started, so a payment that
     * lands late still buys a full month. The callback and the return page's
     * poll can both report it; only the first to flip it from pending counts.
     */
    public function settle(ListingPayment $payment, array $flitt): bool
    {
        $amountMinor = (int) ($flitt['amount'] ?? 0);
        $currency = strtoupper((string) ($flitt['currency'] ?? ''));

        if ($amountMinor !== (int) round($payment->amount * 100) || $currency !== 'GEL') {
            Log::error("Listing payment {$payment->number}: amount {$amountMinor} {$currency} does not match ₾{$payment->amount} — not credited, needs review.");

            return false;
        }

        return DB::transaction(function () use ($payment, $flitt) {
            $claimed = ListingPayment::whereKey($payment->id)->where('status', 'pending')->update([
                'status' => 'paid',
                'paid_at' => now(),
                'gateway_payment_id' => isset($flitt['payment_id']) ? (string) $flitt['payment_id'] : null,
            ]);

            if ($claimed === 0) {
                return false;
            }

            // Each product's share of what was actually paid, whatever the fee is today.
            $perProduct = round($payment->amount / max(1, count($payment->product_ids)), 2);
            $products = Product::whereIn('id', $payment->product_ids)->where('tailor_id', $payment->tailor_id)->lockForUpdate()->get();

            foreach ($products as $product) {
                [$start, $end, $day] = self::nextPeriod($product);
                $product->forceFill(['listed_until' => $end, 'listing_anchor_day' => $day])->save();
                ListingPeriod::create([
                    'listing_payment_id' => $payment->id,
                    'product_id' => $product->id,
                    'tailor_id' => $payment->tailor_id,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'amount' => $perProduct,
                ]);
            }

            $missing = array_diff($payment->product_ids, $products->pluck('id')->all());
            if ($missing !== []) {
                Log::error("Listing payment {$payment->number}: products ".implode(', ', $missing).' were deleted before it was paid — refund their share.');
            }

            return true;
        });
    }

    /**
     * The daily sweep: one SMS per tailor whose products' months end within
     * RENEW_WITHIN_DAYS, and one per tailor whose products just left the shop
     * unpaid. Each month is told about once. Does nothing while fees are off.
     *
     * @return array{reminded: int, lapsed: int} tailors texted
     */
    public function remind(): array
    {
        if (! self::enabled()) {
            return ['reminded' => 0, 'lapsed' => 0];
        }

        $now = now();
        $endingSoon = Product::whereHas('tailor', fn ($t) => $t->ableToTakeWork())
            ->where('listed_until', '>', $now)
            ->where('listed_until', '<=', $now->copy()->addDays(self::RENEW_WITHIN_DAYS))
            ->where(fn ($q) => $q->whereNull('listing_reminded_for')->orWhereColumn('listing_reminded_for', '<>', 'listed_until'))
            ->get();

        $lapsed = Product::whereHas('tailor', fn ($t) => $t->ableToTakeWork())
            ->where('listed_until', '<=', $now)
            ->where(fn ($q) => $q->whereNull('listing_lapse_told_for')->orWhereColumn('listing_lapse_told_for', '<>', 'listed_until'))
            ->get();

        // One Georgian SMS segment each (70 characters), whatever the number of products.
        $reminded = $this->text($endingSoon, 'listing_reminded_for', self::REMINDER_SMS);
        $told = $this->text($lapsed, 'listing_lapse_told_for', self::LAPSED_SMS);

        return ['reminded' => $reminded, 'lapsed' => $told];
    }

    /** Text each tailor once about their products, and mark each product's month as told. */
    private function text(Collection $products, string $toldColumn, string $message): int
    {
        $tailors = User::whereIn('id', $products->pluck('tailor_id')->unique())->get()->keyBy('id');
        $texted = 0;

        foreach ($products->groupBy('tailor_id') as $tailorId => $theirs) {
            $tailor = $tailors->get($tailorId);
            if ($tailor?->phone) {
                SendSms::dispatch($tailor->phone, $message);
                $texted++;
            }
            foreach ($theirs as $product) {
                $product->forceFill([$toldColumn => $product->listed_until])->save();
            }
        }

        return $texted;
    }
}
