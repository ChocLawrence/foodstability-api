<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AngularController;
use App\Http\Controllers\UnsubscribeController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/email/verify', function () {
    return view('auth.verify-email');
})->middleware('auth')->name('verification.notice');

// Newsletter unsubscribe link: GET confirms, POST (button / RFC 8058 one-click) unsubscribes.
Route::get('/unsubscribe/{token}', [UnsubscribeController::class, 'show'])->middleware('throttle:30,1');
Route::post('/unsubscribe/{token}', [UnsubscribeController::class, 'unsubscribe'])->middleware('throttle:30,1');

Route::any('/{any}', [AngularController::class, 'index'])->where('any', '^(?!api).*$');


