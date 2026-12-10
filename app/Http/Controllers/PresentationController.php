<?php

namespace App\Http\Controllers;

use App\Services\PresentationLibrary;
use Illuminate\View\View;

class PresentationController extends Controller
{
    public function index(PresentationLibrary $library): View
    {
        return view('presentations.index', ['presentations' => $library->all()]);
    }
}
