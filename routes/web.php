<?php

use Illuminate\Support\Facades\Route;

// The single-page app handles every screen
Route::view('/{any?}', 'app')->where('any', '^(?!api|up|build).*$');
