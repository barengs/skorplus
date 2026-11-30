<?php

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Catch-all route — React Router handles all frontend navigation
Route::get('/{any}', function (Request $request) {
    $path = ltrim($request->path(), '/');

    if (! preg_match('/\.(ico|png|jpg|jpeg|gif|webp|svg|css|js|map|json|txt|xml|woff|woff2|ttf)$/i', $path)) {
        Setting::incrementVisitors();
    }

    return view('app');
})->where('any', '.*');
