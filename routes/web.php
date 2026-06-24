<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\UserController;

Route::get('/', function () {
    return view('welcome');
});
               Route::get('MonitoringComplains', [AdminController::class, 'MonitoringComplains']);
Route::get('/debug', function () {
    $x = 10; // breakpoint
    $y = 20;
    return $x + $y;
});
 
Route::get('/debug-test', function () {

    $x = 10;
    $y = 20; // ضع Breakpoint هنا
    $z = $x + $y;
    return response()->json([
        'x' => $x,
        'y' => $y,
        'z' => $z,
    ]);
});
  
Route::get('/debug-test2', function () {

    $x = 10;
    $y = 20; // ضع breakpoint هنا

    $z = $x + $y;

    dd("test inside route", compact('x', 'y', 'z'));

    return response()->json([
        'x' => $x,
        'y' => $y,
        'z' => $z,
    ]);
});
               Route::get('show/{id}', [UserController::class, 'show']);
