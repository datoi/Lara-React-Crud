<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ListingFeeController;
use App\Http\Controllers\Api\CustomerMeasurementController;
use App\Http\Controllers\Api\CustomerOnboardingController;
use App\Http\Controllers\Api\CustomerOrderController;
use App\Http\Controllers\Api\CustomizerAdminController;
use App\Http\Controllers\Api\CustomizerProductController;
use App\Http\Controllers\Api\LegalAcceptanceController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SavedDesignController;
use App\Http\Controllers\Api\SupportEmailController;
use App\Http\Controllers\Api\TailorController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\WishlistController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

// ─── Public ───────────────────────────────────────────────────────────────────
Route::post('/register/initiate', [AuthController::class, 'registerInitiate'])->middleware('throttle:10,1');
Route::post('/register/verify-email', [AuthController::class, 'registerVerifyEmail'])->middleware('throttle:20,1');
Route::post('/register/verify-phone', [AuthController::class, 'registerVerifyPhone'])->middleware('throttle:20,1');
Route::post('/register/resend', [AuthController::class, 'registerResend'])->middleware('throttle:10,1');
// Lets a multi-page form tell someone their phone is taken on the page that
// asked for it, rather than after they have filled in the rest.
Route::post('/register/availability', [AuthController::class, 'availability'])->middleware('throttle:30,1');
// A guardian has no account here and should not need one to answer a question
// about their own child, so consent is public and gated by the token alone.
Route::get('/guardian-consent/{token}', [CustomerOnboardingController::class, 'showConsent'])->middleware('throttle:20,1');
Route::post('/guardian-consent/{token}', [CustomerOnboardingController::class, 'recordConsent'])->middleware('throttle:10,1');

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/admin/auth', [AuthController::class, 'adminLogin'])->middleware('throttle:admin-login');

// Forgotten password: a code by email or SMS, then a new password. Each code
// is also limited per account inside the controller.
Route::post('/password/forgot', [PasswordController::class, 'forgot'])->middleware('throttle:5,1,password-forgot');
Route::post('/password/reset', [PasswordController::class, 'reset'])->middleware('throttle:20,1,password-reset');

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show'])->whereNumber('product');
Route::get('/products/{id}/meta', [ProductController::class, 'meta']);
Route::get('/products/{productId}/reviews', [ReviewController::class, 'productReviews']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/reviews/landing', [ReviewController::class, 'landing']);
Route::get('/platform/stats', [ProductController::class, 'platformStats']);

// Flitt server-to-server callback. Public because the gateway carries no bearer
// token — the request signature is the trust boundary (PaymentController::callback).
Route::post('/payments/flitt/callback', [PaymentController::class, 'callback'])->middleware('throttle:120,1,api-flitt');

// ─── Authenticated reads (60 req/min) ─────────────────────────────────────────
// NOTE: each group needs its own bucket prefix — inline throttles without one
// share a single per-user counter, so read polling starves write endpoints.
Route::middleware(['auth.bearer', 'throttle:60,1,api-reads'])->group(function () {
    // Current user
    Route::get('/me', [AuthController::class, 'me']);

    // Customer
    Route::middleware('role:customer')->group(function () {
        Route::get('/customer/orders', [CustomerOrderController::class, 'index']);
        Route::get('/customer/orders/{orderId}/review-status', [ReviewController::class, 'orderReviewStatus']);
        Route::get('/wishlist', [WishlistController::class, 'index']);
        Route::get('/customer/measurements', [CustomerMeasurementController::class, 'show']);
    });

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);
    Route::delete('/notifications', [NotificationController::class, 'destroyAll']);

    // Tailor reads
    Route::get('/tailor/orders', [OrderController::class, 'tailorOrders']);
    Route::get('/tailor/open-orders', [OrderController::class, 'openOrders']);
    Route::get('/tailor/requests', [OrderController::class, 'sentEstimates']);
    Route::get('/tailor/stats', [ProductController::class, 'tailorStats']);
    Route::get('/tailor/products', [ProductController::class, 'tailorProducts']);
    Route::get('/tailor/profile', [TailorController::class, 'show']);

    // Chat reads
    Route::get('/orders/{orderId}/messages', [MessageController::class, 'index']);
    Route::get('/messages/counts', [MessageController::class, 'counts']);
});

// ─── Payments ─────────────────────────────────────────────────────────────────
// Own bucket: verify-payment is polled every few seconds while the card form is
// open, and sharing the 10/min write bucket would starve the rest of checkout.
Route::middleware(['auth.bearer', 'role:customer', 'throttle:40,1,api-payments'])->group(function () {
    Route::post('/orders/{id}/pay', [PaymentController::class, 'pay']);
    Route::post('/orders/{id}/verify-payment', [PaymentController::class, 'verify']);
});

// ─── Tailor listing fees (App\Services\ListingFees; off unless LISTING_FEES_ON) ─
Route::middleware(['auth.bearer', 'tailor.active', 'throttle:40,1,api-listing-fees'])->group(function () {
    Route::get('/tailor/listing-fees', [ListingFeeController::class, 'index']);
    Route::post('/tailor/listing-fees/checkout', [ListingFeeController::class, 'checkout']);
    Route::post('/tailor/listing-fees/{number}/verify', [ListingFeeController::class, 'verify']);
});

// ─── Customer uploads ─────────────────────────────────────────────────────────
// Own bucket: a remodel takes up to ten photos, one request each, and in the
// 10/min write bucket the batch alone would leave no room to place the order.
// Twenty a minute is a full batch with every photo retried once; the daily cap
// bounds what one account can put in the public bucket, since nothing removes
// a file that never made it onto an order.
Route::middleware(['auth.bearer', 'role:customer', 'throttle:20,1,api-uploads', 'throttle:100,1440,api-uploads-daily'])->group(function () {
    Route::post('/uploads', [UploadController::class, 'design']);
});

// A tailor photographs a remodel's garment on arrival and when finished, up to
// ten photos each, so these get the same kind of bucket as customer uploads.
Route::middleware(['auth.bearer', 'tailor.active', 'throttle:20,1,api-tailor-uploads', 'throttle:100,1440,api-tailor-uploads-daily'])->group(function () {
    Route::post('/upload/order-photo', [UploadController::class, 'orderPhoto']);
});

// ─── Authenticated writes (10 req/min) ────────────────────────────────────────
Route::middleware(['auth.bearer', 'throttle:10,1,api-writes'])->group(function () {
    // Finishing registration — date of birth, guardian, terms.
    Route::post('/register/profile', [CustomerOnboardingController::class, 'completeProfile']);
    // Own tight bucket: it sends an email each time it is called.
    Route::post('/register/guardian-consent/resend', [CustomerOnboardingController::class, 'resendConsent'])
        ->middleware('throttle:3,10,api-consent-resend');
    // Agreeing to terms or a privacy policy that changed since the last time.
    Route::post('/legal/accept', [LegalAcceptanceController::class, 'store']);
    // Changing one's own password; its own bucket bounds guesses at the current one.
    Route::patch('/me/password', [PasswordController::class, 'change'])
        ->middleware(['role:customer,tailor', 'throttle:5,10,api-password']);

    // Customer — buying, and everything that follows from having bought
    Route::middleware('role:customer')->group(function () {
        Route::post('/orders', [OrderController::class, 'store']);
        Route::post('/customer/orders/{orderId}/accept-offer', [CustomerOrderController::class, 'acceptOffer']);
        Route::post('/customer/orders/{orderId}/decline-offer', [CustomerOrderController::class, 'declineOffer']);
        Route::post('/customer/orders/{orderId}/cancel', [CustomerOrderController::class, 'cancel']);
        Route::post('/customer/orders/{orderId}/due-date', [CustomerOrderController::class, 'respondToDueDate']);
        Route::post('/customer/orders/{orderId}/claims', [CustomerOrderController::class, 'storeClaim']);
        Route::post('/reviews', [ReviewController::class, 'store']);
        Route::post('/wishlist/{product}', [WishlistController::class, 'store']);
        Route::delete('/wishlist/{product}', [WishlistController::class, 'destroy']);
        Route::put('/customer/measurements', [CustomerMeasurementController::class, 'update']);
    });

    // Orders — tailor side
    Route::patch('/tailor/orders/{id}/status', [OrderController::class, 'updateStatus']);
    Route::post('/tailor/orders/{id}/request', [OrderController::class, 'requestOrder']);
    Route::post('/tailor/orders/{id}/received', [OrderController::class, 'markReceived']);
    Route::post('/tailor/orders/{id}/due-date', [OrderController::class, 'proposeDueDate']);

    // Tailor
    Route::patch('/tailor/profile', [TailorController::class, 'updateProfile']);
    // Listing products and public uploads: approved, unsuspended tailors only.
    Route::middleware('tailor.active')->group(function () {
        Route::post('/tailor/products', [ProductController::class, 'store']);
        Route::patch('/tailor/products/{id}', [ProductController::class, 'update']);
        Route::patch('/tailor/products/{id}/status', [ProductController::class, 'updateStatus']);
        Route::delete('/tailor/products/{id}', [ProductController::class, 'destroy']);
        Route::post('/upload/image', [UploadController::class, 'image']);
        Route::post('/upload/profile-image', [UploadController::class, 'profileImage']);
    });

    // Support
    Route::post('/support-email', [SupportEmailController::class, 'store']);

    // Private: stored off the web root, never served back. See the controller.
    // Open to a pending tailor, since it is part of being vetted.
    Route::post('/tailor/id-document', [UploadController::class, 'tailorIdDocument']);

    // Chat writes
    Route::post('/orders/{orderId}/messages', [MessageController::class, 'store']);
});

// ─── Customizer — Public ──────────────────────────────────────────────────────
Route::prefix('customizer')->group(function () {
    Route::get('/products', [CustomizerProductController::class, 'index']);
    Route::get('/products/{slug}', [CustomizerProductController::class, 'show']);
    Route::post('/preview', [CustomizerProductController::class, 'preview']);
});

// ─── Customizer — Auth-protected ──────────────────────────────────────────────
Route::middleware(['auth.bearer', 'role:customer', 'throttle:30,1,api-customizer'])->prefix('customizer')->group(function () {
    Route::get('/designs', [SavedDesignController::class, 'index']);
    Route::post('/designs', [SavedDesignController::class, 'store']);
    Route::get('/designs/{id}', [SavedDesignController::class, 'show']);
    Route::put('/designs/{id}', [SavedDesignController::class, 'update']);
    Route::delete('/designs/{id}', [SavedDesignController::class, 'destroy']);
});

// ─── Admin (bearer + admin role, 30 req/min) ──────────────────────────────────
Route::middleware(['auth.bearer', 'auth.admin', 'throttle:30,1,api-admin'])->prefix('admin')->group(function () {
    Route::get('/orders', [AdminController::class, 'orders']);
    Route::get('/orders/{orderId}/messages', [AdminController::class, 'orderMessages']);
    Route::post('/orders/{orderId}/messages', [AdminController::class, 'postMessage']);
    Route::post('/orders/{id}/offer', [AdminController::class, 'sendOffer']);
    Route::post('/orders/{id}/notes', [AdminController::class, 'addNote']);
    Route::get('/users', [AdminController::class, 'users']);
    Route::patch('/orders/{id}/assign', [AdminController::class, 'assignTailor']);
    Route::patch('/orders/{id}/deliver', [AdminController::class, 'deliverOrder']);
    Route::patch('/orders/{id}/picked-up', [AdminController::class, 'markPickedUp']);
    Route::patch('/orders/{id}/ship', [AdminController::class, 'shipOrder']);
    Route::post('/orders/{id}/refund', [AdminController::class, 'refundOrder']);
    Route::get('/claims', [AdminController::class, 'claims']);
    Route::patch('/claims/{id}', [AdminController::class, 'resolveClaim']);
    Route::get('/reviews', [AdminController::class, 'reviews']);
    Route::patch('/reviews/{id}', [AdminController::class, 'updateReview']);
    Route::patch('/users/{id}/suspend', [AdminController::class, 'suspendUser']);
    Route::get('/tailors/pending', [AdminController::class, 'pendingTailors']);
    Route::post('/tailors/{id}/approve', [AdminController::class, 'approveTailor']);
    Route::post('/tailors/{id}/reject', [AdminController::class, 'rejectTailor']);

    // Customizer admin CRUD
    Route::prefix('customizer')->group(function () {
        // Products
        Route::get('/products', [CustomizerAdminController::class, 'indexProducts']);
        Route::post('/products', [CustomizerAdminController::class, 'storeProduct']);
        Route::put('/products/{id}', [CustomizerAdminController::class, 'updateProduct']);
        Route::delete('/products/{id}', [CustomizerAdminController::class, 'destroyProduct']);
        // Layer categories
        Route::post('/categories', [CustomizerAdminController::class, 'storeCategory']);
        Route::put('/categories/{id}', [CustomizerAdminController::class, 'updateCategory']);
        Route::put('/categories/{id}/options/reorder', [CustomizerAdminController::class, 'reorderCategoryOptions']);
        Route::delete('/categories/{id}', [CustomizerAdminController::class, 'destroyCategory']);
        // Layer options (with image upload — use POST + _method=PUT for multipart)
        Route::post('/options', [CustomizerAdminController::class, 'storeOption']);
        Route::put('/options/{id}', [CustomizerAdminController::class, 'updateOption']);
        Route::delete('/options/{id}', [CustomizerAdminController::class, 'destroyOption']);

        Route::put('/options/{id}/children/reorder', [CustomizerAdminController::class, 'reorderOptionChildren']);
        Route::post('/options/{id}/colors', [CustomizerAdminController::class, 'storeOptionColor']);
        Route::put('/options/{id}/colors/reorder', [CustomizerAdminController::class, 'reorderOptionColors']);
        Route::put('/options/colors/{colorId}', [CustomizerAdminController::class, 'updateOptionColor']);
        Route::delete('/options/colors/{colorId}', [CustomizerAdminController::class, 'destroyOptionColor']);
        // Fabrics
        Route::get('/fabrics', [CustomizerAdminController::class, 'indexFabrics']);
        Route::post('/fabrics', [CustomizerAdminController::class, 'storeFabric']);
        Route::put('/fabrics/{id}', [CustomizerAdminController::class, 'updateFabric']);
        Route::delete('/fabrics/{id}', [CustomizerAdminController::class, 'destroyFabric']);
    });
});
