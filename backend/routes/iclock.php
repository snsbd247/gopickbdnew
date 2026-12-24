<?php

use App\Http\Controllers\IclockController;
use Illuminate\Support\Facades\Route;

// হাজিরা মেশিন (ZKTeco ADMS) — web middleware ছাড়া: session/cookie/CSRF/https-redirect নয় (মেশিন সাধারণত http-তে আসে)
Route::match(['get', 'post'], '/iclock/cdata', [IclockController::class, 'cdata']);
Route::match(['get', 'post'], '/iclock/cdata.aspx', [IclockController::class, 'cdata']);
Route::match(['get', 'post'], '/iclock/getrequest', [IclockController::class, 'getrequest']);
Route::match(['get', 'post'], '/iclock/getrequest.aspx', [IclockController::class, 'getrequest']);
Route::match(['get', 'post'], '/iclock/devicecmd', [IclockController::class, 'devicecmd']);
Route::match(['get', 'post'], '/iclock/devicecmd.aspx', [IclockController::class, 'devicecmd']);
