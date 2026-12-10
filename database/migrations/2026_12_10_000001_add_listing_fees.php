<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly listing fees for tailors' products (App\Services\ListingFees).
 * Nothing reads these while LISTING_FEES_ON is off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // On sale while this is in the future (when fees are on).
            $table->timestamp('listed_until')->nullable()->index();
            // The day of the month its months end on, kept through short months.
            $table->unsignedTinyInteger('listing_anchor_day')->nullable();
            // The listed_until each SMS was sent for, so each goes once per month.
            $table->timestamp('listing_reminded_for')->nullable();
            $table->timestamp('listing_lapse_told_for')->nullable();
        });

        // One card payment by a tailor, covering one month of each product in it.
        Schema::create('listing_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tailor_id')->constrained('users')->cascadeOnDelete();
            $table->string('number')->unique();
            $table->string('reference')->nullable()->unique();
            $table->json('product_ids');
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('pending')->index();
            $table->string('gateway_payment_id')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // A month a product was paid for: what each payment bought, kept as history.
        Schema::create('listing_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tailor_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->decimal('amount', 10, 2);
            $table->timestamps();
            $table->index(['product_id', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_periods');
        Schema::dropIfExists('listing_payments');
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['listed_until']);
            $table->dropColumn(['listed_until', 'listing_anchor_day', 'listing_reminded_for', 'listing_lapse_told_for']);
        });
    }
};
