<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ListingPayment;
use App\Models\Product;
use App\Services\FlittService;
use App\Services\ListingFees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A tailor's listing fees (App\Services\ListingFees): what each product owes,
 * paying for the products due in one card payment, and confirming it on the
 * way back from Flitt. While fees are off, the list says so and nothing can
 * be paid.
 */
class ListingFeeController extends Controller
{
    public function __construct(private ListingFees $fees, private FlittService $flitt) {}

    // GET /api/tailor/listing-fees
    public function index(Request $request): JsonResponse
    {
        if (! ListingFees::enabled()) {
            return response()->json(['enabled' => false]);
        }

        $products = ListingFees::productsFor($request->user())->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'image' => $p->images[0] ?? null,
            'listed_until' => $p->listed_until?->toISOString(),
            'state' => ListingFees::state($p),
        ]);

        return response()->json([
            'enabled' => true,
            'fee' => ListingFees::fee(),
            'renew_within_days' => ListingFees::RENEW_WITHIN_DAYS,
            'products' => $products->values(),
        ]);
    }

    // POST /api/tailor/listing-fees/checkout {product_ids?, lang?}
    public function checkout(Request $request): JsonResponse
    {
        if (! ListingFees::enabled()) {
            return response()->json(['message' => 'Listing fees are not in use.', 'code' => 'listing_fees_off'], 409);
        }

        $data = $request->validate([
            'product_ids' => 'sometimes|array|max:200',
            'product_ids.*' => 'integer',
            'lang' => 'nullable|string',
        ]);

        // Every product that is due, unless the tailor picked some of them.
        $due = ListingFees::productsFor($request->user())->filter(fn (Product $p) => ListingFees::isDue($p));
        if (isset($data['product_ids'])) {
            $picked = array_map('intval', $data['product_ids']);
            if (array_diff($picked, $due->pluck('id')->all()) !== []) {
                return response()->json(['message' => 'Some of these products are not yours or not due.', 'code' => 'listing_not_due'], 422);
            }
            $due = $due->whereIn('id', $picked);
        }

        if ($due->isEmpty()) {
            return response()->json(['message' => 'Nothing is due.', 'code' => 'listing_nothing_due'], 422);
        }

        $started = $this->fees->startCheckout($request->user(), $due->pluck('id')->all(), $data['lang'] ?? null, $this->flitt);
        if ($started === null) {
            return response()->json(['message' => 'The payment could not be started.', 'code' => 'payment_start_failed'], 502);
        }

        [$payment, $url] = $started;

        return response()->json([
            'number' => $payment->number,
            'amount' => $payment->amount,
            'products' => count($payment->product_ids),
            'checkout_url' => $url,
        ]);
    }

    // POST /api/tailor/listing-fees/{number}/verify — the return page's check
    public function verify(Request $request, string $number): JsonResponse
    {
        $payment = ListingPayment::where('number', $number)->where('tailor_id', $request->user()->id)->firstOrFail();

        if ($payment->status === 'pending' && $payment->reference) {
            $status = $this->flitt->fetchOrderStatus($payment->reference);
            if (($status['order_status'] ?? null) === 'approved') {
                $this->fees->settle($payment, $status);
            }
            $payment->refresh();
        }

        return response()->json([
            'settled' => $payment->status === 'paid',
            'amount' => $payment->amount,
            'products' => count($payment->product_ids),
        ]);
    }
}
