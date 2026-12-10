<?php

use App\Models\KereNotification;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\TailorRequest;
use App\Models\User;
use App\Services\FlittService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * A design order (upload or studio) paid online in two halves, like a remodel
 * but made from new: half the price plus delivery on accepting Kere's offer,
 * the second half once the work is finished, before it ships. No garment is
 * collected. Built while design orders are paused (the owner's request,
 * 2026-12-10): it applies only while CUSTOM_ORDERS_OPEN is on.
 */
function cpUser(array $attributes = []): array
{
    $token = Str::random(60);
    $user = User::factory()->create(array_merge([
        'role' => 'customer', 'terms_accepted_at' => now(), 'api_token' => hash('sha256', $token),
    ], $attributes));

    return [$user, $token];
}

function cpOpenDesign(User $customer): Order
{
    return Order::create([
        'user_id' => $customer->id, 'order_number' => 'ORD-'.Str::upper(Str::random(8)), 'order_type' => 'custom',
        'payment_status' => 'not_required', 'tailor_assignment_mode' => 'manual', 'status' => 'pending_assignment',
        'subtotal' => 0, 'shipping' => 15, 'total' => 15,
        'custom_design_data' => ['garment_type' => 'dress', 'design_file_url' => 'https://example.com/sketch.png'],
        'first_name' => 'Nino', 'last_name' => '', 'email' => $customer->email, 'phone' => '+995555000111',
        'address' => 'N/A', 'city' => 'Tbilisi', 'zip' => '0100', 'country' => 'GE',
    ]);
}

/** A design order with Kere's offer of ₾200 over 10 days accepted: ₾115 now, ₾100 later. */
function cpAccepted(): array
{
    [$customer, $customerToken] = cpUser();
    [$tailor, $tailorToken] = cpUser(['role' => 'tailor', 'approval_status' => 'approved', 'does_new_garments' => true]);
    [, $adminToken] = cpUser(['role' => 'admin']);
    $order = cpOpenDesign($customer);

    test()->withToken($tailorToken)->postJson("/api/tailor/orders/{$order->id}/request", ['offered_price' => 170, 'ready_in_days' => 9])->assertCreated();
    $estimate = TailorRequest::where('order_id', $order->id)->firstOrFail();
    test()->withToken($adminToken)->postJson("/api/admin/orders/{$order->id}/offer", ['request_id' => $estimate->id, 'price' => 200, 'days' => 10])->assertOk();
    test()->withToken($customerToken)->postJson("/api/customer/orders/{$order->id}/accept-offer", ['sent_at' => $order->fresh()->offer_sent_at->toISOString()])->assertOk();

    return [$order->fresh(), $customerToken, $tailor, $tailorToken, $adminToken];
}

function cpPaid(Order $order, string $stage): void
{
    $payload = [
        'order_id' => (new FlittService)->newReference($order, $stage), 'order_status' => 'approved',
        'amount' => (int) round($order->amountDue($stage) * 100), 'currency' => 'GEL', 'payment_id' => (string) random_int(1000, 9999),
    ];
    $payload['signature'] = (new FlittService)->signature($payload);
    test()->postJson('/api/payments/flitt/callback', $payload)->assertOk();
}

beforeEach(function () {
    Mail::fake();
    Queue::fake();
    config()->set('services.flitt.merchant_id', '1549901');
    config()->set('services.flitt.secret_key', 'test');
    config()->set('app.custom_orders_open', true);
});

it('asks for half the price plus delivery when Kere\'s offer is accepted', function () {
    [$order, $customerToken] = cpAccepted();

    expect($order->payment_status)->toBe('unpaid')
        ->and($order->isPaidMadeToOrder())->toBeTrue()
        ->and($order->isPaidRemodel())->toBeFalse()
        ->and($order->total)->toBe(215.0)
        ->and($order->deposit_amount)->toBe(115.0)
        ->and($order->amountDue('balance'))->toBe(100.0);

    $this->withToken($customerToken)->getJson('/api/customer/orders')
        ->assertJsonPath('orders.0.payment_due.stage', 'deposit')
        ->assertJsonPath('orders.0.payment_due.amount', 115);

    Http::fake(['*/checkout/token' => Http::response(['response' => ['response_status' => 'success', 'token' => 'tok']])]);
    $this->withToken($customerToken)->postJson("/api/orders/{$order->id}/pay")->assertOk()->assertJsonPath('stage', 'deposit');
});

it('shows the first payment on Kere\'s offer before it is accepted', function () {
    [$customer, $customerToken] = cpUser();
    [, $tailorToken] = cpUser(['role' => 'tailor', 'approval_status' => 'approved']);
    [, $adminToken] = cpUser(['role' => 'admin']);
    $order = cpOpenDesign($customer);
    $this->withToken($tailorToken)->postJson("/api/tailor/orders/{$order->id}/request", ['offered_price' => 170, 'ready_in_days' => 9]);
    $this->withToken($adminToken)->postJson("/api/admin/orders/{$order->id}/offer", ['request_id' => TailorRequest::firstOrFail()->id, 'price' => 200, 'days' => 10]);

    $this->withToken($customerToken)->getJson('/api/customer/orders')->assertJsonPath('orders.0.offer.first_payment', 115);
});

it('runs from the first half to delivery, with no garment to collect', function () {
    [$order, $customerToken, $tailor, $tailorToken, $adminToken] = cpAccepted();
    [$admin] = cpUser(['role' => 'admin']);

    // The tailor waits for the first half; the order is theirs but not started.
    $this->withToken($tailorToken)->patchJson("/api/tailor/orders/{$order->id}/status", ['status' => 'processing'])
        ->assertStatus(409)->assertJsonPath('code', 'first_payment_due');
    $this->withToken($tailorToken)->getJson('/api/tailor/orders')->assertJsonPath('orders.0.paid_online', true)->assertJsonPath('orders.0.paid_remodel', false);

    cpPaid($order, 'deposit');
    $order->refresh();
    expect($order->payment_status)->toBe('deposit_paid')
        ->and(OrderPayment::where('order_id', $order->id)->where('stage', 'deposit')->value('amount'))->toBe(115.0)
        ->and(KereNotification::where('user_id', $tailor->id)->where('type', 'new_order')->exists())->toBeTrue()
        ->and(KereNotification::where('user_id', $admin->id)->where('type', 'courier_pickup')->exists())->toBeFalse();

    // No pickup step: the next courier step only comes once it is finished and paid.
    $this->withToken($adminToken)->getJson('/api/admin/orders')->assertJsonPath('orders.0.next_courier_step', null);
    $this->withToken($adminToken)->patchJson("/api/admin/orders/{$order->id}/picked-up")->assertStatus(409);

    // Started straight away, no arrival step; finished only with photos.
    $this->withToken($tailorToken)->patchJson("/api/tailor/orders/{$order->id}/status", ['status' => 'processing'])->assertOk();
    $this->withToken($tailorToken)->patchJson("/api/tailor/orders/{$order->id}/status", ['status' => 'finished'])
        ->assertStatus(422)->assertJsonPath('code', 'photos_required');
    $this->withToken($tailorToken)->patchJson("/api/tailor/orders/{$order->id}/status", ['status' => 'finished', 'photos' => ['https://example.com/done.jpg']])->assertOk();

    // Not shipped or delivered before the second half.
    $this->withToken($adminToken)->patchJson("/api/admin/orders/{$order->id}/ship")->assertStatus(409);
    $this->withToken($adminToken)->patchJson("/api/admin/orders/{$order->id}/deliver")->assertStatus(422);
    $this->withToken($customerToken)->getJson('/api/customer/orders')
        ->assertJsonPath('orders.0.payment_due.stage', 'balance')
        ->assertJsonPath('orders.0.payment_due.amount', 100);

    cpPaid($order->fresh(), 'balance');
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and(KereNotification::where('user_id', $admin->id)->where('type', 'courier_return')->exists())->toBeTrue();

    $this->withToken($adminToken)->patchJson("/api/admin/orders/{$order->id}/ship")->assertOk();
    $this->withToken($adminToken)->patchJson("/api/admin/orders/{$order->id}/deliver")->assertOk();
    expect($order->fresh()->status)->toBe('delivered');
});

it('says which half of a design order was paid on the return page', function () {
    [$order, $customerToken] = cpAccepted();
    cpPaid($order, 'deposit');
    $reference = (new FlittService)->newReference($order->fresh(), 'deposit');
    $order->update(['payment_reference' => $reference]);

    Http::fake(['*/status/order_id' => Http::response(['response' => [
        'order_status' => 'approved', 'order_id' => $reference, 'amount' => 11500, 'currency' => 'GEL',
    ]])]);

    $this->withToken($customerToken)->postJson("/api/orders/{$order->id}/verify-payment")
        ->assertOk()
        ->assertJsonPath('stage', 'deposit')
        ->assertJsonPath('settled', true)
        ->assertJsonPath('order_type', 'custom');
});

it('does not let an admin hand a design order straight to a tailor while design orders are open', function () {
    [$customer] = cpUser();
    [$tailor] = cpUser(['role' => 'tailor', 'approval_status' => 'approved']);
    [, $adminToken] = cpUser(['role' => 'admin']);
    $order = cpOpenDesign($customer);

    $this->withToken($adminToken)->patchJson("/api/admin/orders/{$order->id}/assign", ['tailor_id' => $tailor->id])
        ->assertStatus(409)->assertJsonPath('code', 'use_offer');
    expect($order->fresh()->tailor_id)->toBeNull();

    // While paused, an old design order can still be handed over and settled offline.
    config()->set('app.custom_orders_open', false);
    $this->withToken($adminToken)->patchJson("/api/admin/orders/{$order->id}/assign", ['tailor_id' => $tailor->id])->assertOk();
    expect($order->fresh()->payment_status)->toBe('not_required');
});

it('lets only the customer pay, and only the half that is due', function () {
    [$order, $customerToken, , $tailorToken] = cpAccepted();
    [, $strangerToken] = cpUser();
    Http::fake(['*/checkout/token' => Http::response(['response' => ['response_status' => 'success', 'token' => 'tok']])]);

    $this->withToken($strangerToken)->postJson("/api/orders/{$order->id}/pay")->assertStatus(404);

    cpPaid($order, 'deposit');
    $this->withToken($tailorToken)->patchJson("/api/tailor/orders/{$order->id}/status", ['status' => 'processing'])->assertOk();

    // The second half is not due while the work is under way.
    $this->withToken($customerToken)->postJson("/api/orders/{$order->id}/pay")->assertStatus(409)->assertJsonPath('code', 'order_not_payable');
});

it('never credits a first half paid for the wrong amount', function () {
    [$order] = cpAccepted();
    $payload = [
        'order_id' => (new FlittService)->newReference($order, 'deposit'), 'order_status' => 'approved',
        'amount' => 5000, 'currency' => 'GEL', 'payment_id' => '501',
    ];
    $payload['signature'] = (new FlittService)->signature($payload);

    $this->postJson('/api/payments/flitt/callback', $payload)->assertOk();

    expect($order->fresh()->payment_status)->toBe('unpaid')
        ->and(OrderPayment::where('order_id', $order->id)->where('stage', 'deposit')->exists())->toBeFalse();
});

it('keeps an accepted design order payable if design orders are paused again', function () {
    [$order, $customerToken] = cpAccepted();
    config()->set('app.custom_orders_open', false);

    $this->withToken($customerToken)->getJson('/api/customer/orders')->assertJsonPath('orders.0.payment_due.stage', 'deposit');
    cpPaid($order, 'deposit');
    expect($order->fresh()->payment_status)->toBe('deposit_paid');
});

it('tells the admins to refund when a customer cancels after paying the first half', function () {
    [$order, $customerToken] = cpAccepted();
    [$admin] = cpUser(['role' => 'admin']);
    cpPaid($order, 'deposit');

    $this->withToken($customerToken)->postJson("/api/customer/orders/{$order->id}/cancel")->assertOk();

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($order->fresh()->payment_status)->toBe('deposit_paid')
        ->and(KereNotification::where('user_id', $admin->id)->where('type', 'refund_due')->exists())->toBeTrue();
});

it('keeps a design order accepted while design orders are paused settled offline', function () {
    config()->set('app.custom_orders_open', false);
    [$order, $customerToken, , $tailorToken] = cpAccepted();

    expect($order->payment_status)->toBe('not_required')->and($order->isPaidMadeToOrder())->toBeFalse();
    $this->withToken($customerToken)->getJson('/api/customer/orders')->assertJsonPath('orders.0.payment_due', null);
    $this->withToken($customerToken)->postJson("/api/orders/{$order->id}/pay")->assertStatus(422)->assertJsonPath('code', 'order_not_payable_online');
    $this->withToken($tailorToken)->patchJson("/api/tailor/orders/{$order->id}/status", ['status' => 'processing'])->assertOk();
});
