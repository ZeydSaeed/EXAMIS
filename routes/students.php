<?php

use App\Http\Controllers\Public;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public portal
|--------------------------------------------------------------------------
*/

Route::get('/', Public\StartController::class)->name('start');
Route::get('portal', Public\HomeController::class)->name('home');
Route::get('pages/{contentPage}', [Public\ContentPageController::class, 'show'])->name('pages.show');

Route::get('track', [Public\TrackApplicationController::class, 'create'])->name('track.create');
Route::post('track', [Public\TrackApplicationController::class, 'store'])
    ->middleware('throttle:public-lookup')
    ->name('track.store');

Route::get('verify/{token}', [Public\ReceiptVerificationController::class, 'show'])
    ->whereUuid('token')
    ->middleware('throttle:public-lookup')
    ->name('receipts.verify');

/*
|--------------------------------------------------------------------------
| Student data entry
|--------------------------------------------------------------------------
|
| One public page, no account and no sign-in: the branch, the
| specialization, the personal details and the contact details, then Save,
| which submits the application to staff straight away.
|
*/

Route::get('apply/specialization', [Public\StudentEntryController::class, 'show'])->name('apply.specialization');
Route::post('apply/specialization', [Public\StudentEntryController::class, 'store'])
    ->middleware('throttle:registration')
    ->name('apply.specialization.store');
