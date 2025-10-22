<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FundingController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\StockistController;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\AdminActionsController;
use App\Http\Controllers\BulkWithdrawController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WithdrawController;
use App\Http\Controllers\TestimonialController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\StockistRequestController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\ReferralController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
Route::post('login', [AuthController::class, 'login']);
Route::get('me', [AuthController::class, 'show'])->middleware('auth:sanctum');
Route::put('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

// paystack
Route::post('/paystack/webhook', [PaystackWebhookController::class, 'handle']);


// Funding
Route::get('/users/{user}/fund-e-wallets', [FundingController::class, 'forUserEwallet']);
Route::post('/wallets/fund/initiate', [FundingController::class, 'initiatePaystackFunding'])->middleware('auth:sanctum');
Route::post('/wallet/funds', [FundingController::class, 'moveToPurchased'])->middleware('auth:sanctum');
Route::get('/users/{user}/fund-purchased-wallets', [FundingController::class, 'forUser'])->middleware('auth:sanctum');
Route::get('/users_transactions/{user}', [FundingController::class, 'UserTransactions'])->middleware('auth:sanctum');
Route::post('/earning/fund/initiate', [FundingController::class, 'moveFromEarnings'])->middleware('auth:sanctum');
Route::post('/p2p', [FundingController::class, 'moveP2P'])->middleware('auth:sanctum');
Route::get('/user/p2p/{user_id}', [FundingController::class, 'getP2PTransactions'])->middleware('auth:sanctum');


// products
Route::post('/products', [ProductController::class, 'createProduct'])->middleware('auth:sanctum');
Route::get('/allproducts', [ProductController::class, 'getAllProducts'])->middleware('auth:sanctum');
Route::get('/eachproduct/{id}', [ProductController::class, 'getProduct'])->middleware('auth:sanctum');
Route::post('/updateproduct/{id}', [ProductController::class, 'updateProduct'])->middleware('auth:sanctum');
Route::delete('/deleteproducts/{id}', [ProductController::class, 'deleteProduct'])->middleware('auth:sanctum');
Route::post('/buy-product', [ProductController::class, 'buyProducts'])->middleware('auth:sanctum');
Route::get('/users/{userId}/manual-purchases', [ProductController::class, 'getManualPurchasesByUser']);
Route::get('/users_repurchase/{userId}', [ProductController::class, 'getRepurchase']);


// Plan
Route::middleware(['auth:sanctum'])->prefix('plans')->group(function () {
    Route::post('/', [PlanController::class, 'store']);
    Route::get('/all', [PlanController::class, 'index']);
    Route::get('/each/{id}', [PlanController::class, 'show']);
    Route::put('/{id}', [PlanController::class, 'update']);
    Route::delete('/{id}', [PlanController::class, 'destroy']);
});


// upgrade
Route::post('/upgrade-plan', [ProductController::class, 'upgradePlan'])->middleware('auth:sanctum');


// stockist
Route::post('/users/{id}/enable-stockist', [StockistController::class, 'enableStockist'])->middleware('auth:sanctum');
Route::post('/users/{id}/upgrade-stockist', [StockistController::class, 'upgradeStockist'])->middleware('auth:sanctum');
Route::post('stockists/{stockistId}/user', [StockistController::class, 'getUsersInStockist'])->middleware('auth:sanctum');
Route::get('stockists/{stockistId}/reg', [StockistController::class, 'getRegStockist'])->middleware('auth:sanctum');
Route::post('/upgrade-stockist-products/{userId}', [StockistController::class, 'updateStockistProducts'])->middleware('auth:sanctum');
Route::get('/stockists/{stockistId}/products', [StockistController::class, 'getStockistProducts']);
Route::put('/orders/{orderId}/confirm', [StockistController::class, 'confirmOrder']);
Route::get('stockists', [StockistController::class, 'index'])->middleware('auth:sanctum');
Route::get('/stockists/bonus/{user}', [StockistController::class, 'forStockist'])->middleware('auth:sanctum');
Route::middleware('auth:sanctum')->post('/stockist/request', [StockistRequestController::class, 'requestStockist']);
Route::get('/get_stockist-requests', [StockistRequestController::class, 'getAllStockistRequests']);

Route::put('/registration/{registrationId}/confirm', [StockistController::class, 'confirmRegistration']);
Route::get('/bottle_commission', [StockistController::class, 'getBottleCommissions']);
Route::post('stockist/withdraw', [FundingController::class, 'moveStockistBalanceToEarnings']);




// user
Route::post('/validate-username', [AuthController::class, 'validateUsername']);



Route::prefix('registration')->group(function () {
    Route::post('/step-1', [RegistrationController::class, 'stepOne']);
    Route::post('/step-2', [RegistrationController::class, 'stepTwo']);
    Route::post('/step-3', [RegistrationController::class, 'stepThree']);
    Route::get('/overview', [RegistrationController::class, 'overview']);
    Route::get('/session', [RegistrationController::class, 'getSessionData']);
    Route::post('/complete', [RegistrationController::class, 'initiatePaystackRegistration'])->middleware('auth:sanctum');
});

Route::prefix('admin')->middleware(['auth:sanctum'])->group(function () {
    Route::get('registrations', [AdminActionsController::class, 'allRegistrations']);
    Route::get('registrations/{id}', [AdminActionsController::class, 'showRegistration']);
    Route::get('users', [AdminActionsController::class, 'searchUser']);
    Route::get('users/{id}', [AdminActionsController::class, 'getUser']);
    Route::get('transactions', [AdminActionsController::class, 'allTransactions']);
    Route::get('users/{id}/transactions', [AdminActionsController::class, 'userTransactions']);
    Route::post('reset-credentials', [AdminActionsController::class, 'resetUserCredentials']);
    Route::put('users/{id}', [AdminActionsController::class, 'disableUser']);
    Route::delete('users/{id}', [AdminActionsController::class, 'deleteUser']);
});
Route::get('/stat', [AuthController::class, 'adminStats']);

// Withdrawal
Route::get('all/withdraw', [WithdrawController::class, 'getGroupedWithdraws']);
Route::post('/withdraw/process-weekly', [BulkWithdrawController::class, 'processThisWeekWithdrawals'])->middleware('auth:sanctum');
Route::post('/paystack/test', [BulkWithdrawController::class, 'testPaystack']);
Route::get('user/{user}/withdraw', [WithdrawController::class, 'forWithdraw'])->middleware('auth:sanctum');

// profile
Route::put('/updateBank', [ProfileController::class, 'updateBank'])->middleware('auth:sanctum');
Route::put('/updatePersonal', [ProfileController::class, 'updatePersonal'])->middleware('auth:sanctum');
Route::put('/updateContact', [ProfileController::class, 'updateContact'])->middleware('auth:sanctum');


//Testimonials
Route::prefix('testimonial')->group(function () {
    Route::get('/all', [TestimonialController::class, 'index']);
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::post('/create', [TestimonialController::class, 'store']);
        Route::delete('/delete/{id}', [TestimonialController::class, 'destroy']);
        Route::get('/{id}', [TestimonialController::class, 'show']);
        Route::post('/update/{id}', [TestimonialController::class, 'update']);
    });
});



// contact
Route::prefix('contact')->group(function () {
    Route::post('/create', [ContactController::class, 'store']);
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('/all', [ContactController::class, 'index']);
        Route::get('/{id}', [ContactController::class, 'show']);
        Route::delete('/delete/{id}', [ContactController::class, 'destroy']);
    });
});


// Announcements
Route::middleware('auth:sanctum')->prefix('announcements')->group(function () {
    Route::get('/', [AnnouncementController::class, 'index']);
    Route::get('/{id}', [AnnouncementController::class, 'show']);
    Route::post('/create', [AnnouncementController::class, 'store']);
    Route::post('/{id}', [AnnouncementController::class, 'update']);
    Route::delete('/{id}', [AnnouncementController::class, 'destroy']);
});
Route::get('/today', [AnnouncementController::class, 'todayAnnouncements']);


// Newsletter Subscription
Route::prefix('newsletter')->group(function () {
    Route::post('/', [NewsletterController::class, 'subscribe']);
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('/', [NewsletterController::class, 'index']);
        Route::delete('/{id}', [NewsletterController::class, 'destroy']);
    });
});


// Referral Management Routes
Route::middleware('auth:sanctum')->prefix('referrals')->group(function () {
    Route::get('/available-legs', [ReferralController::class, 'getAvailableLegs']);
    Route::get('/genealogy-tree', [ReferralController::class, 'getGenealogyTree']);
    Route::get('/downlines', [ReferralController::class, 'getDownlines']);
    Route::get('/downlines/{id}', [ReferralController::class, 'getDownlinesId']);
    Route::get('/sponsoredDownlines', [ReferralController::class, 'getDirectSponsoredReferrals']);
    Route::get('/latest', [ReferralController::class, 'getLastThreeReferrals']);
});


// Profile Management
Route::prefix('profile')->group(function () {
    // FORGOT PASSWORD
    Route::get('/verify/{token}', [PasswordResetController::class, 'verifyToken']);
    Route::post('/forgot-password', [PasswordResetController::class, 'updatePassword']);
    Route::post('/reset-password', [PasswordResetController::class, 'sendPasswordResetLink']);
    Route::post('/forgot-pin', [PasswordResetController::class, 'updatePin']);
    Route::post('/reset-pin', [PasswordResetController::class, 'sendPinResetLink']);

    // Authenticated
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/change-password', [PasswordResetController::class, 'changePassword']);
        Route::post('/change-pin', [PasswordResetController::class, 'changePin']);
        Route::put('/updateBank', [ProfileController::class, 'updateBank']);
        Route::put('/updatePersonal', [ProfileController::class, 'updatePersonal']);
        Route::put('/updateContact', [ProfileController::class, 'updateContact']);
    });
});