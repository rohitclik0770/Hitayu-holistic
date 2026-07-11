<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PunchAttendanceBreakRequest;
use App\Http\Requests\PunchAttendanceRequest;
use App\Models\Attendance;
use App\Services\AttendanceService;
use App\Services\StaffDataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;

class AttendanceController extends Controller
{
    public function index(Request $request, StaffDataScopeService $staffDataScope): View
    {
        abort_unless(user_can('employee.attendance'), 403);

        $currentUser = Auth::user();
        $visibleUserIds = $staffDataScope->visibleUserIds($currentUser);
        $canFilterByUser = $visibleUserIds->count() > 1;

        $filters = [
            'user_id' => $request->string('user_id')->toString(),
            'date_from' => $this->dateFilterValue($request->string('date_from')->toString()),
            'date_to' => $this->dateFilterValue($request->string('date_to')->toString()),
        ];

        $records = Attendance::query()
            ->with('user:id,name,email', 'breaks')
            ->whereIn('user_id', $visibleUserIds)
            ->when(
                $filters['user_id'] !== '' && $visibleUserIds->contains((int) $filters['user_id']),
                fn (Builder $query): Builder => $query->where('user_id', (int) $filters['user_id'])
            )
            ->when($filters['date_from'] !== '', fn (Builder $query): Builder => $query->whereDate('attendance_date', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query): Builder => $query->whereDate('attendance_date', '<=', $filters['date_to']))
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.attendance.index', [
            'records' => $records,
            'filters' => $filters,
            'canFilterByUser' => $canFilterByUser,
            'filterUsers' => $canFilterByUser ? $staffDataScope->visibleUsers($currentUser) : collect(),
        ]);
    }

    public function punch(PunchAttendanceRequest $request, AttendanceService $attendanceService): RedirectResponse
    {
        abort_unless(user_can('employee.attendance'), 403);

        try {
            $attendanceService->punch($request->user(), $request->validated());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['attendance' => $exception->getMessage()]);
        }

        return back()->with('success', 'Attendance recorded successfully.');
    }

    public function breakPunch(PunchAttendanceBreakRequest $request, AttendanceService $attendanceService): RedirectResponse
    {
        abort_unless(user_can('employee.attendance'), 403);

        try {
            $attendanceService->punchBreak($request->user(), $request->validated());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['attendance' => $exception->getMessage()]);
        }

        return back()->with('success', 'Break recorded successfully.');
    }

    private function dateFilterValue(string $value): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        return $value;
    }
}
