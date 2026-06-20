<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\View\View;

class SalesTeamController extends Controller
{
    public function show(User $user): View
    {
        return view('crm.placeholder', [
            'title' => $user->name,
            'subtitle' => 'Sales team member workspace.',
        ]);
    }
}
