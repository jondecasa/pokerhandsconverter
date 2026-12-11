<?php

use App\Http\Controllers\Admin\ConversionFailureController as AdminConversionFailureController;
use App\Http\Controllers\Admin\EmailController as AdminEmailController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\PostController as AdminPostController;
use App\Http\Controllers\Admin\RangeScenarioController as AdminRangeScenarioController;
use App\Http\Controllers\Admin\RangeStudyController as AdminRangeStudyController;
use App\Http\Controllers\Admin\SubscriberController as AdminSubscriberController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ConverterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FlopzerController;
use App\Http\Controllers\IndexNowKeyController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\RangeController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SubscriptionController;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;

/*
| Public marketing site
*/
// One copy of these pages per language: the default one at the root
// ("pricing"), the others under their prefix ("zh-hant.pricing" at
// /zh-hant/pricing). See App\Support\Locales.
foreach (Locales::codes() as $locale) {
    $prefix = Locales::prefix($locale);

    Route::prefix($prefix)
        ->as($prefix === '' ? '' : $prefix.'.')
        ->middleware("locale:{$locale}")
        ->group(function () {
            Route::get('/', [MarketingController::class, 'home'])->name('home');
            Route::get('/pricing', [MarketingController::class, 'pricing'])->name('pricing');
            Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
            Route::get('/blog/{post}', [BlogController::class, 'show'])->name('blog.show');
            Route::get('/contact', [ContactController::class, 'show'])->name('contact');
            Route::post('/contact', [ContactController::class, 'submit'])->middleware('throttle:5,1')->name('contact.submit');
        });
}

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/{key}.txt', IndexNowKeyController::class)->where('key', '[A-Za-z0-9-]{8,128}')->name('indexnow.key');
// Legal pages stay in English only.
Route::view('/terms', 'marketing.terms')->name('terms');
Route::view('/privacy', 'marketing.privacy')->name('privacy');

/*
| Authenticated app ("the back")
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Billing / subscription
    Route::get('/account/plans', [SubscriptionController::class, 'pricing'])->name('subscription.plans');
    // GET too: hidden packages are shared as a bare "/subscribe/<slug>" link the
    // customer just clicks (see the admin packages help text) — a POST-only
    // route can't be opened that way, and it also breaks the post-login
    // redirect-back for a logged-out visitor.
    Route::match(['get', 'post'], '/subscribe/{plan}', [SubscriptionController::class, 'checkout'])->name('subscription.checkout');
    Route::get('/subscription/upgrade/{plan}', [SubscriptionController::class, 'upgrade'])->name('subscription.upgrade');
    Route::post('/subscription/upgrade/{plan}', [SubscriptionController::class, 'confirmUpgrade'])->middleware('throttle:5,1')->name('subscription.upgrade.confirm');
    Route::get('/subscription/success', [SubscriptionController::class, 'success'])->name('subscription.success');
    Route::get('/billing', [SubscriptionController::class, 'billingPortal'])->name('billing');
    Route::get('/billing/pay', [SubscriptionController::class, 'payPending'])->name('billing.pay');
    Route::post('/subscription/resume', [SubscriptionController::class, 'resume'])->name('subscription.resume');
    Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('subscription.cancel');

    // Converter (requires an active subscription)
    Route::middleware('subscribed')->group(function () {
        Route::get('/convert', [ConverterController::class, 'create'])->name('convert.create');
        Route::post('/convert', [ConverterController::class, 'store'])->name('convert.store');
        Route::get('/conversions/{conversion}', [ConverterController::class, 'show'])->name('conversions.show');
        Route::get('/conversions/{conversion}/status', [ConverterController::class, 'status'])->name('conversions.status');
        Route::get('/conversions/{conversion}/download', [ConverterController::class, 'download'])->name('conversions.download');
        Route::delete('/conversions/{conversion}', [ConverterController::class, 'destroy'])->name('conversions.destroy');
        Route::post('/conversions/{conversion}/feedback', [ConverterController::class, 'feedback'])
            ->middleware('throttle:5,1')
            ->name('conversions.feedback');

        // Preflop range charts
        Route::get('/ranges', [RangeController::class, 'index'])->name('ranges.index');
        Route::get('/ranges/{rangeStudy}', [RangeController::class, 'show'])->name('ranges.show');

        // Range vs board analyser
        Route::get('/flopzer', [FlopzerController::class, 'index'])->name('flopzer.index');

        // Range quiz
        Route::get('/quiz', [QuizController::class, 'index'])->name('quiz.index');
        Route::get('/quiz/{rangeStudy}', [QuizController::class, 'show'])->name('quiz.show');
    });

    // Admin — package / pricing maintenance
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Route::redirect('/', '/admin/plans');
        Route::resource('plans', AdminPlanController::class)->except('show');
        Route::resource('posts', AdminPostController::class)->except('show')->parameters(['posts' => 'post:id']);
        Route::get('subscribers', [AdminSubscriberController::class, 'index'])->name('subscribers.index');

        // Uploads the converter turned down or crashed on (see ConverterController::store).
        Route::get('failures', [AdminConversionFailureController::class, 'index'])->name('failures.index');
        Route::delete('failures', [AdminConversionFailureController::class, 'destroyMany'])->name('failures.destroy-many');
        Route::delete('failures/{failure}', [AdminConversionFailureController::class, 'destroy'])->name('failures.destroy');

        Route::get('emails/create', [AdminEmailController::class, 'create'])->name('emails.create');
        Route::post('emails', [AdminEmailController::class, 'store'])->name('emails.store');
        Route::post('emails/preview', [AdminEmailController::class, 'preview'])->name('emails.preview');

        Route::prefix('range-studies')->name('range-studies.')->group(function () {
            Route::get('/', [AdminRangeStudyController::class, 'index'])->name('index');
            Route::get('/create', [AdminRangeStudyController::class, 'create'])->name('create');
            Route::post('/', [AdminRangeStudyController::class, 'store'])->name('store');
            Route::get('/{rangeStudy}/edit', [AdminRangeStudyController::class, 'edit'])->name('edit');
            Route::put('/{rangeStudy}', [AdminRangeStudyController::class, 'update'])->name('update');
            Route::delete('/{rangeStudy}', [AdminRangeStudyController::class, 'destroy'])->name('destroy');

            Route::get('/{rangeStudy}/scenarios/create', [AdminRangeScenarioController::class, 'create'])->name('scenarios.create');
            Route::post('/{rangeStudy}/scenarios', [AdminRangeScenarioController::class, 'store'])->name('scenarios.store');
        });
        Route::prefix('range-scenarios')->name('range-scenarios.')->group(function () {
            Route::get('/{rangeScenario}/edit', [AdminRangeScenarioController::class, 'edit'])->name('edit');
            Route::put('/{rangeScenario}', [AdminRangeScenarioController::class, 'update'])->name('update');
            Route::delete('/{rangeScenario}', [AdminRangeScenarioController::class, 'destroy'])->name('destroy');
        });
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
