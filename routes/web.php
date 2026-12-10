<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'dashboard')->name('dashboard');

foreach (config('delco.modules') as $slug => $module) {
    Route::view('/'.$slug, 'module', ['module' => $module])->name($slug);
}
