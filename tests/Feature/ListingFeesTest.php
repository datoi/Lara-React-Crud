<?php

use App\Jobs\SendSms;
use App\Models\Category;
use App\Models\ListingPayment;
use App\Models\ListingPeriod;
use App\Models\Product;
use App\Models\User;
use App\Services\FlittService;
use App\Services\ListingFees;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Monthly listing fees for tailors' products (the owner's request, 2026-12-10):
 * ₾5 per product per month, paid in advance, each product's months running
 * from its upload date. Built switched off (LISTING_FEES_ON).
 */
function lfTailor(array $attributes = []): array
{
    $token = Str::random(60);
    $user = User::factory()->create(array_merge([
        'role' => 'tailor', 'approval_status' => 'approved',
        'phone' => '+9955'.random_int(10000000, 99999999), 'api_token' => hash('sha256', $token),
    ], $attributes));

    return [$user, $token];
}

function lfProduct(?User $tailor, array $attributes = []): Product
{
    return Product::create(array_merge([
        'category_id' => Category::firstOrCreate(['slug' => 'shirts'], ['name' => 'Shirts'])->id,
        'tailor_id' => $tailor?->id, 'name' => 'Linen shirt '.Str::random(4), 'slug' => 'linen-'.Str::lower(Str::random(6)),
        'price' => 60, 'stock' => 5, 'colors' => [], 'sizes' => [], 'is_customizable' => false,
    ], $attributes));
}

function lfListedUntil(Product $product, $until): Product
{
    $product->forceFill(['listed_until' => $until])->save();

    return $product->fresh();
}

/** Start a checkout through the API and return the stored payment. */
function lfCheckout(string $token, ?array $productIds = null): ListingPayment
{
    Http::fake(['*/checkout/token' => Http::response(['response' => ['response_status' => 'success', 'token' => 'tok']])]);
    $body = $productIds === null ? [] : ['product_ids' => $productIds];
    $number = test()->withToken($token)->postJson('/api/tailor/listing-fees/checkout', $body)->assertOk()->json('number');

    return ListingPayment::where('number', $number)->firstOrFail();
}

function lfCallback(ListingPayment $payment, ?int $amountMinor = null): void
{
    $payload = [
        'order_id' => $payment->reference, 'order_status' => 'approved',
        'amount' => $amountMinor ?? (int) round($payment->amount * 100), 'currency' => 'GEL', 'payment_id' => '9001',
    ];
    $payload['signature'] = (new FlittService)->signature($payload);
    test()->postJson('/api/payments/flitt/callback', $payload)->assertOk();
}

beforeEach(function () {
    Queue::fake();
    config()->set('services.flitt.merchant_id', '1549901');
    config()->set('services.flitt.secret_key', 'test');
    config()->set('app.listing_fee', 5);
});

// ─── Switched off: nothing changes ─────────────────────────────────────────

it('changes nothing while listing fees are off', function () {
    config()->set('app.listing_fees_on', false);
    [$tailor, $token] = lfTailor();
    $product = lfProduct($tailor);

    $this->getJson("/api/products/{$product->id}")->assertOk()->assertJsonMissingPath('product.listed_until');
    $this->getJson('/api/products')->assertJsonPath('total', 1);
    $this->withToken($token)->getJson('/api/tailor/listing-fees')->assertOk()->assertExactJson(['enabled' => false]);
    $this->withToken($token)->postJson('/api/tailor/listing-fees/checkout')->assertStatus(409)->assertJsonPath('code', 'listing_fees_off');

    lfListedUntil($product, now()->addDay());
    $this->artisan('listings:remind')->assertSuccessful();
    Queue::assertNothingPushed();
    expect(ListingPayment::count())->toBe(0);
});

// ─── Switched on ───────────────────────────────────────────────────────────

it('keeps a new product off sale until its first month is paid, then sells it for a month', function () {
    config()->set('app.listing_fees_on', true);
    [$tailor, $token] = lfTailor();
    $a = lfProduct($tailor);
    $b = lfProduct($tailor);
    $kere = lfProduct(null);

    // Kere's own products need no fee; the tailor's wait for theirs.
    $this->getJson('/api/products')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $kere->id);
    $this->withToken($token)->getJson('/api/tailor/listing-fees')->assertOk()
        ->assertJsonPath('enabled', true)->assertJsonPath('fee', 5)
        ->assertJsonPath('products.0.state', 'unpaid')->assertJsonPath('products.1.state', 'unpaid');

    $payment = lfCheckout($token);
    expect($payment->amount)->toBe(10.0)
        ->and($payment->status)->toBe('pending')
        ->and($payment->reference)->toStartWith($payment->number.'_')
        ->and($payment->product_ids)->toEqualCanonicalizing([$a->id, $b->id]);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/checkout/token') && $r['request']['amount'] === 1000);

    $this->travelTo(now()->startOfSecond());
    lfCallback($payment);

    expect($payment->fresh()->status)->toBe('paid')
        ->and($a->fresh()->listed_until->equalTo(now()->addMonthNoOverflow()))->toBeTrue()
        ->and(ListingPeriod::where('listing_payment_id', $payment->id)->count())->toBe(2)
        ->and(ListingPeriod::where('product_id', $a->id)->value('amount'))->toBe(5.0);
    $this->getJson('/api/products')->assertJsonPath('total', 3);

    // The same payment reported again buys nothing more.
    $until = $a->fresh()->listed_until;
    lfCallback($payment);
    expect($a->fresh()->listed_until->equalTo($until))->toBeTrue()
        ->and(ListingPeriod::count())->toBe(2);

    // A month later it leaves the shop on its own.
    $this->travel(1)->months();
    $this->travel(1)->minutes();
    $this->getJson("/api/products/{$a->id}")->assertNotFound();
});

it('never credits a payment for the wrong amount', function () {
    config()->set('app.listing_fees_on', true);
    [$tailor, $token] = lfTailor();
    $product = lfProduct($tailor);

    $payment = lfCheckout($token);
    lfCallback($payment, 100);

    expect($payment->fresh()->status)->toBe('pending')->and($product->fresh()->listed_until)->toBeNull();
});

it('keeps each product\'s monthly cycle when renewed early, and restarts it after a lapse', function () {
    config()->set('app.listing_fees_on', true);
    [$tailor, $token] = lfTailor();
    $renewing = lfListedUntil(lfProduct($tailor), now()->addDays(2)->startOfSecond());
    $lapsed = lfListedUntil(lfProduct($tailor), now()->subDays(10));
    $current = lfListedUntil(lfProduct($tailor), now()->addDays(20));

    $this->withToken($token)->getJson('/api/tailor/listing-fees')->assertOk();
    expect(ListingFees::state($renewing))->toBe('due_soon')
        ->and(ListingFees::state($lapsed))->toBe('lapsed')
        ->and(ListingFees::state($current))->toBe('active');

    $this->travelTo(now()->startOfSecond());
    $payment = lfCheckout($token);
    expect($payment->product_ids)->toEqualCanonicalizing([$renewing->id, $lapsed->id]);
    lfCallback($payment);

    // Early renewal runs on from the old end date; a lapsed one from today.
    expect($renewing->fresh()->listed_until->equalTo($renewing->listed_until->copy()->addMonthNoOverflow()))->toBeTrue()
        ->and($lapsed->fresh()->listed_until->equalTo(now()->addMonthNoOverflow()))->toBeTrue()
        ->and($current->fresh()->listed_until->equalTo($current->listed_until))->toBeTrue();
});

it('lets a tailor pay only for their own products that are due', function () {
    config()->set('app.listing_fees_on', true);
    [$tailor, $token] = lfTailor();
    [$other] = lfTailor();
    $mine = lfProduct($tailor);
    $current = lfListedUntil(lfProduct($tailor), now()->addDays(20));
    $theirs = lfProduct($other);

    Http::fake();
    foreach ([[$theirs->id], [$current->id], [$mine->id, $theirs->id]] as $ids) {
        $this->withToken($token)->postJson('/api/tailor/listing-fees/checkout', ['product_ids' => $ids])
            ->assertStatus(422)->assertJsonPath('code', 'listing_not_due');
    }

    lfListedUntil($mine, now()->addDays(25));
    $this->withToken($token)->postJson('/api/tailor/listing-fees/checkout')->assertStatus(422)->assertJsonPath('code', 'listing_nothing_due');
    expect(ListingPayment::count())->toBe(0);
});

it('confirms a payment on the return page, only for the tailor who made it', function () {
    config()->set('app.listing_fees_on', true);
    [$tailor, $token] = lfTailor();
    [, $otherToken] = lfTailor();
    $product = lfProduct($tailor);
    $payment = lfCheckout($token);

    Http::fake(['*/status/order_id' => Http::response(['response' => [
        'response_status' => 'success', 'order_status' => 'approved', 'order_id' => $payment->reference,
        'amount' => 500, 'currency' => 'GEL', 'payment_id' => '77',
    ]])]);

    $this->withToken($otherToken)->postJson("/api/tailor/listing-fees/{$payment->number}/verify")->assertNotFound();
    $this->withToken($token)->postJson("/api/tailor/listing-fees/{$payment->number}/verify")
        ->assertOk()->assertJsonPath('settled', true)->assertJsonPath('products', 1);

    expect($product->fresh()->listed_until)->not->toBeNull();
});

it('refuses listing fees to a tailor who is not approved', function () {
    config()->set('app.listing_fees_on', true);
    [, $token] = lfTailor(['approval_status' => 'pending']);

    $this->withToken($token)->getJson('/api/tailor/listing-fees')->assertForbidden();
    $this->withToken($token)->postJson('/api/tailor/listing-fees/checkout')->assertForbidden();
});

it('texts each tailor once before a month ends and once when products lapse', function () {
    config()->set('app.listing_fees_on', true);
    [$tailor] = lfTailor();
    [$other] = lfTailor();
    lfListedUntil(lfProduct($tailor), now()->addDays(2));
    lfListedUntil(lfProduct($tailor), now()->addDay());
    lfListedUntil(lfProduct($other), now()->subHour());
    lfListedUntil(lfProduct($other), now()->addDays(20));

    $this->artisan('listings:remind')->assertSuccessful();

    Queue::assertPushed(SendSms::class, 2);
    Queue::assertPushed(SendSms::class, fn (SendSms $j) => $j->phone === $tailor->phone && $j->message === ListingFees::REMINDER_SMS);
    Queue::assertPushed(SendSms::class, fn (SendSms $j) => $j->phone === $other->phone && $j->message === ListingFees::LAPSED_SMS);
    expect(mb_strlen(ListingFees::REMINDER_SMS))->toBeLessThanOrEqual(70)
        ->and(mb_strlen(ListingFees::LAPSED_SMS))->toBeLessThanOrEqual(70);

    // The next day's run does not repeat them.
    $this->artisan('listings:remind')->assertSuccessful();
    Queue::assertPushed(SendSms::class, 2);
});

it('ends each month on the product\'s own day, through short months', function () {
    config()->set('app.listing_fees_on', true);
    [$tailor, $token] = lfTailor();
    $product = lfProduct($tailor);

    $this->travelTo(Illuminate\Support\Carbon::parse('2027-01-31 10:00:00'));
    lfCallback(lfCheckout($token));
    expect($product->fresh()->listed_until->toDateTimeString())->toBe('2027-02-28 10:00:00')
        ->and($product->fresh()->listing_anchor_day)->toBe(31);

    // Renewed early, February's short month does not move it to the 28th for good.
    $this->travelTo(Illuminate\Support\Carbon::parse('2027-02-26 09:00:00'));
    lfCallback(lfCheckout($token));
    expect($product->fresh()->listed_until->toDateTimeString())->toBe('2027-03-31 10:00:00');

    $this->travelTo(Illuminate\Support\Carbon::parse('2027-03-29 09:00:00'));
    lfCallback(lfCheckout($token));
    expect($product->fresh()->listed_until->toDateTimeString())->toBe('2027-04-30 10:00:00');
});

it('does not text a tailor who cannot take work', function () {
    config()->set('app.listing_fees_on', true);
    [$suspended] = lfTailor(['is_suspended' => true]);
    [$pending] = lfTailor(['approval_status' => 'pending']);
    lfListedUntil(lfProduct($suspended), now()->addDay());
    lfListedUntil(lfProduct($pending), now()->subHour());

    $this->artisan('listings:remind')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('states in the page shell whether listing fees are on', function () {
    config()->set('app.listing_fees_on', false);
    $this->get('/')->assertSee('<meta name="kere-listing-fees" content="off">', false);

    config()->set('app.listing_fees_on', true);
    $this->get('/')->assertSee('<meta name="kere-listing-fees" content="on">', false);
});
