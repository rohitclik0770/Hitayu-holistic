<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\NotificationReadService;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(NotificationReadService $notificationReadService): View
    {
        return view('crm.notifications.index', $notificationReadService->indexData()->toViewData());
    }
}
